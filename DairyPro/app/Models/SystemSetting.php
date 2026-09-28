<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class SystemSetting extends Model
{
    use HasUuids;

    protected $fillable = [
        'business_id',
        'setting_key',
        'setting_value',
        'encrypted',
        'setting_type',
        'description',
        'is_active',
        'metadata',
        'updated_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'metadata' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public $timestamps = true;

    /**
     * The primary key for the model.
     */
    protected $primaryKey = 'id';

    /**
     * Get the user who last updated this setting
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the business this setting belongs to (for business-specific settings)
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get typed value based on setting_type (with encryption support)
     */
    public function getTypedValue()
    {
        // Handle encrypted values
        if ($this->setting_type === 'encrypted') {
            if ($this->encrypted) {
                try {
                    return Crypt::decryptString($this->encrypted);
                } catch (\Exception $e) {
                    return null;
                }
            }
            return null;
        }

        // Handle other types
        $rawValue = $this->setting_value;
        
        if ($rawValue === null) {
            return null;
        }

        switch ($this->setting_type) {
            case 'number':
                return is_numeric($rawValue) ? (float)$rawValue : 0;
            case 'boolean':
                return in_array(strtolower($rawValue), ['true', '1', 'yes']);
            case 'json':
                return json_decode($rawValue, true);
            default: // string
                return $rawValue;
        }
    }

    /**
     * Set typed value based on setting_type (with encryption support)
     */
    public function setTypedValue($value): void
    {
        if ($value === null) {
            $this->setting_value = null;
            $this->encrypted = null;
            return;
        }

        // Convert value to string based on type
        $stringValue = match($this->setting_type) {
            'number' => (string)$value,
            'boolean' => $value ? 'true' : 'false',
            'json' => json_encode($value),
            'encrypted' => (string)$value,
            default => (string)$value,
        };

        // Handle encryption
        if ($this->setting_type === 'encrypted') {
            $this->setting_value = null;
            $this->encrypted = Crypt::encryptString($stringValue);
        } else {
            $this->setting_value = $stringValue;
            $this->encrypted = null;
        }
    }

    /**
     * Get a setting by key (with caching)
     * Supports both global and business-specific settings
     * 
     * @param string $key Setting key
     * @param mixed $default Default value if setting not found
     * @param string|null $businessId Optional business_id for business-specific settings
     */
    public static function getValue(string $key, $default = null, ?string $businessId = null)
    {
        $cacheKey = $businessId ? "system_setting_{$businessId}_{$key}" : "system_setting_{$key}";
        
        return Cache::remember($cacheKey, 3600, function () use ($key, $default, $businessId) {
            $query = self::where('setting_key', $key)->where('is_active', true);
            
            if ($businessId) {
                $query->where('business_id', $businessId);
            } else {
                $query->whereNull('business_id');
            }
            
            $setting = $query->first();
            return $setting ? $setting->getTypedValue() : $default;
        });
    }

    /**
     * Set a setting value
     * Supports both global and business-specific settings
     * 
     * @param string $key Setting key
     * @param mixed $value Setting value
     * @param string|null $userId User who is updating the setting
     * @param string|null $businessId Optional business_id for business-specific settings
     * @param string|null $type Force specific type (string, number, boolean, json, encrypted)
     */
    public static function setValue(string $key, $value, ?string $userId = null, ?string $businessId = null, ?string $type = null): void
    {
        $attributes = ['setting_key' => $key];
        
        if ($businessId) {
            $attributes['business_id'] = $businessId;
        } else {
            $attributes['business_id'] = null;
        }
        
        $setting = self::firstOrNew($attributes);
        
        if (!$setting->exists) {
            // Set type based on explicit type or value type
            if ($type) {
                $setting->setting_type = $type;
            } elseif (is_bool($value)) {
                $setting->setting_type = 'boolean';
            } elseif (is_numeric($value)) {
                $setting->setting_type = 'number';
            } elseif (is_array($value) || is_object($value)) {
                $setting->setting_type = 'json';
            } else {
                $setting->setting_type = 'string';
            }
        }
        
        $setting->setTypedValue($value);
        $setting->updated_by = $userId;
        $setting->save();
        
        // Clear cache
        $cacheKey = $businessId ? "system_setting_{$businessId}_{$key}" : "system_setting_{$key}";
        Cache::forget($cacheKey);
    }

    /**
     * Clear settings cache
     */
    public static function clearCache(): void
    {
        $settings = self::select('setting_key', 'business_id')->get();
        foreach ($settings as $setting) {
            $cacheKey = $setting->business_id 
                ? "system_setting_{$setting->business_id}_{$setting->setting_key}" 
                : "system_setting_{$setting->setting_key}";
            Cache::forget($cacheKey);
        }
    }

    /**
     * Get all settings for a business (or global settings)
     * Returns settings with metadata for UI display
     * 
     * @param string|null $businessId Optional business_id
     * @param string|null $category Optional category filter (e.g., 'integrations')
     */
    public static function getAllSettings(?string $businessId = null, ?string $category = null): array
    {
        $query = self::where('is_active', true);
        
        if ($businessId) {
            $query->where('business_id', $businessId);
        } else {
            $query->whereNull('business_id');
        }
        
        $settings = [];
        foreach ($query->get() as $setting) {
            // Filter by category if specified
            if ($category && isset($setting->metadata['category']) && $setting->metadata['category'] !== $category) {
                continue;
            }
            
            $settings[$setting->setting_key] = [
                'value' => $setting->getTypedValue(),
                'type' => $setting->setting_type,
                'description' => $setting->description,
                'metadata' => $setting->metadata,
            ];
        }
        
        return $settings;
    }
}