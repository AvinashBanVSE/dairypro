<?php

declare(strict_types=1);

namespace App\Enums;

final class GoodsReceiptStatus
{
    public const PENDING = 'pending';

    public const PROCESSED = 'processed';

    public const CANCELLED = 'cancelled';

    /**
     * Get all status values
     */
    public static function all(): array
    {
        return [
            self::PENDING,
            self::PROCESSED,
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
}
