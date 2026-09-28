<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * AuthController - Authentication and session management
 * 
 * Handles user authentication, token generation, and profile management.
 * Uses Laravel Sanctum for API token authentication with 24-hour expiration.
 * 
 * Features: Phone-based login, token management, profile updates, password changes.
 * Security: Active account check, token expiration, current password verification.
 * Multi-Tenancy: Users authenticated with branch/business context.
 * 
 * @package App\Http\Controllers\Api
 */
class AuthController extends Controller
{
    use ApiResponse;
    
    /**
     * Login user and create authentication token
     * 
     * Authenticates user by phone and password, creates API token for subsequent requests.
     * 
     * Validation:
     * - phone: Required, string (primary authentication identifier)
     * - password: Required, string (plaintext, hashed for comparison)
     * 
     * Authentication Process:
     * 1. Find user by phone number
     * 2. Verify password with bcrypt hash comparison
     * 3. Check if account is active (is_active = true)
     * 4. Update last_login_at timestamp
     * 5. Load user relationships (branch, roles)
     * 6. Create Sanctum token with 24-hour expiration
     * 7. Return user data and token
     * 
     * Token Details:
     * - Type: Laravel Sanctum personal access token
     * - Expiration: 24 hours from creation
     * - Name: User agent string (for tracking)
     * - Abilities: ['*'] (full access)
     * 
     * Security Checks:
     * - Password verification via Hash::check()
     * - Active account enforcement (is_active must be true)
     * - Returns 401 for inactive accounts
     * - Returns 422 for invalid credentials
     * 
     * Response:
     * {
     *   "user": { full user resource with branch and roles },
     *   "token": "plaintext_token_string"
     * }
     * 
     * Use Cases:
     * - Web application login
     * - Mobile app authentication
     * - API client authentication
     * - Session initialization
     * 
     * Important Notes:
     * - Token must be included in subsequent requests as Bearer token
     * - Token expires after 24 hours, requires re-login
     * - Inactive accounts cannot login (security measure)
     * - Phone number is case-sensitive
     * 
     * @param Request $request HTTP request with phone and password
     * @return JsonResponse User data and authentication token
     * @throws \Illuminate\Validation\ValidationException if credentials invalid
     */
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'phone' => 'required|string',
            'password' => 'required|string',
        ]);

        $user = User::where('phone', $request->phone)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'phone' => ['The provided credentials are incorrect.'],
            ]);
        }

        // Check if user is active
        if (!$user->is_active) {
            return $this->unauthorizedResponse('Account is inactive');
        }

        // Update last login
        $user->update(['last_login_at' => now()]);

        // Load relationships (including business for business owners)
        $user->load(['branch', 'business', 'roles']);

        // Create token with expiration (24 hours)
        $expiresAt = now()->addHours(24);
        $token = $user->createToken(
            $request->userAgent() ?? 'unknown',
            ['*'],
            $expiresAt
        )->plainTextToken;

        return $this->successResponse([
            'user' => new UserResource($user),
            'token' => $token,
        ], 'Login successful');
    }

    /**
     * Logout user (revoke current access token)
     * 
     * Revokes the current authentication token, effectively logging out the user.
     * 
     * Security:
     * - Only revokes the current token (user's active session)
     * - Other tokens remain valid (if user logged in from multiple devices)
     * - Prevents further API access with this token
     * 
     * Process:
     * - Identifies current access token from Bearer authorization
     * - Deletes token from personal_access_tokens table
     * - Token becomes invalid immediately
     * 
     * Use Cases:
     * - User-initiated logout
     * - Security-forced logout
     * - Session timeout handling
     * - Device logout (doesn't affect other devices)
     * 
     * @param Request $request HTTP request with Bearer token
     * @return JsonResponse Success confirmation
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return $this->successResponse(null, 'Logged out successfully');
    }

    /**
     * Get current authenticated user profile
     * 
     * Retrieves authenticated user's complete profile information including
     * branch context and role assignments.
     * 
     * Relationships Loaded:
     * - branch: User's assigned branch with business info
     * - roles: All roles assigned to user
     * 
     * Response:
     * - user: Complete user resource with:
     *   - Personal info (name, email, phone)
     *   - Branch assignment
     *   - Role assignments
     *   - Account status
     *   - Last login timestamp
     * 
     * Use Cases:
     * - Profile page display
     * - Permission checking
     * - Context initialization
     * - User info display in UI
     * 
     * @param Request $request HTTP request with authenticated user
     * @return JsonResponse User profile data
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        
        // Load relationships explicitly (eager loading branch/business in model
        // causes authentication issues with global scopes)
        $user->load(['branch', 'business']);

        return $this->successResponse([
            'user' => new UserResource($user),
        ]);
    }

    /**
     * Update current user profile with password change support
     * 
     * Allows authenticated user to update their own profile information
     * including password change with current password verification.
     * 
     * Validation:
     * - name: Optional, string, max 255 characters
     * - email: Optional, valid email, max 255, unique (excluding current user)
     * - phone: Optional, string, max 20, unique (excluding current user)
     * - current_password: Required when changing password (security measure)
     * - password: Optional, min 8 characters, must be confirmed
     * 
     * Password Change Process:
     * 1. User must provide current_password
     * 2. Verify current_password matches stored hash
     * 3. If verification fails, return 422 error
     * 4. If verified, hash new password with bcrypt
     * 5. Update password in database
     * 
     * Security Measures:
     * - Current password verification (prevents unauthorized password changes)
     * - Password confirmation required (password_confirmation field)
     * - Bcrypt hashing for new password
     * - Unique constraint enforcement for email/phone
     * 
     * Updateable Fields:
     * - name: User's display name
     * - email: User's email address
     * - phone: User's phone number
     * - password: User's login password
     * 
     * Non-Updateable Fields:
     * - branch_id: Cannot change own branch assignment
     * - business_id: Cannot change business assignment
     * - roles: Cannot change own roles
     * - is_active: Cannot change own active status
     * 
     * Use Cases:
     * - Update personal information
     * - Change password for security
     * - Update contact details
     * - Correct profile information
     * 
     * @param Request $request HTTP request with profile updates
     * @return JsonResponse Updated user profile
     * @throws \Illuminate\Validation\ValidationException if current password incorrect
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $request->validate([
            'name' => 'sometimes|string|max:255',
            'email' => 'sometimes|nullable|email|max:255|unique:users,email,' . $user->id,
            'phone' => 'sometimes|string|max:20|unique:users,phone,' . $user->id,
            'current_password' => 'required_with:password|string',
            'password' => 'sometimes|string|min:8|confirmed',
        ]);

        // Verify current password if changing password
        if ($request->has('password')) {
            if (!Hash::check($request->current_password, $user->password)) {
                throw ValidationException::withMessages([
                    'current_password' => ['The current password is incorrect.'],
                ]);
            }
        }

        // Update user data
        $updateData = $request->only(['name', 'email', 'phone']);
        
        if ($request->has('password')) {
            $updateData['password'] = Hash::make($request->password);
        }

        $user->update($updateData);
        $user->load(['branch', 'business', 'roles']);

        return $this->successResponse([
            'user' => new UserResource($user),
        ], 'Profile updated successfully');
    }
}
