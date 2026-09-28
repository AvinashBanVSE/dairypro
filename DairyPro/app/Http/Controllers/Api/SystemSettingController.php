<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class SystemSettingController extends Controller
{
    /**
     * Get all system settings (filtered by category)
     * Portal Owners can view global settings
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();
            $category = $request->query('category');
            
            // Portal owners can only manage global settings
            if (!$user->hasRole('portal_owner')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access'
                ], 403);
            }
            
            // Get global settings (business_id = null)
            $settings = SystemSetting::getAllSettings(null, $category);
            
            return response()->json([
                'success' => true,
                'message' => 'Settings retrieved successfully',
                'data' => $settings
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error fetching system settings: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch settings'
            ], 500);
        }
    }

    /**
     * Get a specific setting by key
     */
    public function show(Request $request, string $key)
    {
        try {
            $user = $request->user();
            
            if (!$user->hasRole('portal_owner')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access'
                ], 403);
            }
            
            $setting = SystemSetting::where('setting_key', $key)
                ->whereNull('business_id')
                ->where('is_active', true)
                ->first();
            
            if (!$setting) {
                return response()->json([
                    'success' => false,
                    'message' => 'Setting not found'
                ], 404);
            }
            
            return response()->json([
                'success' => true,
                'message' => 'Setting retrieved successfully',
                'data' => [
                    'key' => $setting->setting_key,
                    'value' => $setting->getTypedValue(),
                    'type' => $setting->setting_type,
                    'description' => $setting->description,
                    'metadata' => $setting->metadata,
                ]
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error fetching setting: ' . $e->getMessage(), [
                'key' => $key,
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch setting'
            ], 500);
        }
    }

    /**
     * Update a system setting
     * Only Portal Owners can update global settings
     */
    public function update(Request $request, string $key)
    {
        try {
            $user = $request->user();
            
            if (!$user->hasRole('portal_owner')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access'
                ], 403);
            }
            
            // Get the existing setting to validate
            $setting = SystemSetting::where('setting_key', $key)
                ->whereNull('business_id')
                ->first();
            
            if (!$setting) {
                return response()->json([
                    'success' => false,
                    'message' => 'Setting not found'
                ], 404);
            }
            
            // Validate input based on setting type
            $validator = $this->validateSettingValue($request, $setting->setting_type, $setting->metadata);
            
            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }
            
            $value = $request->input('value');
            
            // Update the setting
            SystemSetting::setValue(
                $key,
                $value,
                $user->id,
                null, // global setting
                $setting->setting_type
            );
            
            // Clear OlaMapService cache if it's an Ola Maps setting
            if (str_starts_with($key, 'ola_maps_')) {
                \Illuminate\Support\Facades\Cache::forget('ola_maps_config');
            }
            
            return response()->json([
                'success' => true,
                'message' => 'Setting updated successfully',
                'data' => [
                    'key' => $key,
                    'value' => $value,
                ]
            ]);
            
        } catch (\Exception $e) {
            Log::error('Error updating setting: ' . $e->getMessage(), [
                'key' => $key,
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to update setting'
            ], 500);
        }
    }

    /**
     * Bulk update multiple settings
     */
    public function bulkUpdate(Request $request)
    {
        try {
            $user = $request->user();
            
            if (!$user->hasRole('portal_owner')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access'
                ], 403);
            }
            
            $validator = Validator::make($request->all(), [
                'settings' => 'required|array',
                'settings.*.key' => 'required|string',
                'settings.*.value' => 'nullable',
            ]);
            
            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }
            
            $settingsData = $request->input('settings');
            $updated = [];
            $errors = [];
            
            foreach ($settingsData as $settingData) {
                try {
                    $key = $settingData['key'];
                    $value = $settingData['value'];
                    
                    $setting = SystemSetting::where('setting_key', $key)
                        ->whereNull('business_id')
                        ->first();
                    
                    if (!$setting) {
                        $errors[] = "Setting '{$key}' not found";
                        continue;
                    }
                    
                    SystemSetting::setValue(
                        $key,
                        $value,
                        $user->id,
                        null,
                        $setting->setting_type
                    );
                    
                    $updated[] = $key;
                    
                } catch (\Exception $e) {
                    $errors[] = "Failed to update '{$key}': " . $e->getMessage();
                }
            }
            
            // Clear cache for affected services
            \Illuminate\Support\Facades\Cache::forget('ola_maps_config');
            
            return response()->json([
                'success' => count($errors) === 0,
                'message' => count($errors) === 0 ? 'All settings updated successfully' : 'Some settings failed to update',
                'data' => [
                    'updated' => $updated,
                    'errors' => $errors,
                ]
            ], count($errors) === 0 ? 200 : 207);
            
        } catch (\Exception $e) {
            Log::error('Error bulk updating settings: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to update settings'
            ], 500);
        }
    }

    /**
     * Test Ola Maps API connection
     * Supports both authentication methods:
     * 1. OAuth 2.0 Client Credentials (client_id + client_secret)
     * 2. API Key (query parameter)
     */
    public function testOlaMapsConnection(Request $request)
    {
        try {
            $user = $request->user();
            
            if (!$user->hasRole('portal_owner')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access'
                ], 403);
            }
            
            $client = new \GuzzleHttp\Client();
            $authMethod = null;
            $accessToken = null;
            $apiKey = null;
            
            // Try OAuth 2.0 method first
            $clientId = $request->input('client_id') ?? SystemSetting::getValue('ola_maps_client_id');
            $clientSecret = $request->input('client_secret') ?? SystemSetting::getValue('ola_maps_client_secret');
            
            if ($clientId && $clientSecret) {
                // Method 1: OAuth 2.0 Client Credentials Flow
                try {
                    $tokenResponse = $client->post('https://api.olamaps.io/auth/v1/token', [
                        'form_params' => [
                            'grant_type' => 'client_credentials',
                            'scope' => 'openid',
                            'client_id' => $clientId,
                            'client_secret' => $clientSecret,
                        ],
                        'timeout' => 10,
                    ]);
                    
                    $tokenData = json_decode($tokenResponse->getBody(), true);
                    
                    if (isset($tokenData['access_token'])) {
                        $accessToken = $tokenData['access_token'];
                        $authMethod = 'oauth2';
                    }
                } catch (\Exception $e) {
                    Log::warning('OAuth 2.0 authentication failed, trying API Key method: ' . $e->getMessage());
                }
            }
            
            // Fallback to API Key method if OAuth 2.0 failed or not configured
            if (!$accessToken) {
                $apiKey = $request->input('api_key') ?? SystemSetting::getValue('ola_maps_api_key');
                
                if (!$apiKey) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Ola Maps credentials not configured. Please provide either OAuth 2.0 credentials (Client ID + Secret) or API Key.'
                    ], 400);
                }
                
                $authMethod = 'api_key';
            }
            
            // Make test API call
            $queryParams = ['input' => 'Delhi'];
            $headers = ['Accept' => 'application/json'];
            
            if ($authMethod === 'oauth2') {
                // OAuth 2.0: Use Bearer token in Authorization header
                $headers['Authorization'] = 'Bearer ' . $accessToken;
            } else {
                // API Key: Pass as query parameter
                $queryParams['api_key'] = $apiKey;
            }
            
            $apiResponse = $client->get('https://api.olamaps.io/places/v1/autocomplete', [
                'headers' => $headers,
                'query' => $queryParams,
                'timeout' => 10,
            ]);
            
            if ($apiResponse->getStatusCode() === 200) {
                return response()->json([
                    'success' => true,
                    'message' => 'Ola Maps API connection successful',
                    'data' => [
                        'status' => 'connected',
                        'response_code' => $apiResponse->getStatusCode(),
                        'auth_method' => $authMethod,
                    ]
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Unexpected response from Ola Maps API',
                    'data' => [
                        'status' => 'failed',
                        'response_code' => $apiResponse->getStatusCode(),
                        'auth_method' => $authMethod,
                    ]
                ], 400);
            }
            
        } catch (\GuzzleHttp\Exception\ClientException $e) {
            $errorBody = $e->getResponse()->getBody()->getContents();
            Log::error('Ola Maps Client Error: ' . $errorBody);
            
            return response()->json([
                'success' => false,
                'message' => 'Invalid credentials or authentication failed',
                'data' => [
                    'status' => 'failed',
                    'error' => 'Authentication error',
                ]
            ], 401);
            
        } catch (\GuzzleHttp\Exception\ServerException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Ola Maps API server error',
                'data' => [
                    'status' => 'failed',
                    'error' => 'Server error',
                ]
            ], 502);
            
        } catch (\Exception $e) {
            Log::error('Error testing Ola Maps connection: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to test connection',
                'data' => [
                    'status' => 'failed',
                    'error' => $e->getMessage(),
                ]
            ], 500);
        }
    }

    /**
     * Validate setting value based on type and metadata
     */
    private function validateSettingValue(Request $request, string $type, ?array $metadata): \Illuminate\Validation\Validator
    {
        $rules = ['value' => 'nullable'];
        
        switch ($type) {
            case 'number':
                $rules['value'] .= '|numeric';
                if (isset($metadata['min'])) {
                    $rules['value'] .= '|min:' . $metadata['min'];
                }
                if (isset($metadata['max'])) {
                    $rules['value'] .= '|max:' . $metadata['max'];
                }
                break;
                
            case 'boolean':
                $rules['value'] .= '|boolean';
                break;
                
            case 'string':
            case 'encrypted':
                $rules['value'] .= '|string';
                if (isset($metadata['max_length'])) {
                    $rules['value'] .= '|max:' . $metadata['max_length'];
                }
                if (isset($metadata['required']) && $metadata['required']) {
                    $rules['value'] = str_replace('nullable|', 'required|', $rules['value']);
                }
                break;
                
            case 'json':
                $rules['value'] .= '|array';
                break;
        }
        
        return Validator::make($request->all(), $rules);
    }
}
