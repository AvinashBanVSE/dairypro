<?php

declare(strict_types=1);

namespace App\Enums;

final class InvoiceStatus
{
    public const DRAFT = 'draft';

    public const PENDING = 'pending';

    public const PAID = 'paid';

    public const PARTIALLY_PAID = 'partially_paid';

    public const OVERDUE = 'overdue';

    public const CANCELLED = 'cancelled';

    /**
     * Get all status values
     */
    public static function all(): array
    {
        return [
            self::DRAFT,
            self::PENDING,
            self::PAID,
            self::PARTIALLY_PAID,
            self::OVERDUE,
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
