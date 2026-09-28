<?php

namespace App\Http\Traits;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * API Response Trait
 * 
 * Provides consistent JSON response structure across all API endpoints
 * 
 * Standard Success Response:
 * {
 *     "success": true,
 *     "data": {...},
 *     "message": "Operation completed successfully"
 * }
 * 
 * Standard Error Response:
 * {
 *     "success": false,
 *     "message": "Error message",
 *     "errors": {...}  // Optional validation errors
 * }
 */
trait ApiResponse
{
    /**
     * Return a success JSON response
     *
     * @param mixed $data Response data
     * @param string|null $message Success message
     * @param int $status HTTP status code
     * @return JsonResponse
     */
    protected function successResponse($data = null, ?string $message = null, int $status = 200): JsonResponse
    {
        $response = [
            'success' => true,
        ];

        if ($data !== null) {
            $response['data'] = $data;
        }

        if ($message !== null) {
            $response['message'] = $message;
        }

        return response()->json($response, $status);
    }

    /**
     * Return an error JSON response
     *
     * @param string $message Error message
     * @param int $status HTTP status code
     * @param array|null $errors Validation errors or additional error details
     * @return JsonResponse
     */
    protected function errorResponse(string $message, int $status = 400, ?array $errors = null): JsonResponse
    {
        $response = [
            'success' => false,
            'message' => $message,
        ];

        if ($errors !== null) {
            $response['errors'] = $errors;
        }

        return response()->json($response, $status);
    }

    /**
     * Return a paginated JSON response
     *
     * @param LengthAwarePaginator|ResourceCollection $paginator Paginated data
     * @param string|null $message Success message
     * @return JsonResponse
     */
    protected function paginatedResponse($paginator, ?string $message = null): JsonResponse
    {
        $response = [
            'success' => true,
        ];

        // Handle ResourceCollection
        if ($paginator instanceof ResourceCollection) {
            $paginatorData = $paginator->response()->getData(true);
            $response['data'] = $paginatorData['data'];
            if (isset($paginatorData['meta'])) {
                $response['pagination'] = $paginatorData['meta'];
            }
            if (isset($paginatorData['links'])) {
                $response['links'] = $paginatorData['links'];
            }
        } 
        // Handle LengthAwarePaginator
        elseif ($paginator instanceof LengthAwarePaginator) {
            $response['data'] = $paginator->items();
            $response['pagination'] = [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ];
        }

        if ($message !== null) {
            $response['message'] = $message;
        }

        return response()->json($response);
    }

    /**
     * Return a created resource response (HTTP 201)
     *
     * @param mixed $data Created resource data
     * @param string|null $message Success message
     * @return JsonResponse
     */
    protected function createdResponse($data, ?string $message = null): JsonResponse
    {
        return $this->successResponse($data, $message ?? 'Resource created successfully', 201);
    }

    /**
     * Return a validation error response (HTTP 422)
     *
     * @param array $errors Validation errors
     * @param string|null $message Error message
     * @return JsonResponse
     */
    protected function validationErrorResponse(array $errors, ?string $message = null): JsonResponse
    {
        return $this->errorResponse($message ?? 'Validation failed', 422, $errors);
    }

    /**
     * Return an unauthorized response (HTTP 401)
     *
     * @param string|null $message Error message
     * @return JsonResponse
     */
    protected function unauthorizedResponse(?string $message = null): JsonResponse
    {
        return $this->errorResponse($message ?? 'Unauthorized', 401);
    }

    /**
     * Return a forbidden response (HTTP 403)
     *
     * @param string|null $message Error message
     * @return JsonResponse
     */
    protected function forbiddenResponse(?string $message = null): JsonResponse
    {
        return $this->errorResponse($message ?? 'Forbidden', 403);
    }

    /**
     * Return a not found response (HTTP 404)
     *
     * @param string|null $message Error message
     * @return JsonResponse
     */
    protected function notFoundResponse(?string $message = null): JsonResponse
    {
        return $this->errorResponse($message ?? 'Resource not found', 404);
    }

    /**
     * Return a server error response (HTTP 500)
     *
     * @param string|null $message Error message
     * @return JsonResponse
     */
    protected function serverErrorResponse(?string $message = null): JsonResponse
    {
        return $this->errorResponse($message ?? 'Internal server error', 500);
    }

    /**
     * Return a no content response (HTTP 204)
     *
     * @return JsonResponse
     */
    protected function noContentResponse(): JsonResponse
    {
        return response()->json(null, 204);
    }
}
