<?php

declare(strict_types=1);

namespace App\Enums;

final class DeliveryStatus
{
    public const PENDING = 'pending';

    public const ASSIGNED = 'assigned';

    public const DELIVERED = 'delivered';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    /**
     * Get all status values
     */
    public static function all(): array
    {
        return [
            self::PENDING,
            self::ASSIGNED,
            self::DELIVERED,
            self::FAILED,
            self::CANCELLED,
        ];
    }

    /**
     * Get validation rule string
     */
    public static function validationRule(): string
    {
        return 'in:'.implode(',', self::all());
    }

    /**
     * Check if status is completed
     */
    public static function isCompleted(string $status): bool
    {
        return in_array($status, [self::DELIVERED, self::FAILED, self::CANCELLED]);
    }
}
