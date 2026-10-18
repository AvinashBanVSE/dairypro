# Ola Maps Integration Guide - DairyPro Backend

## Overview

This guide covers the complete implementation of Ola Maps API integration for route optimization, geocoding, and navigation services in the DairyPro backend.

---

## 📋 What Was Implemented

### **1. Backend API Endpoints** ✅

Three new endpoints for mobile app map integration:

| Endpoint | Method | Purpose |
|----------|--------|---------|
| `/api/v1/mobile/routes/optimize` | POST | Optimize route for multiple deliveries |
| `/api/v1/mobile/routes/delivery/{id}` | GET | Get route for specific delivery |
| `/api/v1/mobile/geocode/reverse` | GET | Reverse geocode coordinates to address |

### **2. Files Created**

1. **OlaMapService.php** - Service class for Ola Maps API integration
   - Route optimization
   - Single route calculation
   - Reverse geocoding
   - Distance matrix
   - Response caching (60 minutes default)

2. **RouteController.php** - API controller for route endpoints
   - Handles validation
   - Integrates with OlaMapService
   - Returns formatted responses

3. **Migrations** - Database schema updates
   - `add_location_fields_to_customers_table.php`
   - `add_location_fields_to_branches_table.php`

### **3. Configuration Files Updated**

- `routes/api.php` - Added route endpoints
- `config/services.php` - Added Ola Maps configuration
- `.env.example` - Added Ola Maps environment variables
- `app/Models/Customer.php` - Added latitude/longitude fields
- `app/Models/Branch.php` - Added latitude/longitude fields

---

## 🚀 Setup Instructions

### **Step 1: Get Ola Maps API Key**

