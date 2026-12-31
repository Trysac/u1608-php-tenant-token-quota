<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota;

/**
 * Period keys and reset times, always in UTC.
 *
 * @internal
 */
final class Periods
{
    /** Name of the minute period. */
    public const MINUTE = 'minute';

    /** Name of the month period. */
    public const MONTH = 'month';

    private function __construct() {}

    /**
     * Returns the key of the minute containing the time.
     */
    public static function minuteKey(\DateTimeImmutable $now): string
    {
        return $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i');
    }

    /**
     * Returns the key of the month containing the time.
     */
    public static function monthKey(\DateTimeImmutable $now): string
    {
        return $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m');
    }

    /**
     * Returns the start of the next minute.
     */
    public static function minuteReset(\DateTimeImmutable $now): \DateTimeImmutable
    {
        $utc = $now->setTimezone(new \DateTimeZone('UTC'));

        return $utc->setTime((int) $utc->format('G'), (int) $utc->format('i'), 0)->modify('+1 minute');
    }

    /**
     * Returns the start of the next month.
     */
    public static function monthReset(\DateTimeImmutable $now): \DateTimeImmutable
    {
        $utc = $now->setTimezone(new \DateTimeZone('UTC'));

        return $utc->modify('first day of next month')->setTime(0, 0, 0);
    }
}
