<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use App\Models\SystemSetting;

/**
 * Ola Maps Service
 * 
 * Handles all interactions with Ola Maps API
 * Provides route optimization, geocoding, and distance matrix services
 */
class OlaMapService
{
    private string $apiKey;
    private string $baseUrl;
    private int $timeout;
    private int $cacheMinutes;

    public function __construct()
    {
        // Load configuration from database with fallback to config files
        $config = $this->loadConfiguration();
        
        $this->apiKey = $config['api_key'];
        $this->baseUrl = $config['base_url'];
        $this->timeout = $config['timeout'];
        $this->cacheMinutes = $config['cache_minutes'];

        if (empty($this->apiKey)) {
            Log::warning('Ola Maps API key not configured');
        }
    }

    /**
     * Load Ola Maps configuration from database
     * Falls back to config files if database values not set
     * 
     * @return array
     */
    private function loadConfiguration(): array
    {
        return Cache::remember('ola_maps_config', 3600, function () {
            // Try to get from database first
            $apiKey = SystemSetting::getValue('ola_maps_api_key');
            $baseUrl = SystemSetting::getValue('ola_maps_base_url');
            $timeout = SystemSetting::getValue('ola_maps_timeout');
            $cacheMinutes = SystemSetting::getValue('ola_maps_cache_minutes');
            
            // Fallback to config files if not set in database
            return [
                'api_key' => $apiKey ?? config('services.ola_maps.api_key', ''),
                'base_url' => $baseUrl ?? config('services.ola_maps.base_url', 'https://api.olamaps.io/routing/v1'),
                'timeout' => $timeout ?? config('services.ola_maps.timeout', 30),
                'cache_minutes' => $cacheMinutes ?? config('services.ola_maps.cache_minutes', 60),
            ];
        });
    }

    /**
     * Check if Ola Maps is enabled
     * 
     * @return bool
     */
    public function isEnabled(): bool
    {
        $enabled = SystemSetting::getValue('ola_maps_enabled', false);
        return $enabled && !empty($this->apiKey);
    }

    /**
     * Optimize route for multiple waypoints
     * 
     * @param array $waypoints Array of ['latitude' => float, 'longitude' => float]
     * @param array $options Additional options (vehicle_type, avoid, etc.)
     * @return array|null
     */
    public function optimizeRoute(array $waypoints, array $options = []): ?array
    {
        if (count($waypoints) < 2) {
            return null;
        }

        $cacheKey = $this->generateCacheKey('optimize_route', $waypoints, $options);

        return Cache::remember($cacheKey, $this->cacheMinutes * 60, function () use ($waypoints, $options) {
            try {
                // Format waypoints for Ola Maps
                $coordinates = array_map(function ($waypoint) {
                    return [
                        'lat' => $waypoint['latitude'],
                        'lng' => $waypoint['longitude']
                    ];
                }, $waypoints);

                $payload = [
                    'waypoints' => $coordinates,
                    'optimize' => true,
                    'vehicle_type' => $options['vehicle_type'] ?? 'two_wheeler',
                    'avoid' => $options['avoid'] ?? [],
                ];

                $response = Http::timeout($this->timeout)
                    ->withHeaders([
                        'Authorization' => 'Bearer ' . $this->apiKey,
                        'Content-Type' => 'application/json',
                    ])
                    ->post($this->baseUrl . '/directions/optimize', $payload);

                if ($response->successful()) {
                    $data = $response->json();
                    return $this->parseOptimizedRoute($data);
                }

                Log::error('Ola Maps API error: ' . $response->body());
                return null;
            } catch (\Exception $e) {
                Log::error('Ola Maps optimization failed: ' . $e->getMessage());
                return null;
            }
        });
    }

    /**
     * Get route between two points
     * 
     * @param array $origin ['latitude' => float, 'longitude' => float]
     * @param array $destination ['latitude' => float, 'longitude' => float]
     * @param array $options Additional options
     * @return array|null
     */
    public function getRoute(array $origin, array $destination, array $options = []): ?array
    {
        $cacheKey = $this->generateCacheKey('route', [$origin, $destination], $options);

        return Cache::remember($cacheKey, $this->cacheMinutes * 60, function () use ($origin, $destination, $options) {
            try {
                $params = [
                    'origin' => "{$origin['latitude']},{$origin['longitude']}",
                    'destination' => "{$destination['latitude']},{$destination['longitude']}",
                    'alternatives' => $options['alternatives'] ?? false,
                    'steps' => true,
                ];

                $response = Http::timeout($this->timeout)
                    ->withHeaders([
                        'Authorization' => 'Bearer ' . $this->apiKey,
                    ])
                    ->get($this->baseUrl . '/directions', $params);

                if ($response->successful()) {
                    $data = $response->json();
                    return $this->parseRoute($data);
                }

                Log::error('Ola Maps route API error: ' . $response->body());
                return null;
            } catch (\Exception $e) {
                Log::error('Ola Maps route request failed: ' . $e->getMessage());
                return null;
            }
        });
    }

    /**
     * Reverse geocode coordinates to address
     * 
     * @param float $latitude
     * @param float $longitude
     * @return array|null
     */
    public function reverseGeocode(float $latitude, float $longitude): ?array
    {
        $cacheKey = "ola_maps_geocode_{$latitude}_{$longitude}";

        return Cache::remember($cacheKey, $this->cacheMinutes * 60, function () use ($latitude, $longitude) {
            try {
                $response = Http::timeout($this->timeout)
                    ->withHeaders([
                        'Authorization' => 'Bearer ' . $this->apiKey,
                    ])
                    ->get($this->baseUrl . '/geocode/reverse', [
                        'lat' => $latitude,
                        'lng' => $longitude,
                    ]);

                if ($response->successful()) {
                    $data = $response->json();
                    return $this->parseGeocodeResponse($data);
                }

                Log::error('Ola Maps geocode API error: ' . $response->body());
                return null;
            } catch (\Exception $e) {
                Log::error('Ola Maps geocode failed: ' . $e->getMessage());
                return null;
            }
        });
    }

