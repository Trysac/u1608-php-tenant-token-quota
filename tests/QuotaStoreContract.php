<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota\Tests;

use Trysac\PhpTenantTokenQuota\Crossing;
use Trysac\PhpTenantTokenQuota\InvalidQuotaException;
use Trysac\PhpTenantTokenQuota\Quota;
use Trysac\PhpTenantTokenQuota\QuotaStore;
use Trysac\PhpTenantTokenQuota\Reservation;

/**
 * Behaviour every QuotaStore must have; used by the test case of each store.
 */
trait QuotaStoreContract
{
    abstract protected function newStore(): QuotaStore;

    public function testGrantsWithinLimits(): void
    {
        $store = $this->newStore();
        $reservation = $store->reserve('acme', new Quota(100, 1000), 60, self::start(), 60);
        self::assertTrue($reservation->granted);
        self::assertSame(40, $reservation->remaining);
        self::assertSame(100, $reservation->limit);
        self::assertSame('acme', $reservation->tenant);
        self::assertNotSame('', $reservation->id);
        self::assertSame('2030-01-01 00:01:00', $reservation->resetAt->format('Y-m-d H:i:s'));
    }

    public function testDeniesWhenHeldTokensDoNotFit(): void
    {
        $store = $this->newStore();
        $quota = new Quota(100, 1000);
        self::assertTrue($store->reserve('acme', $quota, 60, self::start(), 60)->granted);
        $denied = $store->reserve('acme', $quota, 60, self::start(), 60);
        self::assertFalse($denied->granted);
        self::assertSame('', $denied->id);
        self::assertSame(40, $denied->remaining);
    }

    public function testReservationIsAllOrNothing(): void
    {
        $store = $this->newStore();
        $quota = new Quota(100, 1000);
        self::assertFalse($store->reserve('acme', $quota, 101, self::start(), 60)->granted);
        self::assertTrue($store->reserve('acme', $quota, 100, self::start(), 60)->granted);
    }

    public function testMonthLimitCanBeTheNearest(): void
    {
        $store = $this->newStore();
        $reservation = $store->reserve('acme', new Quota(1000, 100), 60, self::start(), 60);
        self::assertSame(100, $reservation->limit);
        self::assertSame(40, $reservation->remaining);
        self::assertSame('2030-02-01 00:00:00', $reservation->resetAt->format('Y-m-d H:i:s'));
    }

    public function testSettleReleasesHeldTokensAndCountsRealOnes(): void
    {
        $store = $this->newStore();
        $quota = new Quota(100, 1000);
        $reservation = $store->reserve('acme', $quota, 60, self::start(), 60);
        $store->settle($reservation, 10, self::start());
        self::assertTrue($store->reserve('acme', $quota, 90, self::start(), 60)->granted);
        self::assertFalse($store->reserve('acme', $quota, 1, self::start(), 60)->granted);
    }

    public function testRealUsageCanExceedTheEstimate(): void
    {
        $store = $this->newStore();
        $quota = new Quota(100, 1000);
        $reservation = $store->reserve('acme', $quota, 10, self::start(), 60);
        $store->settle($reservation, 100, self::start());
        $denied = $store->reserve('acme', $quota, 1, self::start(), 60);
        self::assertFalse($denied->granted);
        self::assertSame(0, $denied->remaining);
    }

    public function testAbandonedReservationExpires(): void
    {
        $store = $this->newStore();
        $quota = new Quota(100, 1000);
        self::assertTrue($store->reserve('acme', $quota, 80, self::start(), 10)->granted);
        self::assertFalse($store->reserve('acme', $quota, 30, self::start()->modify('+5 seconds'), 10)->granted);
        self::assertTrue($store->reserve('acme', $quota, 30, self::start()->modify('+11 seconds'), 10)->granted);
    }

    public function testMinuteChangeStartsFromZero(): void
    {
        $store = $this->newStore();
        $quota = new Quota(100, 1000);
        $reservation = $store->reserve('acme', $quota, 100, self::start(), 60);
        $store->settle($reservation, 100, self::start());
        $denied = $store->reserve('acme', $quota, 1, self::start()->modify('+59 seconds'), 60);
        self::assertFalse($denied->granted);
        self::assertTrue($store->reserve('acme', $quota, 100, self::start()->modify('+60 seconds'), 60)->granted);
    }

