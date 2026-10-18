<?php

declare(strict_types=1);

namespace App\Helpers;

class NumberToWordsHelper
{
    private static $ones = [
        '', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine',
        'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen',
        'Seventeen', 'Eighteen', 'Nineteen',
    ];

    private static $tens = [
        '', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety',
    ];

    private static $thousands = [
        '', 'Thousand', 'Lakh', 'Crore',
    ];

    public static function convert($number)
    {
        if ($number == 0) {
            return 'Zero';
        }

        $number = (int) $number;
        $result = '';

        // Handle negative numbers
        if ($number < 0) {
            $result = 'Negative ';
            $number = abs($number);
        }

        // Convert to Indian numbering system
        $groups = [];
        $group = 0;

        while ($number > 0) {
            $groups[] = $number % 1000;
            $number = intval($number / 1000);
            $group++;
        }

        $groupNames = ['', 'Thousand', 'Lakh', 'Crore'];

        for ($i = count($groups) - 1; $i >= 0; $i--) {
            if ($groups[$i] != 0) {
                $result .= self::convertHundreds($groups[$i]);
                if ($i > 0) {
                    $result .= ' '.$groupNames[$i].' ';
                }
            }
        }

        return trim($result);
    }

    private static function convertHundreds($number)
    {
        $result = '';

        if ($number >= 100) {
            $result .= self::$ones[intval($number / 100)].' Hundred ';
            $number %= 100;
        }

        if ($number >= 20) {
            $result .= self::$tens[intval($number / 10)].' ';
            $number %= 10;
        }

        if ($number > 0) {
            $result .= self::$ones[$number].' ';
        }

        return trim($result);
    }
}
