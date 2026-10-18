<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserPermission extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_id',
        'permission',
        'resource',
        'action',
        'granted_by',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public $timestamps = false;

    /**
     * Get the user this permission belongs to
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the user who granted this permission
     */
    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    /**
     * Check if user has a specific permission
     */
    public static function userHasPermission(string $userId, string $permission, string $resource, string $action): bool
    {
        return self::where('user_id', $userId)
            ->where('permission', $permission)
            ->where('resource', $resource)
            ->where('action', $action)
            ->exists();
    }

    /**
     * Grant permission to user
     */
    public static function grant(string $userId, string $permission, string $resource, string $action, ?string $grantedBy = null): void
    {
        self::firstOrCreate([
            'user_id' => $userId,
            'permission' => $permission,
            'resource' => $resource,
            'action' => $action,
        ], [
            'granted_by' => $grantedBy ?? auth()->id(),
            'created_at' => now(),
        ]);
    }

    /**
     * Revoke permission from user
     */
    public static function revoke(string $userId, string $permission, string $resource, string $action): bool
    {
        return self::where('user_id', $userId)
            ->where('permission', $permission)
            ->where('resource', $resource)
            ->where('action', $action)
            ->delete() > 0;
    }

    /**
     * Grant multiple permissions at once
     */
    public static function grantMultiple(string $userId, array $permissions, ?string $grantedBy = null): void
    {
        foreach ($permissions as $permission) {
            self::grant(
                $userId,
                $permission['permission'] ?? '',
                $permission['resource'] ?? '',
                $permission['action'] ?? '',
                $grantedBy
            );
        }
    }

    /**
     * Revoke all permissions for a user
     */
    public static function revokeAll(string $userId): int
    {
        return self::where('user_id', $userId)->delete();
    }

    /**
     * Get all permissions for a user
     */
    public static function getUserPermissions(string $userId): array
    {
        return self::where('user_id', $userId)
            ->get()
            ->map(fn ($p) => "{$p->permission}.{$p->resource}.{$p->action}")
            ->toArray();
    }

    /**
     * Copy permissions from one user to another
     */
    public static function copyPermissions(string $fromUserId, string $toUserId, ?string $grantedBy = null): int
    {
        $permissions = self::where('user_id', $fromUserId)->get();
        $count = 0;

        foreach ($permissions as $permission) {
            self::grant(
                $toUserId,
                $permission->permission,
                $permission->resource,
                $permission->action,
                $grantedBy
            );
            $count++;
        }

        return $count;
    }

    /**
     * Get permission string
     */
    public function getPermissionString(): string
    {
        return "{$this->permission}.{$this->resource}.{$this->action}";
    }
}
