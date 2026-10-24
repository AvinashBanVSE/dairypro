<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reject malformed tenant-context identifiers before they reach a query.
 *
 * The context headers are ingested verbatim by {@see HandlePortalOwnerContext},
 * and several consumers pass the raw value straight into an Eloquent lookup or
 * `where('id', ...)`. A non-UUID value makes PostgreSQL raise SQLSTATE 22P02
 * ("invalid input syntax for type uuid"), which surfaces to the caller as an
 * HTTP 500 whose message contains the SQL text and bindings whenever
 * APP_DEBUG is enabled. Failing fast here keeps the value out of the database
 * and turns the symptom into a 400 the client can act on.
 *
 * Validation is format-only and version-agnostic (Str::isUuid with a null
 * version), so the project's UUIDv7 identifiers pass alongside UUIDv4. This
 * middleware deliberately does NOT decide whether a well-formed identifier is
 * authorized: a valid-but-unauthorized branch stays a 403, owned by
 * {@see EnforceBusinessBinding}.
 */
class ValidateContextHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($businessId = $request->header('X-Business-Context')) {
            if (! Str::isUuid($businessId)) {
                return response()->json([
                    'success' => false,
                    'message' => 'X-Business-Context must be a valid UUID.',
                    'error_code' => 'MALFORMED_CONTEXT',
                ], 400);
            }
        }

        if ($branchId = $request->header('X-Branch-Context')) {
            if (! Str::isUuid($branchId)) {
                return response()->json([
                    'success' => false,
                    'message' => 'X-Branch-Context must be a valid UUID.',
                    'error_code' => 'MALFORMED_CONTEXT',
                ], 400);
            }
        }

        return $next($request);
    }
}
