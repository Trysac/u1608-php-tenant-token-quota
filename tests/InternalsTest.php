<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\PhpTenantTokenQuota\Admission;
use Trysac\PhpTenantTokenQuota\Alerts;
use Trysac\PhpTenantTokenQuota\Ids;
use Trysac\PhpTenantTokenQuota\Periods;
use Trysac\PhpTenantTokenQuota\Quota;

/**
 * Tests of the internal helpers.
 *
 * @internal
 */
final class InternalsTest extends TestCase
{
    public function testPeriodKeysAndResetsAreUtc(): void
    {
        $now = new \DateTimeImmutable('2030-01-01 01:30:20 +02:00');
        self::assertSame('2029-12-31 23:30', Periods::minuteKey($now));
        self::assertSame('2029-12', Periods::monthKey($now));
        self::assertSame('2029-12-31 23:31:00', Periods::minuteReset($now)->format('Y-m-d H:i:s'));
        self::assertSame('2030-01-01 00:00:00', Periods::monthReset($now)->format('Y-m-d H:i:s'));
    }

    public function testMonthResetFromTheEndOfJanuary(): void
    {
        $now = new \DateTimeImmutable('2030-01-31 12:00:00 UTC');
        self::assertSame('2030-02-01 00:00:00', Periods::monthReset($now)->format('Y-m-d H:i:s'));
    }

    public function testAlertsAreAscendingUniqueAndAboveWhatWasAlerted(): void
    {
        self::assertSame([80], Alerts::crossed([80, 100], 100, 80, 0));
        self::assertSame([80, 100], Alerts::crossed([100, 80], 100, 100, 0));
        self::assertSame([100], Alerts::crossed([80, 100], 100, 100, 80));
        self::assertSame([80], Alerts::crossed([80, 80], 100, 90, 0));
        self::assertSame([], Alerts::crossed([80, 100], 100, 79, 0));
    }

    public function testAdmissionPicksTheNearestPeriod(): void
    {
        $tie = Admission::evaluate(new Quota(100, 100), 0, 0, 10);
        self::assertTrue($tie->granted);
        self::assertSame('minute', $tie->period);
        self::assertSame(90, $tie->remaining);

        $month = Admission::evaluate(new Quota(1000, 100), 0, 0, 10);
        self::assertSame('month', $month->period);

        $both = Admission::evaluate(new Quota(100, 100), 0, 50, 70);
        self::assertFalse($both->granted);
        self::assertSame('month', $both->period);
        self::assertSame(50, $both->remaining);

        $onlyMonth = Admission::evaluate(new Quota(1000, 100), 0, 50, 70);
        self::assertSame('month', $onlyMonth->period);
    }

    public function testIdsAreRandomHex(): void
    {
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', Ids::next());
        self::assertNotSame(Ids::next(), Ids::next());
    }
}
