<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Sanctum\HasApiTokens;
use App\Models\Scopes\PortalOwnerContextScope;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasUuids, SoftDeletes, HasApiTokens;

    /**
     * The relationships that should always be loaded.
     * Note: Only roles are eager loaded. Branch and business are loaded explicitly
     * in AuthController to avoid authentication issues with global scopes.
     */
    protected $with = ['roles'];

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'business_id',
        'branch_id',
        'name',
        'email',
        'phone',
        'password',
        'is_active',
        'last_login_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array<int, string>
     */
    protected $appends = [
        'role',
    ];

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Boot the model and add global scopes
     */
    protected static function booted(): void
    {
        // Add multi-tenancy scope for consistency
        // Portal owners are handled specially by the scope
        static::addGlobalScope(new PortalOwnerContextScope());
    }

    /**
     * Get the business this user belongs to
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get the branch this user belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the roles for this user (many-to-many)
     */
    public function roles(): HasMany
    {
        return $this->hasMany(UserRole::class, 'user_id');
    }

    /**
     * Get the permissions for this user
     */
    public function permissions(): HasMany
    {
        return $this->hasMany(UserPermission::class, 'user_id');
    }

    /**
     * Get deliveries assigned to this user
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class, 'assigned_to');
    }

    /**
     * Get counter sales created by this user
     */
    public function counterSales(): HasMany
    {
        return $this->hasMany(CounterSale::class, 'created_by');
    }

    /**
     * Get payments recorded by this user
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'recorded_by');
    }

    /**
     * Get the user's primary role for display
     * Accessor for the appended 'role' attribute
     */
    public function getRoleAttribute(): ?string
    {
        return $this->roles()->value('role');
    }

    /**
     * Check if user has a specific role
     */
    public function hasRole(string $role): bool
    {
        return $this->roles()->where('role', $role)->exists();
    }

    /**
     * Check if user has any of the given roles
     */
    public function hasAnyRole(array $roles): bool
    {
        return $this->roles()->whereIn('role', $roles)->exists();
    }

    /**
     * Check if user has a specific permission (dynamic permissions)
     * Format: resource.action (e.g., 'product.create', 'invoice.delete')
     */
    public function hasPermission(string $resource, string $action): bool
    {
        return $this->permissions()
            ->where('resource', $resource)
            ->where('action', $action)
            ->exists();
    }

    /**
     * Check if user has permission OR role-based access (hybrid check)
     * This combines dynamic permissions with role-based permissions
     */
    public function canPerformAction(string $resource, string $action, array $allowedRoles = []): bool
    {
        // First check for explicit denial - highest priority
        if ($this->isPermissionDenied($resource, $action)) {
            return false;
        }

        // Second check if user has explicit permission granted
        if ($this->hasPermission($resource, $action)) {
            return true;
        }

        // Finally fall back to role-based check
        if (!empty($allowedRoles) && $this->hasAnyRole($allowedRoles)) {
            return true;
        }

        return false;
    }

    /**
     * Grant a permission to this user
     */
    public function grantPermission(string $resource, string $action, ?string $grantedBy = null): void
    {
        UserPermission::grant($this->id, 'granted', $resource, $action, $grantedBy);
    }

    /**
     * Revoke a permission from this user
     */
    public function revokePermission(string $resource, string $action): bool
    {
        return UserPermission::revoke($this->id, 'granted', $resource, $action);
    }

    /**
     * Get all permissions for this user as an array
     */
    public function getAllPermissions(): array
    {
        return $this->permissions()
            ->get()
            ->map(fn($p) => [
                'resource' => $p->resource,
                'action' => $p->action,
                'permission' => "{$p->resource}.{$p->action}",
                'granted_at' => $p->created_at,
                'granted_by' => $p->granted_by,
            ])
            ->toArray();
    }

    /**
     * Check if user has been explicitly denied a permission
     * This allows for explicit denials that override role-based permissions
     */
    public function isPermissionDenied(string $resource, string $action): bool
    {
        return $this->permissions()
            ->where('resource', $resource)
            ->where('action', $action)
            ->where('permission', 'denied')
            ->exists();
    }

    /**
     * Deny a permission explicitly (overrides role-based access)
     */
    public function denyPermission(string $resource, string $action, ?string $deniedBy = null): void
    {
        // Remove any existing grants first
        UserPermission::revoke($this->id, 'granted', $resource, $action);
        
        // Add explicit denial
        UserPermission::grant($this->id, 'denied', $resource, $action, $deniedBy);
    }

    /**
     * Clear a permission denial
     */
    public function clearDenial(string $resource, string $action): bool
    {
        return UserPermission::revoke($this->id, 'denied', $resource, $action);
    }

    /**
     * Check if user can access a specific model/resource
     * This is the main method for checking permissions in controllers and policies
     */
    public function canAccessResource(string $resource, string $action = 'viewAny'): bool
    {
        // Define role-based access for each resource
        $rolePermissions = [
            'customer' => ['portal_owner', 'business_owner', 'manager', 'accountant', 'counter_staff'],
            'delivery' => ['portal_owner', 'business_owner', 'manager', 'delivery_staff'],
            'product' => ['portal_owner', 'business_owner', 'manager', 'delivery_staff', 'counter_staff'],
            'inventory' => ['portal_owner', 'business_owner', 'manager', 'accountant', 'counter_staff'],
            'subscription' => ['portal_owner', 'business_owner', 'manager', 'counter_staff', 'delivery_staff'],
            'counter_sale' => ['portal_owner', 'business_owner', 'manager', 'counter_staff'],
            'invoice' => ['portal_owner', 'business_owner', 'manager', 'accountant', 'counter_staff'],
            'payment' => ['portal_owner', 'business_owner', 'manager', 'accountant', 'counter_staff'],
            'report' => ['portal_owner', 'business_owner', 'manager', 'accountant'],
            'user' => ['portal_owner', 'business_owner', 'manager'],
            'branch' => ['portal_owner', 'business_owner'],
            'supplier' => ['portal_owner', 'business_owner', 'manager', 'accountant'],
            'purchase_order' => ['portal_owner', 'business_owner', 'manager', 'accountant'],
            'goods_receipt' => ['portal_owner', 'business_owner', 'manager', 'accountant'],
            'taxonomy' => ['portal_owner', 'business_owner', 'manager'],
        ];

        $allowedRoles = $rolePermissions[$resource] ?? [];
        return $this->canPerformAction($resource, $action, $allowedRoles);
    }

    /**
     * Get all resources the user has access to
     * Used for frontend navigation filtering
     */
    public function getAccessibleResources(): array
    {
        $allResources = [
            'customer' => 'Customers',
            'delivery' => 'Deliveries', 
            'product' => 'Products',
            'inventory' => 'Inventory',
            'subscription' => 'Subscriptions',
            'counter_sale' => 'POS/Counter Sales',
            'invoice' => 'Invoices',
            'payment' => 'Payments',
            'report' => 'Reports',
            'user' => 'Users',
            'branch' => 'Branches',
            'supplier' => 'Suppliers',
            'purchase_order' => 'Purchase Orders',
            'goods_receipt' => 'Goods Receipts',
            'taxonomy' => 'Taxonomy',
        ];

        $accessible = [];
        foreach ($allResources as $resource => $label) {
            if ($this->canAccessResource($resource)) {
                $accessible[$resource] = $label;
            }
        }

        return $accessible;
    }
}