    public function testMonthRollsOverAtYearEnd(): void
    {
        $store = $this->newStore();
        $quota = new Quota(1000, 100);
        $december = new \DateTimeImmutable('2029-12-31 23:59:30 UTC');
        $reservation = $store->reserve('acme', $quota, 60, $december, 60);
        $store->settle($reservation, 60, $december);
        $denied = $store->reserve('acme', $quota, 50, $december, 60);
        self::assertFalse($denied->granted);
        self::assertSame(100, $denied->limit);
        self::assertSame('2030-01-01 00:00:00', $denied->resetAt->format('Y-m-d H:i:s'));
        self::assertTrue($store->reserve('acme', $quota, 50, new \DateTimeImmutable('2030-01-01 00:00:10 UTC'), 60)->granted);
    }

    public function testPeriodsUseUtcKeys(): void
    {
        $store = $this->newStore();
        $quota = new Quota(100, 1000);
        $local = new \DateTimeImmutable('2030-01-01 01:00:00 +02:00');
        $reservation = $store->reserve('acme', $quota, 100, $local, 60);
        $store->settle($reservation, 100, $local);
        $sameMinute = new \DateTimeImmutable('2029-12-31 23:00:30 UTC');
        self::assertFalse($store->reserve('acme', $quota, 1, $sameMinute, 60)->granted);
    }

    public function testThresholdCrossingsAreReturnedOnce(): void
    {
        $store = $this->newStore();
        $quota = new Quota(100, 1000);
        $first = $store->reserve('acme', $quota, 80, self::start(), 60);
        self::assertSame(['minute:80'], self::labels($store->settle($first, 80, self::start())));
        $second = $store->reserve('acme', $quota, 10, self::start(), 60);
        self::assertSame([], self::labels($store->settle($second, 10, self::start())));
        $third = $store->reserve('acme', $quota, 10, self::start(), 60);
        self::assertSame(['minute:100'], self::labels($store->settle($third, 10, self::start())));
    }

    public function testOneSettleCanCrossSeveralThresholds(): void
    {
        $store = $this->newStore();
        $quota = new Quota(100, 100);
        $reservation = $store->reserve('beta', $quota, 100, self::start(), 60);
        self::assertSame(
            ['minute:80', 'minute:100', 'month:80', 'month:100'],
            self::labels($store->settle($reservation, 100, self::start())),
        );
    }

    public function testTenantsAreIndependent(): void
    {
        $store = $this->newStore();
        $quota = new Quota(100, 1000);
        $reservation = $store->reserve('acme', $quota, 100, self::start(), 60);
        $store->settle($reservation, 100, self::start());
        self::assertTrue($store->reserve('globex', $quota, 100, self::start(), 60)->granted);
    }

    public function testSettlingAnUnknownReservationStillCountsUsage(): void
    {
        $store = $this->newStore();
        $quota = new Quota(100, 1000);
        $unknown = new Reservation(true, 'missing', 'acme', 100, 50, self::start(), $quota);
        $store->settle($unknown, 100, self::start());
        self::assertFalse($store->reserve('acme', $quota, 1, self::start(), 60)->granted);
    }

    public function testRejectsInvalidArguments(): void
    {
        $store = $this->newStore();
        $quota = new Quota(100, 1000);
        $calls = [
            static fn() => $store->reserve('acme', $quota, -1, self::start(), 60),
            static fn() => $store->reserve('acme', $quota, 1, self::start(), 0),
            static fn() => $store->reserve('', $quota, 1, self::start(), 60),
            static fn() => $store->reserve(str_repeat('x', 256), $quota, 1, self::start(), 60),
            static fn() => $store->settle(new Reservation(true, 'x', 'acme', 1, 1, self::start(), $quota), -1, self::start()),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                self::fail('an InvalidQuotaException was expected');
            } catch (InvalidQuotaException $error) {
                self::assertSame('invalid_quota', $error->errorCode());
            }
        }
    }

    private static function start(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2030-01-01 00:00:00 UTC');
    }

    /**
     * @param list<Crossing> $crossings
     *
     * @return list<string>
     */
    private static function labels(array $crossings): array
    {
        return array_map(static fn(Crossing $crossing): string => $crossing->period . ':' . $crossing->percent, $crossings);
    }
}
