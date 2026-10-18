<?php

declare(strict_types=1);

namespace App\Enums;

final class PurchaseOrderStatus
{
    public const DRAFT = 'draft';

    public const SENT = 'sent';

    public const CONFIRMED = 'confirmed';

    public const PARTIAL = 'partial';

    public const RECEIVED = 'received';

    public const CANCELLED = 'cancelled';

    /**
     * Get all status values
     */
    public static function all(): array
    {
        return [
            self::DRAFT,
            self::SENT,
            self::CONFIRMED,
            self::PARTIAL,
            self::RECEIVED,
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
