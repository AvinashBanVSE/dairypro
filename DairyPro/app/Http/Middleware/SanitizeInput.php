<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SanitizeInput
{
    /**
     * Handle an incoming request.
     *
     * Sanitizes all input data to prevent XSS attacks by:
     * 1. Trimming whitespace from strings
     * 2. Stripping dangerous HTML/JavaScript tags
     * 3. Converting special characters to HTML entities
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Get all input data
        $input = $request->all();

        // Sanitize the input recursively
        $sanitized = $this->sanitizeArray($input);

        // Replace the request input with sanitized data
        $request->merge($sanitized);

        return $next($request);
    }

    /**
     * Recursively sanitize array data
     */
    protected function sanitizeArray(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->sanitizeArray($value);
            } elseif (is_string($value)) {
                $data[$key] = $this->sanitizeString($value);
            }
        }

        return $data;
    }

    /**
     * Sanitize string data
     *
     * This method:
     * 1. Trims whitespace
     * 2. Strips dangerous tags (script, iframe, object, embed, etc.)
     * 3. Converts special characters to HTML entities
     */
    protected function sanitizeString(string $value): string
    {
        // Trim whitespace
        $value = trim($value);

        // Skip sanitization for empty strings
        if (empty($value)) {
            return $value;
        }

        // Remove any HTML/XML tags but preserve inner text (so required fields are not emptied)
        // Allow some basic formatting tags if needed
        $allowedTags = '<b><i><u><strong><em><br><p>';
        $value = strip_tags($value, $allowedTags);

        // Convert special characters to HTML entities
        // This prevents any remaining XSS attempts
        $value = htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8', false);

        // Remove any javascript: or data: protocols in attributes
        $value = preg_replace('/(?:javascript|data|vbscript):/i', '', $value);

        // Remove any on* event handlers (onclick, onerror, etc.)
        $value = preg_replace('/\bon\w+\s*=/i', '', $value);

        return $value;
    }
}
