<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota;

/**
 * Atomic counting of the tokens of a tenant.
 */
interface QuotaStore
{
    /**
     * Reserves tokens, all or nothing, in both periods.
     *
     * @param string $tenant the tenant, 1 to 255 characters
     * @param Quota $quota the limits
     * @param int $tokens the estimated tokens, 0 or more
     * @param \DateTimeImmutable $now the current time
     * @param int $ttlSeconds seconds after which an unsettled reservation expires, at least 1
     *
     * @throws QuotaException when an argument is invalid or the store fails
     */
    public function reserve(string $tenant, Quota $quota, int $tokens, \DateTimeImmutable $now, int $ttlSeconds): Reservation;

    /**
     * Releases a reservation, counts the real tokens and reports new threshold crossings.
     *
     * @param Reservation $reservation the reservation to settle
     * @param int $realTokens the tokens really used, 0 or more
     * @param \DateTimeImmutable $now the current time
     *
     * @return list<Crossing> the alert percentages reached for the first time, per period
     *
     * @throws QuotaException when an argument is invalid or the store fails
     */
    public function settle(Reservation $reservation, int $realTokens, \DateTimeImmutable $now): array;
}
