<?php

declare(strict_types=1);

namespace App\Enums;

final class CustomerType
{
    public const RETAIL = 'retail';

    public const WHOLESALE = 'wholesale';

    /**
     * Get all customer type values
     */
    public static function all(): array
    {
        return [
            self::RETAIL,
            self::WHOLESALE,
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
