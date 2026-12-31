<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota\Tests;

use Trysac\PhpTenantTokenQuota\Quota;
use Trysac\PhpTenantTokenQuota\QuotaStore;
use Trysac\PhpTenantTokenQuota\Reservation;
use Trysac\PhpTenantTokenQuota\StoreException;

/**
 * A store that fails: always on reserve, or only on settle when an inner store is given.
 *
 * @internal
 */
final class FailingStore implements QuotaStore
{
    public function __construct(private readonly ?QuotaStore $inner = null) {}

    public function reserve(string $tenant, Quota $quota, int $tokens, \DateTimeImmutable $now, int $ttlSeconds): Reservation
    {
        if (null === $this->inner) {
            throw new StoreException('store is down');
        }

        return $this->inner->reserve($tenant, $quota, $tokens, $now, $ttlSeconds);
    }

    public function settle(Reservation $reservation, int $realTokens, \DateTimeImmutable $now): array
    {
        throw new StoreException('store is down');
    }
}
