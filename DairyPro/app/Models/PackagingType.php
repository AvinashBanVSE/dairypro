<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PackagingType extends Model
{
    use HasUuids;

    protected $fillable = [
        'name',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get all active packaging types
     */
    public static function active()
    {
        return self::where('is_active', true)->orderBy('name');
    }

    /**
     * Check if packaging type is active
     */
    public function isActive(): bool
    {
        return $this->is_active;
    }

    /**
     * Activate packaging type
     */
    public function activate(): void
    {
        $this->update(['is_active' => true]);
    }

    /**
     * Deactivate packaging type
     */
    public function deactivate(): void
    {
        $this->update(['is_active' => false]);
    }

    /**
     * Get packaging types for dropdown
     */
    public static function getForDropdown(): array
    {
        return self::active()
            ->pluck('name', 'id')
            ->toArray();
    }

    /**
     * Get packaging types with descriptions
     */
    public static function getWithDescriptions(): array
    {
        return self::active()
            ->get()
            ->map(fn ($type) => [
                'id' => $type->id,
                'name' => $type->name,
                'description' => $type->description,
            ])
            ->toArray();
    }
}