1. Visit [https://maps.olakrutrim.com/](https://maps.olakrutrim.com/)
2. Sign up for an account
3. Create a new project
4. Generate API key
5. Copy the API key

### **Step 2: Configure Environment**

Add the following to your `.env` file:

```env
# Ola Maps API Configuration
OLA_MAPS_API_KEY=your_api_key_here
OLA_MAPS_BASE_URL=https://api.olamaps.io/routing/v1
OLA_MAPS_TIMEOUT=30
OLA_MAPS_CACHE_MINUTES=60
OLA_MAPS_ENABLE_CACHE=true
```

### **Step 3: Run Migrations**

Add location fields to customers and branches tables:

```bash
php artisan migrate
```

This will add `latitude` and `longitude` fields to:
- `customers` table
- `branches` table

### **Step 4: Update Existing Data (Optional)**

If you have existing customers and branches, you may want to add their location coordinates:

**For Branches:**
```sql
UPDATE branches SET 
    latitude = YOUR_BRANCH_LATITUDE,
    longitude = YOUR_BRANCH_LONGITUDE
WHERE id = 'branch-uuid';
```

**For Customers:**
```sql
UPDATE customers SET 
    latitude = CUSTOMER_LATITUDE,
    longitude = CUSTOMER_LONGITUDE
WHERE id = 'customer-uuid';
```

Or use a geocoding service to automatically set coordinates based on addresses.

### **Step 5: Clear Cache (if needed)**

```bash
php artisan config:clear
php artisan cache:clear
php artisan route:clear
```

---

## 📡 API Endpoint Documentation

### **1. Optimize Route**

Optimizes delivery route for multiple deliveries using Ola Maps.

**Endpoint:** `POST /api/v1/mobile/routes/optimize`

**Authentication:** Required (Bearer token)

**Request Body:**
```json
{
  "delivery_ids": [
    "delivery-uuid-1",
    "delivery-uuid-2",
    "delivery-uuid-3"
  ],
  "start_location": {
    "latitude": 12.9716,
    "longitude": 77.5946
  },
  "optimize_route": true
}
```

**Response:**
```json
{
  "success": true,
  "message": "Route optimized successfully",
  "data": {
    "routes": [
      {
        "delivery_id": "delivery-uuid-1",
        "route_polyline": "encoded_polyline_string",
        "distance_meters": 5000,
        "duration_seconds": 1200,
        "waypoints": [
          {
            "latitude": 12.9716,
            "longitude": 77.5946,
            "address": "Starting point",
            "type": "start"
          },
          {
            "latitude": 12.9800,
            "longitude": 77.6000,
            "address": "Customer address",
            "type": "delivery"
          }
        ],
        "instructions": [
          {
            "step": 1,
            "instruction": "Head north on MG Road",
            "distance_meters": 500,
            "duration_seconds": 60,
            "maneuver": "turn_right"
          }
        ]
      }
    ],
    "total_distance_meters": 15000,
    "total_duration_seconds": 3600,
    "optimized_order": ["delivery-uuid-2", "delivery-uuid-1", "delivery-uuid-3"],
    "map_provider": "ola_maps"
  }
}
```

---

### **2. Get Delivery Route**

Gets route for a single delivery.

**Endpoint:** `GET /api/v1/mobile/routes/delivery/{deliveryId}`

**Authentication:** Required (Bearer token)

**Query Parameters:**
- `origin` (optional): Starting location
  ```json
  {
    "latitude": 12.9716,
    "longitude": 77.5946
  }
  ```

**Response:**
```json
{
  "success": true,
  "message": "Route retrieved successfully",
  "data": {
    "delivery_id": "delivery-uuid",
    "route_polyline": "encoded_polyline_string",
    "distance_meters": 5000,
    "duration_seconds": 1200,
    "waypoints": [...],
    "instructions": [...]
  }
}
```

---

### **3. Reverse Geocode**

Converts coordinates to human-readable address.

**Endpoint:** `GET /api/v1/mobile/geocode/reverse`

**Authentication:** Required (Bearer token)

**Query Parameters:**
- `latitude` (required): Latitude coordinate
- `longitude` (required): Longitude coordinate

**Example:**
```
GET /api/v1/mobile/geocode/reverse?latitude=12.9716&longitude=77.5946
```

**Response:**
```json
{
  "success": true,
  "message": "Location geocoded successfully",
  "data": {
    "latitude": 12.9716,
    "longitude": 77.5946,
    "formatted_address": "MG Road, Bangalore, Karnataka 560001, India",
    "locality": "MG Road",
    "city": "Bangalore",
    "state": "Karnataka",
    "postal_code": "560001"
  }
}
```

---

## 🧪 Testing

### **Test with Postman/Insomnia**

1. **Login and get token:**
```bash
POST /api/v1/auth/login
{
  "email": "user@example.com",
  "password": "password"
}
```

2. **Test route optimization:**
```bash
POST /api/v1/mobile/routes/optimize
Authorization: Bearer {your_token}
X-Business-Context: {business_uuid}
X-Branch-Context: {branch_uuid}

{
  "delivery_ids": ["uuid1", "uuid2"],
  "optimize_route": true
}
```

3. **Test geocoding:**
```bash
GET /api/v1/mobile/geocode/reverse?latitude=12.9716&longitude=77.5946
Authorization: Bearer {your_token}
```

### **Test with CURL**

```bash
# Optimize route
curl -X POST http://localhost:8000/api/v1/mobile/routes/optimize \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "X-Business-Context: BUSINESS_UUID" \
  -H "X-Branch-Context: BRANCH_UUID" \
  -H "Content-Type: application/json" \
  -d '{
    "delivery_ids": ["delivery-uuid-1", "delivery-uuid-2"],
    "optimize_route": true
  }'

# Reverse geocode
curl -X GET "http://localhost:8000/api/v1/mobile/geocode/reverse?latitude=12.9716&longitude=77.5946" \
  -H "Authorization: Bearer YOUR_TOKEN"
```

---

## 🔧 Configuration Options

### **Ola Maps Service Configuration**

Located in `config/services.php`:

```php
'ola_maps' => [
    'api_key' => env('OLA_MAPS_API_KEY'),
    'base_url' => env('OLA_MAPS_BASE_URL', 'https://api.olamaps.io/routing/v1'),
    'timeout' => env('OLA_MAPS_TIMEOUT', 30),
    'cache_minutes' => env('OLA_MAPS_CACHE_MINUTES', 60),
    'enable_cache' => env('OLA_MAPS_ENABLE_CACHE', true),
],
```

**Options:**
- `api_key`: Your Ola Maps API key (required)
- `base_url`: Ola Maps API base URL
- `timeout`: HTTP request timeout in seconds (default: 30)
- `cache_minutes`: Cache duration for responses (default: 60)
- `enable_cache`: Enable/disable response caching

---

## 📊 Caching Strategy

### **What is Cached**

- Route optimization results (60 minutes)
- Single route calculations (60 minutes)
- Reverse geocoding results (60 minutes)

### **Cache Keys**

Cache keys are generated using MD5 hash of request parameters:
```
ola_maps_optimize_route_{hash}
ola_maps_route_{hash}
ola_maps_geocode_{latitude}_{longitude}
```

### **Clear Cache**

Programmatically:
```php
$olaMapService = app(\App\Services\OlaMapService::class);
$olaMapService->clearCache();
```

Via Artisan:
```bash
php artisan cache:clear
```

---

## 🚨 Error Handling

### **Common Errors**

1. **API Key Not Configured**
   ```json
   {
     "success": false,
     "message": "Ola Maps API key not configured"
   }
   ```
   **Solution:** Add `OLA_MAPS_API_KEY` to `.env`

2. **Invalid Coordinates**
   ```json
   {
     "success": false,
     "message": "Validation failed",
     "errors": {
       "latitude": ["The latitude must be between -90 and 90."]
     }
   }
   ```

3. **No Valid Locations**
   ```json
   {
     "success": false,
     "message": "Not enough valid locations for route optimization"
   }
   ```
   **Solution:** Ensure customers have latitude/longitude set

4. **API Timeout**
   ```json
   {
     "success": false,
     "message": "Failed to optimize route"
   }
   ```
   **Solution:** Increase `OLA_MAPS_TIMEOUT` in `.env`

---

## 📈 Performance Considerations

### **Caching**

- Responses are cached for 60 minutes by default
- Reduces API calls to Ola Maps
- Improves response time
- Reduces API costs

### **Rate Limiting**

Ola Maps has rate limits. Consider:
- Enabling caching (recommended)
- Implementing request queuing for bulk operations
- Monitoring API usage

### **Optimization Tips**

1. **Set customer locations upfront** - Geocode addresses when creating/updating customers
2. **Use batch operations** - Optimize multiple deliveries at once instead of individual requests
3. **Cache responses** - Keep cache enabled for production
4. **Monitor logs** - Check `storage/logs/laravel.log` for API errors

---

## 🔐 Security

### **API Key Protection**

- Never commit `.env` file to version control
- Use environment variables for API key
- Rotate API keys regularly
- Monitor API usage for anomalies

### **Access Control**

- Routes are protected by `auth:sanctum` middleware
- Only `delivery_staff`, `manager`, and `business_owner` roles can access
- All responses are scoped to user's branch context

---

## 🎯 Next Steps

### **For Development**

1. ✅ Set up Ola Maps API key
2. ✅ Run migrations
3. ✅ Test endpoints with Postman
4. ✅ Add customer/branch locations
5. ✅ Test route optimization with real data

### **For Production**

1. Get production Ola Maps API key
2. Set appropriate cache duration
3. Configure monitoring and alerts
4. Set up error tracking (Sentry, Bugsnag)
5. Monitor API usage and costs

---

## 📚 Additional Resources

- [Ola Maps Documentation](https://maps.olakrutrim.com/docs)
- [Ola Maps API Reference](https://maps.olakrutrim.com/api)
- [Laravel HTTP Client](https://laravel.com/docs/http-client)
- [Laravel Caching](https://laravel.com/docs/cache)

---

## ✅ Checklist

Before deploying to production:

- [ ] Ola Maps API key configured
- [ ] Migrations run successfully
- [ ] Customer locations populated
- [ ] Branch locations populated
- [ ] All tests passing
- [ ] Cache configuration optimized
- [ ] Error monitoring set up
- [ ] API usage monitoring enabled
- [ ] Documentation reviewed
- [ ] Android app tested with backend

---

**Implementation Complete!** 🎉

All backend endpoints are ready for the Android app to consume. The mobile app can now:
- Get optimized delivery routes
- Display turn-by-turn directions
- Show accurate addresses from GPS coordinates
- Navigate efficiently between deliveries

All map complexity is handled by the backend - the Android app just displays the data!
