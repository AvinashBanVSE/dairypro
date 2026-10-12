<?php

declare(strict_types=1);

namespace App\Enums;

final class DeliverySlot
{
    public const MORNING = 'morning';

    public const EVENING = 'evening';

    public const BOTH = 'both';

    /**
     * Get all delivery slot values
     */
    public static function all(): array
    {
        return [
            self::MORNING,
            self::EVENING,
            self::BOTH,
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
