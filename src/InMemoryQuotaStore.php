<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota;

/**
 * A quota store that keeps its data in arrays, for one process.
 *
 * Reservations and per-minute usage are capped at maxEntries, oldest first. Monthly usage is never
 * evicted, because dropping it would reset a tenant's quota: it takes one row per tenant.
 */
final class InMemoryQuotaStore implements QuotaStore
{
    /** @var array<string, array{tenant: string, period: string, used: int, alerted: int}> */
    private array $usage = [];

    /** @var array<string, array{tenant: string, minute: string, month: string, tokens: int, expires: int}> */
    private array $held = [];

    /**
     * Creates the store.
     *
     * @param int $maxEntries maximum entries of each internal map, at least 1
     *
     * @throws InvalidQuotaException when maxEntries is below 1
     */
    public function __construct(private readonly int $maxEntries = 10000)
    {
        if ($maxEntries < 1) {
            throw new InvalidQuotaException('maxEntries must be at least 1');
        }
    }

    /**
     * Reserves tokens, all or nothing, in both periods.
     */
    public function reserve(string $tenant, Quota $quota, int $tokens, \DateTimeImmutable $now, int $ttlSeconds): Reservation
    {
        Guard::reservation($tenant, $tokens, $ttlSeconds);
        $timestamp = $now->getTimestamp();
        $minute = Periods::minuteKey($now);
        $month = Periods::monthKey($now);

        foreach ($this->usage as $key => $row) {
            $stale = (16 === strlen($row['period']) && $row['period'] < $minute)
                || (7 === strlen($row['period']) && $row['period'] < $month);
            if ($row['tenant'] === $tenant && $stale) {
                unset($this->usage[$key]);
            }
        }
        $minuteHeld = $this->usage[$tenant . '|' . $minute]['used'] ?? 0;
        $monthHeld = $this->usage[$tenant . '|' . $month]['used'] ?? 0;
        foreach ($this->held as $id => $entry) {
            if ($entry['tenant'] !== $tenant) {
                continue;
            }
            if ($entry['expires'] <= $timestamp) {
                unset($this->held[$id]);

                continue;
            }
            if ($entry['minute'] === $minute) {
                $minuteHeld += $entry['tokens'];
            }
            if ($entry['month'] === $month) {
                $monthHeld += $entry['tokens'];
            }
        }

        $admission = Admission::evaluate($quota, $minuteHeld, $monthHeld, $tokens);
        $reservationId = '';
        if ($admission->granted) {
            $reservationId = Ids::next();
            $this->held[$reservationId] = [
                'tenant' => $tenant,
                'minute' => $minute,
                'month' => $month,
                'tokens' => $tokens,
                'expires' => $timestamp + $ttlSeconds,
            ];
            while (count($this->held) > $this->maxEntries) {
                $first = array_key_first($this->held);
                if (null === $first) {
                    break;
                }
                unset($this->held[$first]);
            }
        }

        return Reservation::fromAdmission($tenant, $quota, $admission, $reservationId, $now);
    }

    /**
     * Releases a reservation, counts the real tokens and reports new crossings.
     *
     * @return list<Crossing>
     */
    public function settle(Reservation $reservation, int $realTokens, \DateTimeImmutable $now): array
    {
        Guard::usage($realTokens);
        $tenant = $reservation->tenant;
        $quota = $reservation->quota;
        $entry = $this->held[$reservation->id] ?? null;
        unset($this->held[$reservation->id]);
        $minute = null === $entry ? Periods::minuteKey($now) : $entry['minute'];
        $month = null === $entry ? Periods::monthKey($now) : $entry['month'];

        $crossings = [];
        $periods = [[Periods::MINUTE, $minute, $quota->minuteLimit], [Periods::MONTH, $month, $quota->monthLimit]];
        foreach ($periods as [$name, $period, $limit]) {
            $key = $tenant . '|' . $period;
            $row = $this->usage[$key] ?? ['tenant' => $tenant, 'period' => $period, 'used' => 0, 'alerted' => 0];
            $row['used'] += $realTokens;
            $crossed = Alerts::crossed($quota->alertPercents, $limit, $row['used'], $row['alerted']);
            if ([] !== $crossed) {
                $row['alerted'] = max($crossed);
            }
            foreach ($crossed as $percent) {
                $crossings[] = new Crossing($name, $percent);
            }
            $this->usage[$key] = $row;
        }
        foreach ($this->usage as $key => $row) {
            if (count($this->usage) <= $this->maxEntries) {
                break;
            }
            if (16 === strlen($row['period'])) {
                unset($this->usage[$key]);
            }
        }

        return $crossings;
    }
}
