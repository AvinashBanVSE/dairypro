<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_id',
        'action',
        'entity_type',
        'entity_id',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'created_at' => 'datetime',
    ];

    public $timestamps = false;

    /**
     * Get the user who performed the action
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Log a create action
     */
    public static function logCreate(string $entityType, string $entityId, array $values, ?string $userId = null): void
    {
        self::create([
            'user_id' => $userId ?? auth()->id(),
            'action' => 'create',
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'new_values' => $values,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'created_at' => now(),
        ]);
    }

    /**
     * Log an update action
     */
    public static function logUpdate(string $entityType, string $entityId, array $oldValues, array $newValues, ?string $userId = null): void
    {
        self::create([
            'user_id' => $userId ?? auth()->id(),
            'action' => 'update',
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'created_at' => now(),
        ]);
    }

    /**
     * Log a delete action
     */
    public static function logDelete(string $entityType, string $entityId, array $oldValues, ?string $userId = null): void
    {
        self::create([
            'user_id' => $userId ?? auth()->id(),
            'action' => 'delete',
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_values' => $oldValues,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'created_at' => now(),
        ]);
    }

    /**
     * Log a custom action
     */
    public static function logCustom(string $action, string $entityType, ?string $entityId = null, array $data = [], ?string $userId = null): void
    {
        self::create([
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'new_values' => $data,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'created_at' => now(),
        ]);
    }

    /**
     * Get changes between old and new values
     */
    public function getChanges(): array
    {
        if (! $this->old_values || ! $this->new_values) {
            return [];
        }

        $changes = [];
        foreach ($this->new_values as $key => $newValue) {
            $oldValue = $this->old_values[$key] ?? null;
            if ($oldValue != $newValue) {
                $changes[$key] = [
                    'old' => $oldValue,
                    'new' => $newValue,
                ];
            }
        }

        return $changes;
    }

    /**
     * Get a human-readable description of the action
     */
    public function getDescription(): string
    {
        $user = $this->user ? $this->user->name : 'System';
        $entityType = str_replace('_', ' ', $this->entity_type);

        switch ($this->action) {
            case 'create':
                return "$user created a new $entityType";
            case 'update':
                return "$user updated $entityType";
            case 'delete':
                return "$user deleted $entityType";
            default:
                return "$user performed {$this->action} on $entityType";
        }
    }
}