    /**
     * Get distance matrix for multiple origins and destinations
     * 
     * @param array $origins Array of coordinates
     * @param array $destinations Array of coordinates
     * @return array|null
     */
    public function getDistanceMatrix(array $origins, array $destinations): ?array
    {
        try {
            $originsParam = implode('|', array_map(function ($point) {
                return "{$point['latitude']},{$point['longitude']}";
            }, $origins));

            $destinationsParam = implode('|', array_map(function ($point) {
                return "{$point['latitude']},{$point['longitude']}";
            }, $destinations));

            $response = Http::timeout($this->timeout)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $this->apiKey,
                ])
                ->get($this->baseUrl . '/distance-matrix', [
                    'origins' => $originsParam,
                    'destinations' => $destinationsParam,
                ]);

            if ($response->successful()) {
                return $response->json();
            }

            Log::error('Ola Maps distance matrix API error: ' . $response->body());
            return null;
        } catch (\Exception $e) {
            Log::error('Ola Maps distance matrix failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Parse optimized route response
     */
    private function parseOptimizedRoute(array $data): array
    {
        $route = $data['routes'][0] ?? null;
        
        if (!$route) {
            return [];
        }

        return [
            'route_polyline' => $route['overview_polyline']['points'] ?? '',
            'distance_meters' => $route['legs'][0]['distance']['value'] ?? 0,
            'duration_seconds' => $route['legs'][0]['duration']['value'] ?? 0,
            'optimized_order' => $data['waypoint_order'] ?? [],
            'waypoints' => $this->extractWaypoints($route),
            'instructions' => $this->extractInstructions($route),
        ];
    }

    /**
     * Parse single route response
     */
    private function parseRoute(array $data): array
    {
        $route = $data['routes'][0] ?? null;
        
        if (!$route) {
            return [];
        }

        return [
            'route_polyline' => $route['overview_polyline']['points'] ?? '',
            'distance_meters' => $route['legs'][0]['distance']['value'] ?? 0,
            'duration_seconds' => $route['legs'][0]['duration']['value'] ?? 0,
            'waypoints' => $this->extractWaypoints($route),
            'instructions' => $this->extractInstructions($route),
        ];
    }

    /**
     * Extract waypoints from route
     */
    private function extractWaypoints(array $route): array
    {
        $waypoints = [];
        $legs = $route['legs'] ?? [];

        foreach ($legs as $index => $leg) {
            if (isset($leg['start_location'])) {
                $waypoints[] = [
                    'latitude' => $leg['start_location']['lat'],
                    'longitude' => $leg['start_location']['lng'],
                    'address' => $leg['start_address'] ?? '',
                    'type' => $index === 0 ? 'start' : 'waypoint',
                ];
            }

            if ($index === count($legs) - 1 && isset($leg['end_location'])) {
                $waypoints[] = [
                    'latitude' => $leg['end_location']['lat'],
                    'longitude' => $leg['end_location']['lng'],
                    'address' => $leg['end_address'] ?? '',
                    'type' => 'end',
                ];
            }
        }

        return $waypoints;
    }

    /**
     * Extract turn-by-turn instructions
     */
    private function extractInstructions(array $route): array
    {
        $instructions = [];
        $legs = $route['legs'] ?? [];
        $stepNumber = 1;

        foreach ($legs as $leg) {
            $steps = $leg['steps'] ?? [];
            
            foreach ($steps as $step) {
                $instructions[] = [
                    'step' => $stepNumber++,
                    'instruction' => strip_tags($step['html_instructions'] ?? ''),
                    'distance_meters' => $step['distance']['value'] ?? 0,
                    'duration_seconds' => $step['duration']['value'] ?? 0,
                    'maneuver' => $step['maneuver'] ?? null,
                ];
            }
        }

        return $instructions;
    }

    /**
     * Parse geocode response
     */
    private function parseGeocodeResponse(array $data): array
    {
        $result = $data['results'][0] ?? null;

        if (!$result) {
            return [];
        }

        $addressComponents = $result['address_components'] ?? [];
        
        return [
            'formatted_address' => $result['formatted_address'] ?? '',
            'locality' => $this->findAddressComponent($addressComponents, 'locality'),
            'city' => $this->findAddressComponent($addressComponents, 'administrative_area_level_2'),
            'state' => $this->findAddressComponent($addressComponents, 'administrative_area_level_1'),
            'postal_code' => $this->findAddressComponent($addressComponents, 'postal_code'),
            'country' => $this->findAddressComponent($addressComponents, 'country'),
        ];
    }

    /**
     * Find specific component in address components
     */
    private function findAddressComponent(array $components, string $type): ?string
    {
        foreach ($components as $component) {
            if (in_array($type, $component['types'] ?? [])) {
                return $component['long_name'] ?? null;
            }
        }
        return null;
    }

    /**
     * Generate cache key
     */
    private function generateCacheKey(string $prefix, array $data, array $options = []): string
    {
        $hash = md5(json_encode(['data' => $data, 'options' => $options]));
        return "ola_maps_{$prefix}_{$hash}";
    }

    /**
     * Clear cache for specific route
     */
    public function clearCache(string $prefix = null): void
    {
        if ($prefix) {
            Cache::tags(['ola_maps'])->flush();
        } else {
            // Clear all Ola Maps cache
            $keys = Cache::get('ola_maps_keys', []);
            foreach ($keys as $key) {
                Cache::forget($key);
            }
        }
    }
}
