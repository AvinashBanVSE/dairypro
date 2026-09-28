<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\OlaMapService;
use App\Models\Delivery;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

/**
 * Route Controller
 * 
 * Handles route optimization and map-related requests for mobile app
 * All map services (Ola Maps) are handled here, mobile app just consumes the data
 */
class RouteController extends Controller
{
    private OlaMapService $olaMapService;

    public function __construct(OlaMapService $olaMapService)
    {
        $this->olaMapService = $olaMapService;
    }

    /**
     * Get branch ID based on user role and context
     */
    private function getBranchId(Request $request): string
    {
        $user = $request->user();
        
        // For portal owners and business owners, use selected branch context or explicit param
        if ($user->hasRole('portal_owner') || $user->hasRole('business_owner')) {
            $branchId = $request->attributes->get('portal_branch_context');
            if ($branchId) {
                return $branchId;
            }
            $paramBranch = $request->input('branch_id');
            if ($paramBranch) {
                return $paramBranch;
            }
            abort(400, 'Branch context required for this operation');
        }
        
        // For regular staff, use their assigned branch
        return $user->branch_id;
    }

    /**
     * Optimize route for multiple deliveries
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function optimizeRoute(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'delivery_ids' => 'required|array|min:1',
            'delivery_ids.*' => 'required|uuid|exists:deliveries,id',
            'start_location' => 'nullable|array',
            'start_location.latitude' => 'required_with:start_location|numeric|between:-90,90',
            'start_location.longitude' => 'required_with:start_location|numeric|between:-180,180',
            'optimize_route' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $deliveryIds = $request->input('delivery_ids');
            $startLocation = $request->input('start_location');
            
            // Get business and branch context
            $branchId = $this->getBranchId($request);
            
            // Fetch deliveries
            $deliveries = Delivery::whereIn('id', $deliveryIds)
                ->where('branch_id', $branchId)
                ->with(['customer'])
                ->get();

            if ($deliveries->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No deliveries found',
                ], 404);
            }

            // Build waypoints array
            $waypoints = [];
            
            // Add start location if provided
            if ($startLocation) {
                $waypoints[] = [
                    'latitude' => $startLocation['latitude'],
                    'longitude' => $startLocation['longitude'],
                ];
            }

            // Add delivery locations
            $deliveryMap = [];
            foreach ($deliveries as $delivery) {
                if ($delivery->customer && $delivery->customer->latitude && $delivery->customer->longitude) {
                    $waypoints[] = [
                        'latitude' => $delivery->customer->latitude,
                        'longitude' => $delivery->customer->longitude,
                    ];
                    $deliveryMap[] = $delivery->id;
                }
            }

            if (count($waypoints) < 2) {
                return response()->json([
                    'success' => false,
                    'message' => 'Not enough valid locations for route optimization',
                ], 400);
            }

            // Call Ola Maps for route optimization
            $optimizedData = $this->olaMapService->optimizeRoute($waypoints, [
                'vehicle_type' => 'two_wheeler',
            ]);

            if (!$optimizedData) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to optimize route. Please try again.',
                ], 500);
            }

            // Build routes array with delivery information
            $routes = [];
            $totalDistance = 0;
            $totalDuration = 0;

            foreach ($deliveries as $index => $delivery) {
                $route = [
                    'delivery_id' => $delivery->id,
                    'route_polyline' => $optimizedData['route_polyline'] ?? '',
                    'distance_meters' => $optimizedData['distance_meters'] ?? 0,
                    'duration_seconds' => $optimizedData['duration_seconds'] ?? 0,
                    'waypoints' => array_map(function ($waypoint, $idx) use ($deliveries) {
                        $waypoint['type'] = $idx === 0 ? 'start' : ($idx === count($deliveries) ? 'end' : 'delivery');
                        return $waypoint;
                    }, $optimizedData['waypoints'] ?? [], array_keys($optimizedData['waypoints'] ?? [])),
                    'instructions' => $optimizedData['instructions'] ?? [],
                ];

                $routes[] = $route;
                $totalDistance += $route['distance_meters'];
                $totalDuration += $route['duration_seconds'];
            }

            // Prepare response
            $response = [
                'routes' => $routes,
                'total_distance_meters' => $totalDistance,
                'total_duration_seconds' => $totalDuration,
                'optimized_order' => $deliveryMap,
                'map_provider' => 'ola_maps',
            ];

            return response()->json([
                'success' => true,
                'message' => 'Route optimized successfully',
                'data' => $response,
            ]);

        } catch (\Exception $e) {
            Log::error('Route optimization failed: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to optimize route',
            ], 500);
        }
    }

    /**
     * Get route for a specific delivery
     * 
     * @param Request $request
     * @param string $deliveryId
     * @return JsonResponse
     */
    public function getDeliveryRoute(Request $request, string $deliveryId): JsonResponse
    {
        try {
            $branchId = $this->getBranchId($request);

            // Fetch delivery
            $delivery = Delivery::where('id', $deliveryId)
                ->where('branch_id', $branchId)
                ->with(['customer', 'branch'])
                ->first();

            if (!$delivery) {
                return response()->json([
                    'success' => false,
                    'message' => 'Delivery not found',
                ], 404);
            }

            if (!$delivery->customer || !$delivery->customer->latitude || !$delivery->customer->longitude) {
                return response()->json([
                    'success' => false,
                    'message' => 'Customer location not available',
                ], 400);
            }

            // Get current location from request or use branch location
            $origin = $request->input('origin', [
                'latitude' => $delivery->branch->latitude ?? 0,
                'longitude' => $delivery->branch->longitude ?? 0,
            ]);

            $destination = [
                'latitude' => $delivery->customer->latitude,
                'longitude' => $delivery->customer->longitude,
            ];

            // Get route from Ola Maps
            $routeData = $this->olaMapService->getRoute($origin, $destination);

            if (!$routeData) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to get route',
                ], 500);
            }

            // Build response
            $response = [
                'delivery_id' => $delivery->id,
                'route_polyline' => $routeData['route_polyline'] ?? '',
                'distance_meters' => $routeData['distance_meters'] ?? 0,
                'duration_seconds' => $routeData['duration_seconds'] ?? 0,
                'waypoints' => $routeData['waypoints'] ?? [],
                'instructions' => $routeData['instructions'] ?? [],
            ];

            return response()->json([
                'success' => true,
                'message' => 'Route retrieved successfully',
                'data' => $response,
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to get delivery route: ' . $e->getMessage(), [
                'delivery_id' => $deliveryId,
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to get route',
            ], 500);
        }
    }

    /**
     * Reverse geocode coordinates to address
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function reverseGeocode(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $latitude = $request->input('latitude');
            $longitude = $request->input('longitude');

            // Call Ola Maps reverse geocoding
            $geocodeData = $this->olaMapService->reverseGeocode($latitude, $longitude);

            if (!$geocodeData) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to geocode location',
                ], 500);
            }

            // Build response
            $response = [
                'latitude' => $latitude,
                'longitude' => $longitude,
                'formatted_address' => $geocodeData['formatted_address'] ?? '',
                'locality' => $geocodeData['locality'] ?? null,
                'city' => $geocodeData['city'] ?? null,
                'state' => $geocodeData['state'] ?? null,
                'postal_code' => $geocodeData['postal_code'] ?? null,
            ];

            return response()->json([
                'success' => true,
                'message' => 'Location geocoded successfully',
                'data' => $response,
            ]);

        } catch (\Exception $e) {
            Log::error('Reverse geocoding failed: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to geocode location',
            ], 500);
        }
    }
}
