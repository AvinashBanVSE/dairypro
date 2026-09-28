package com.dairypro.mobile.data.model

import com.google.gson.annotations.SerializedName

/**
 * Map-related models for backend-based map integration
 * Backend uses Ola Maps or other providers, Android app consumes the data
 */

data class DeliveryRoute(
    @SerializedName("delivery_id")
    val deliveryId: String,
    @SerializedName("route_polyline")
    val routePolyline: String,  // Encoded polyline from backend
    @SerializedName("distance_meters")
    val distanceMeters: Int,
    @SerializedName("duration_seconds")
    val durationSeconds: Int,
    @SerializedName("waypoints")
    val waypoints: List<Waypoint>,
    @SerializedName("instructions")
    val instructions: List<RouteInstruction>
)

data class Waypoint(
    @SerializedName("latitude")
    val latitude: Double,
    @SerializedName("longitude")
    val longitude: Double,
    @SerializedName("address")
    val address: String,
    @SerializedName("type")
    val type: String  // 'start', 'delivery', 'end'
)

data class RouteInstruction(
    @SerializedName("step")
    val step: Int,
    @SerializedName("instruction")
    val instruction: String,
    @SerializedName("distance_meters")
    val distanceMeters: Int,
    @SerializedName("duration_seconds")
    val durationSeconds: Int,
    @SerializedName("maneuver")
    val maneuver: String?  // 'turn_left', 'turn_right', 'straight', etc.
)

data class OptimizedRouteResponse(
    @SerializedName("routes")
    val routes: List<DeliveryRoute>,
    @SerializedName("total_distance_meters")
    val totalDistanceMeters: Int,
    @SerializedName("total_duration_seconds")
    val totalDurationSeconds: Int,
    @SerializedName("optimized_order")
    val optimizedOrder: List<String>,  // Delivery IDs in optimized order
    @SerializedName("map_provider")
    val mapProvider: String  // 'ola_maps', 'google_maps', etc.
)

data class LocationCoordinates(
    @SerializedName("latitude")
    val latitude: Double,
    @SerializedName("longitude")
    val longitude: Double
)

data class RouteRequest(
    @SerializedName("delivery_ids")
    val deliveryIds: List<String>,
    @SerializedName("start_location")
    val startLocation: LocationCoordinates?,
    @SerializedName("optimize_route")
    val optimizeRoute: Boolean = true
)

data class ReverseGeocodeResponse(
    @SerializedName("latitude")
    val latitude: Double,
    @SerializedName("longitude")
    val longitude: Double,
    @SerializedName("formatted_address")
    val formattedAddress: String,
    @SerializedName("locality")
    val locality: String?,
    @SerializedName("city")
    val city: String?,
    @SerializedName("state")
    val state: String?,
    @SerializedName("postal_code")
    val postalCode: String?
)
