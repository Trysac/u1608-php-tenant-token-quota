<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\PhpTenantTokenQuota\InMemoryQuotaStore;
use Trysac\PhpTenantTokenQuota\InvalidQuotaException;
use Trysac\PhpTenantTokenQuota\Quota;
use Trysac\PhpTenantTokenQuota\QuotaStore;

/**
 * Tests of the in-memory store.
 *
 * @internal
 */
final class InMemoryQuotaStoreTest extends TestCase
{
    use QuotaStoreContract;

    public function testRejectsAnInvalidCap(): void
    {
        $this->expectException(InvalidQuotaException::class);
        new InMemoryQuotaStore(0);
    }

    public function testOldestReservationsAreEvictedAtTheCap(): void
    {
        $store = new InMemoryQuotaStore(2);
        $quota = new Quota(1000, 10000);
        $now = new \DateTimeImmutable('2030-01-01 00:00:00 UTC');
        for ($i = 0; $i < 3; ++$i) {
            self::assertTrue($store->reserve('acme', $quota, 1, $now, 60)->granted);
        }
        self::assertTrue($store->reserve('acme', $quota, 998, $now, 60)->granted);
    }

    public function testOldestUsageRowsAreEvictedAtTheCap(): void
    {
        $store = new InMemoryQuotaStore(2);
        $quota = new Quota(100, 1000);
        $now = new \DateTimeImmutable('2030-01-01 00:00:00 UTC');
        $store->settle($store->reserve('a', $quota, 1, $now, 60), 100, $now);
        $store->settle($store->reserve('b', $quota, 1, $now, 60), 1, $now);
        self::assertTrue($store->reserve('a', $quota, 100, $now, 60)->granted);
    }

    protected function newStore(): QuotaStore
    {
        return new InMemoryQuotaStore();
    }
}
