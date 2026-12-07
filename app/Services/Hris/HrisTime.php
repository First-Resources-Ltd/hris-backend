<?php

namespace App\Services\Hris;

use Carbon\CarbonImmutable;

/** Times are stored in UTC with milliseconds, so two values can be compared as text. */
class HrisTime
{
    /** The date for users, for example to see whether a salary decision is due. */
    public static function today(): string
    {
        return now(config('app.display_timezone', 'Asia/Jakarta'))->format('Y-m-d');
    }

    public static function now(): string
    {
        return self::text(CarbonImmutable::now('UTC'));
    }

    public static function addMinutes(int $minutes): string
    {
        return self::text(CarbonImmutable::now('UTC')->addMinutes($minutes));
    }

    private static function text(CarbonImmutable $t): string
    {
        return $t->format('Y-m-d H:i:s.v');
    }
}
