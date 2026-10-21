<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PortalBusinessController extends Controller
{
    use ApiResponse;

    /**
     * Display a listing of all businesses (Portal Owner only)
     */
    public function index(Request $request)
    {
        $query = Business::query();

        // Apply filters
        if ($request->filled('status')) {
            $query->where('subscription_status', $request->status);
        }

        if ($request->filled('type')) {
            $query->where('business_type', $request->type);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('business_name', 'like', "%{$search}%")
                    ->orWhere('business_code', 'like', "%{$search}%")
                    ->orWhere('contact_person', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $perPage = (int) $request->get('per_page', 20);
        $perPage = max(1, min($perPage, 200));

        // Note: Don't use withCount for customers as it triggers PortalOwnerContextScope
        // which requires business context that we don't have when viewing all businesses
        $businesses = $query->with(['branches', 'businessOwners'])
            ->withCount(['branches', 'users'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        // Manually add customer count for each business (bypass scope)
        foreach ($businesses as $business) {
            $business->customers_count = \App\Models\Customer::withoutGlobalScopes()
                ->where('business_id', $business->id)
                ->count();
        }

        return $this->successResponse($businesses, 'Businesses retrieved successfully');
    }

    /**
     * Store a newly created business
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'business_name' => 'required|string|max:255',
            'business_code' => [
                'nullable', 'string', 'max:50',
                Rule::unique('businesses', 'business_code')->where(fn ($q) => $q->whereNull('deleted_at')),
            ],
            'contact_person' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'business_type' => ['required', Rule::in(['dairy', 'milk_delivery', 'food_beverage', 'other'])],
            'subscription_plan' => ['required', Rule::in(['basic', 'standard', 'premium', 'enterprise'])],
            'trial_days' => 'nullable|integer|min:0|max:90',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $trialDays = $request->trial_days ?? 14; // Default 14 days trial

        $business = Business::create([
            'business_name' => $request->business_name,
            // Leave business_code empty when absent: the Business model boot hook
            // auto-generates a readable code (acronym + sequence) via CodeGeneratorService.
            'business_code' => $request->business_code,
            'contact_person' => $request->contact_person,
            'email' => $request->email,
            'phone' => $request->phone,
            'address' => $request->address,
            'business_type' => $request->business_type,
            'subscription_plan' => $request->subscription_plan,
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays($trialDays),
            'is_active' => true,
        ]);

        // Create a default branch for the business (readable, collision-safe code)
        $defaultBranch = Branch::create([
            'business_id' => $business->id,
            'name' => $request->business_name.' - Main Branch',
            'code' => app(\App\Services\CodeGeneratorService::class)->branchCode($business),
            'address' => $request->address,
            'phone' => $request->phone,
            'is_active' => true,
        ]);

        $business->load(['branches', 'businessOwners']);

        return $this->createdResponse($business, 'Business created successfully');
    }

    /**
     * Display the specified business
     */
    public function show(Business $business)
    {
        $business->load([
            'branches' => function ($query) {
                $query->withCount(['users', 'customers']);
            },
            'businessOwners',
        ]);

        $statistics = $business->getStatistics();

        return $this->successResponse([
            'business' => $business,
            'statistics' => $statistics,
        ], 'Business details retrieved successfully');
    }

    /**
     * Update the specified business
     */
    public function update(Request $request, Business $business)
    {
        $validator = Validator::make($request->all(), [
            'business_name' => 'sometimes|string|max:255',
            'contact_person' => 'sometimes|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'business_type' => ['sometimes', Rule::in(['dairy', 'milk_delivery', 'food_beverage', 'other'])],
            'subscription_plan' => ['sometimes', Rule::in(['basic', 'standard', 'premium', 'enterprise'])],
            'subscription_status' => ['sometimes', Rule::in(['trial', 'active', 'suspended', 'cancelled'])],
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $business->update($request->only([
            'business_name', 'contact_person', 'email', 'phone', 'address',
            'business_type', 'subscription_plan', 'subscription_status', 'is_active',
        ]));

        return $this->successResponse($business, 'Business updated successfully');
    }

    /**
     * Remove the specified business
     */
    public function destroy(Business $business)
    {
        // Check if business has users
        if ($business->users()->count() > 0) {
            return $this->validationErrorResponse([
                'users' => ['Cannot delete business with existing users. Please reassign or remove users first.'],
            ]);
        }

        // Check if business has customers
        if ($business->customers()->count() > 0) {
            return $this->validationErrorResponse([
                'customers' => ['Cannot delete business with existing customers. Please migrate customers first.'],
            ]);
        }

        $businessName = $business->business_name;
        $business->delete();

        return $this->successResponse(null, "Business '{$businessName}' deleted successfully");
    }

    /**
     * Create a Business Owner for a specific business
     */
    public function createOwner(Request $request, Business $business)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255|unique:users,email',
            'phone' => 'required|string|max:20|unique:users,phone',
            'password' => 'required|string|min:8',
            'branch_id' => 'required|uuid|exists:branches,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        // Verify the branch belongs to this business
        $branch = Branch::where('id', $request->branch_id)
            ->where('business_id', $business->id)
            ->first();

        if (! $branch) {
            return $this->validationErrorResponse([
                'branch_id' => ['Selected branch does not belong to this business'],
            ]);
        }

        // Create the Business Owner user
        $user = User::create([
            'business_id' => $business->id,
            'branch_id' => $request->branch_id,
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'password' => Hash::make($request->password),
            'is_active' => true,
        ]);

        // Assign business_owner role
        $user->roles()->create(['role' => 'business_owner']);

        $user->load(['roles', 'branch']);

        return $this->createdResponse([
            'user' => $user,
            'business' => $business->only(['id', 'business_name', 'business_code']),
        ], 'Business Owner created successfully');
    }

    /**
     * Get business statistics overview
     */
    public function statistics(Request $request)
    {
        // Portal-level statistics - bypass multi-tenancy scopes
        // Portal Owners view platform-wide stats without business context
        $stats = [
            'total_businesses' => Business::count(),
            'active_businesses' => Business::where('is_active', true)->count(),
            'trial_businesses' => Business::where('subscription_status', 'trial')->count(),
            'active_subscriptions' => Business::where('subscription_status', 'active')->count(),
            'suspended_businesses' => Business::where('subscription_status', 'suspended')->count(),
            'total_users' => User::withoutGlobalScopes()->count(),
            'total_customers' => \App\Models\Customer::withoutGlobalScopes()->count(),
            'businesses_by_type' => Business::selectRaw('business_type, COUNT(*) as count')
                ->groupBy('business_type')
                ->pluck('count', 'business_type'),
            'businesses_by_plan' => Business::selectRaw('subscription_plan, COUNT(*) as count')
                ->groupBy('subscription_plan')
                ->pluck('count', 'subscription_plan'),
        ];

        return $this->successResponse($stats, 'Portal statistics retrieved successfully');
    }
}
