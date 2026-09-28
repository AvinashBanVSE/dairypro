package com.dairypro.mobile.utils

import retrofit2.HttpException
import java.io.IOException
import java.net.SocketTimeoutException
import java.net.UnknownHostException

/**
 * Centralized error handling for consistent error messages
 */
object ErrorHandler {
    
    /**
     * Convert exception to user-friendly error message
     */
    fun getErrorMessage(exception: Throwable): String {
        return when (exception) {
            is UnknownHostException -> {
                "No internet connection. Please check your network."
            }
            is SocketTimeoutException -> {
                "Connection timeout. Please try again."
            }
            is IOException -> {
                "Network error. Please check your connection."
            }
            is HttpException -> {
                when (exception.code()) {
                    400 -> "Invalid request. Please check your input."
                    401 -> "Session expired. Please login again."
                    403 -> "You don't have permission to perform this action."
                    404 -> "Requested resource not found."
                    409 -> "A conflict occurred. Data may already exist."
                    422 -> "Validation failed. Please check your input."
                    500 -> "Server error. Please try again later."
                    502, 503 -> "Service temporarily unavailable. Please try again."
                    else -> "An error occurred (${exception.code()})"
                }
            }
            else -> {
                exception.localizedMessage ?: "An unexpected error occurred"
            }
        }
    }
    
    /**
     * Check if error is network-related
     */
    fun isNetworkError(exception: Throwable): Boolean {
        return exception is UnknownHostException ||
               exception is SocketTimeoutException ||
               exception is IOException
    }
    
    /**
     * Check if error is authentication-related
     */
    fun isAuthError(exception: Throwable): Boolean {
        return exception is HttpException && exception.code() == 401
    }
    
    /**
     * Check if error is validation-related
     */
    fun isValidationError(exception: Throwable): Boolean {
        return exception is HttpException && (exception.code() == 400 || exception.code() == 422)
    }
    
    /**
     * Get retry-able status
     */
    fun isRetryable(exception: Throwable): Boolean {
        return when (exception) {
            is UnknownHostException,
            is SocketTimeoutException,
            is IOException -> true
            is HttpException -> exception.code() in listOf(408, 429, 500, 502, 503, 504)
            else -> false
        }
    }
    
    /**
     * Handle common API errors
     */
    sealed class ApiError(val message: String) {
        object NetworkError : ApiError("No internet connection")
        object TimeoutError : ApiError("Request timed out")
        object UnauthorizedError : ApiError("Please login again")
        object ForbiddenError : ApiError("Access denied")
        object NotFoundError : ApiError("Resource not found")
        object ValidationError : ApiError("Invalid data")
        object ServerError : ApiError("Server error occurred")
        object ServiceUnavailable : ApiError("Service unavailable")
        data class UnknownError(val errorMessage: String) : ApiError(errorMessage)
        
        companion object {
            fun from(exception: Throwable): ApiError {
                return when (exception) {
                    is UnknownHostException -> NetworkError
                    is SocketTimeoutException -> TimeoutError
                    is HttpException -> {
                        when (exception.code()) {
                            401 -> UnauthorizedError
                            403 -> ForbiddenError
                            404 -> NotFoundError
                            400, 422 -> ValidationError
                            500 -> ServerError
                            502, 503 -> ServiceUnavailable
                            else -> UnknownError(getErrorMessage(exception))
                        }
                    }
                    else -> UnknownError(getErrorMessage(exception))
                }
            }
        }
    }
}
