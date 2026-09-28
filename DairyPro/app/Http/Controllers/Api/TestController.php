<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class TestController extends Controller
{
    use ApiResponse;
    public function testUsers(Request $request): JsonResponse
    {
        $currentUser = $request->user();
        
        if (!$currentUser) {
            return $this->errorResponse('No authenticated user', 401);
        }
        
        $query = User::with(['business', 'branch', 'roles']);
        
        // Apply business-level scoping
        if ($currentUser->hasRole('business_owner')) {
            $query->where('business_id', $currentUser->business_id);
        }
        
        // Branch filtering
        if ($request->has('branch_id') && $currentUser->hasAnyRole(['business_owner', 'portal_owner'])) {
            $query->where('branch_id', $request->get('branch_id'));
        }
        
        // Exclude current user
        $query->where('id', '!=', $currentUser->id);
        
        $users = $query->get();
        
        return $this->successResponse([
            'current_user' => [
                'id' => $currentUser->id,
                'name' => $currentUser->name,
                'business_id' => $currentUser->business_id,
                'branch_id' => $currentUser->branch_id,
                'roles' => $currentUser->roles->pluck('role')->toArray()
            ],
            'query_sql' => $query->toSql(),
            'query_bindings' => $query->getBindings(),
            'users_count' => $users->count(),
            'users' => $users->map(function($user) {
                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'business_id' => $user->business_id,
                    'branch_id' => $user->branch_id,
                    'roles' => $user->roles->pluck('role')->toArray()
                ];
            })
        ]);
    }
}
