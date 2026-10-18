<?php

declare(strict_types=1);

namespace App\Traits;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Auditable Trait
 *
 * Automatically logs all CRUD operations (Create, Update, Delete) for models that use this trait.
 *
 * Usage:
 * - Add `use Auditable;` to any model that needs audit logging
 * - Optionally override `getAuditableAttributes()` to customize which attributes are logged
 * - Optionally override `getAuditEntityType()` to customize the entity type name in logs
 */
trait Auditable
{
    /**
     * Boot the auditable trait for a model.
     */
    protected static function bootAuditable(): void
    {
        // Log creation
        static::created(function (Model $model) {
            if ($model instanceof self) {
                $model->auditCreate();
            }
        });

        // Log updates
        static::updated(function (Model $model) {
            if ($model instanceof self) {
                $model->auditUpdate();
            }
        });

        // Log deletion
        static::deleted(function (Model $model) {
            if ($model instanceof self) {
                $model->auditDelete();
            }
        });
    }

    /**
     * Log the creation of this model
     */
    protected function auditCreate(): void
    {
        if ($this->shouldAudit('create')) {
            AuditLog::logCreate(
                $this->getAuditEntityType(),
                $this->getKey(),
                $this->getAuditableAttributes(),
                auth()->id()
            );
        }
    }

    /**
     * Log the update of this model
     */
    protected function auditUpdate(): void
    {
        if ($this->shouldAudit('update') && $this->wasChanged()) {
            $oldValues = [];
            $newValues = [];

            foreach ($this->getChanges() as $key => $newValue) {
                if ($this->isAuditableAttribute($key)) {
                    $oldValues[$key] = $this->getOriginal($key);
                    $newValues[$key] = $newValue;
                }
            }

            if (! empty($oldValues) || ! empty($newValues)) {
                AuditLog::logUpdate(
                    $this->getAuditEntityType(),
                    $this->getKey(),
                    $oldValues,
                    $newValues,
                    auth()->id()
                );
            }
        }
    }

    /**
     * Log the deletion of this model
     */
    protected function auditDelete(): void
    {
        if ($this->shouldAudit('delete')) {
            AuditLog::logDelete(
                $this->getAuditEntityType(),
                $this->getKey(),
                $this->getAuditableAttributes(),
                auth()->id()
            );
        }
    }

    /**
     * Get the entity type for audit logs
     */
    protected function getAuditEntityType(): string
    {
        // Use the table name by default, can be overridden in model
        return $this->getTable();
    }

    /**
     * Get the attributes that should be logged
     */
    protected function getAuditableAttributes(): array
    {
        $attributes = $this->getAttributes();

        // Remove attributes that shouldn't be audited
        $excludedAttributes = array_merge(
            ['created_at', 'updated_at', 'deleted_at'],
            $this->getAuditExcludedAttributes()
        );

        return array_diff_key($attributes, array_flip($excludedAttributes));
    }

    /**
     * Check if an attribute should be audited
     */
    protected function isAuditableAttribute(string $attribute): bool
    {
        $excludedAttributes = array_merge(
            ['created_at', 'updated_at', 'deleted_at'],
            $this->getAuditExcludedAttributes()
        );

        return ! in_array($attribute, $excludedAttributes);
    }

    /**
     * Get attributes that should be excluded from audit logs
     * Override this method in your model to customize
     */
    protected function getAuditExcludedAttributes(): array
    {
        return property_exists($this, 'auditExclude') ? $this->auditExclude : [];
    }

    /**
     * Determine if the model should be audited for the given action
     * Override this method in your model to add custom logic
     */
    protected function shouldAudit(string $action): bool
    {
        return true;
    }
}
