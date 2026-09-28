<?php

namespace App\Helpers;

use Carbon\Carbon;

/**
 * DateHelper - Timezone-safe date utility class
 * 
 * Provides helper functions for date operations that explicitly use
 * Indian Standard Time (IST - Asia/Kolkata) timezone. This ensures
 * consistent date handling across the entire application regardless
 * of the server's system timezone.
 * 
 * Usage:
 *   use App\Helpers\DateHelper;
 *   $today = DateHelper::today();
 *   $tomorrow = DateHelper::tomorrow();
 *   $now = DateHelper::now();
 */
class DateHelper
{
    /**
     * The timezone to use for all date operations (IST)
     */
    public const TIMEZONE = 'Asia/Kolkata';

    /**
     * Get current date/time in IST
     * 
     * @return Carbon
     */
    public static function now(): Carbon
    {
        return Carbon::now(self::TIMEZONE);
    }

    /**
     * Get today's date in IST (time set to 00:00:00)
     * 
     * @return Carbon
     */
    public static function today(): Carbon
    {
        return Carbon::today(self::TIMEZONE);
    }

    /**
     * Get tomorrow's date in IST (time set to 00:00:00)
     * 
     * @return Carbon
     */
    public static function tomorrow(): Carbon
    {
        return Carbon::tomorrow(self::TIMEZONE);
    }

    /**
     * Get yesterday's date in IST (time set to 00:00:00)
     * 
     * @return Carbon
     */
    public static function yesterday(): Carbon
    {
        return Carbon::yesterday(self::TIMEZONE);
    }

    /**
     * Parse a date string in IST timezone
     * 
     * @param string|null $date Date string to parse
     * @return Carbon
     */
    public static function parse(?string $date): Carbon
    {
        if ($date === null) {
            return self::now();
        }
        return Carbon::parse($date, self::TIMEZONE);
    }

    /**
     * Create a date from components in IST timezone
     * 
     * @param int $year
     * @param int $month
     * @param int $day
     * @param int $hour
     * @param int $minute
     * @param int $second
     * @return Carbon
     */
    public static function create(
        int $year,
        int $month,
        int $day,
        int $hour = 0,
        int $minute = 0,
        int $second = 0
    ): Carbon {
        return Carbon::create(
            $year,
            $month,
            $day,
            $hour,
            $minute,
            $second,
            self::TIMEZONE
        );
    }

    /**
     * Create a date from a format string in IST timezone
     * 
     * @param string $format
     * @param string $time
     * @return Carbon
     */
    public static function createFromFormat(string $format, string $time): Carbon
    {
        return Carbon::createFromFormat($format, $time, self::TIMEZONE);
    }

    /**
     * Get the start of today in IST
     * 
     * @return Carbon
     */
    public static function startOfToday(): Carbon
    {
        return self::today()->startOfDay();
    }

    /**
     * Get the end of today in IST
     * 
     * @return Carbon
     */
    public static function endOfToday(): Carbon
    {
        return self::today()->endOfDay();
    }

    /**
     * Get the start of this month in IST
     * 
     * @return Carbon
     */
    public static function startOfMonth(): Carbon
    {
        return self::now()->startOfMonth();
    }

    /**
     * Get the end of this month in IST
     * 
     * @return Carbon
     */
    public static function endOfMonth(): Carbon
    {
        return self::now()->endOfMonth();
    }

    /**
     * Get the start of last month in IST
     * 
     * @return Carbon
     */
    public static function startOfLastMonth(): Carbon
    {
        return self::now()->subMonth()->startOfMonth();
    }

    /**
     * Get the end of last month in IST
     * 
     * @return Carbon
     */
    public static function endOfLastMonth(): Carbon
    {
        return self::now()->subMonth()->endOfMonth();
    }

    /**
     * Convert a Carbon instance to IST timezone
     * 
     * @param Carbon $date
     * @return Carbon
     */
    public static function toIST(Carbon $date): Carbon
    {
        return $date->copy()->setTimezone(self::TIMEZONE);
    }

    /**
     * Check if a date is today in IST
     * 
     * @param Carbon|string $date
     * @return bool
     */
    public static function isToday($date): bool
    {
        $checkDate = $date instanceof Carbon ? $date : self::parse($date);
        return $checkDate->toDateString() === self::today()->toDateString();
    }

    /**
     * Check if a date is tomorrow in IST
     * 
     * @param Carbon|string $date
     * @return bool
     */
    public static function isTomorrow($date): bool
    {
        $checkDate = $date instanceof Carbon ? $date : self::parse($date);
        return $checkDate->toDateString() === self::tomorrow()->toDateString();
    }

    /**
     * Get days difference from today in IST
     * 
     * @param Carbon|string $date
     * @return int
     */
    public static function daysFromToday($date): int
    {
        $checkDate = $date instanceof Carbon ? $date : self::parse($date);
        return self::today()->diffInDays($checkDate, false);
    }
}
