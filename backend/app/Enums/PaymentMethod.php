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

    /**
     * Get the summary-report column key for a payment method.
     *
     * Storage codes ('card', 'cheque') intentionally differ from the merchant/UI
     * summary keys ('credit_card_amount', 'check_amount'); this is the single
     * place that mapping lives.
     */
    public static function summaryKey(string $code): string
    {
        return match ($code) {
            self::CASH => 'cash_amount',
            self::UPI => 'upi_amount',
            self::CARD => 'credit_card_amount',
            self::CHEQUE => 'check_amount',
            self::BANK_TRANSFER => 'bank_transfer_amount',
            default => $code.'_amount',
        };
    }
}
