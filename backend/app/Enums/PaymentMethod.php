<?php

declare(strict_types=1);

namespace App\Enums;

final class PaymentMethod
{
    public const CASH = 'cash';

    public const UPI = 'upi';

    public const CARD = 'card';

    public const CHEQUE = 'cheque';

    public const BANK_TRANSFER = 'bank_transfer';

    /**
     * Get all payment method values
     */
    public static function all(): array
    {
        return [
            self::CASH,
            self::UPI,
            self::CARD,
            self::CHEQUE,
            self::BANK_TRANSFER,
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
