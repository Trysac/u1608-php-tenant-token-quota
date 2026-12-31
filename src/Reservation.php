<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota;

/**
 * The answer of a store to a reservation request.
 *
 * The limit, remaining and reset time describe the period nearest to its limit.
 */
final readonly class Reservation
{
    /** True when the tokens were reserved. */
    public bool $granted;

    /** The reservation identifier, empty when not granted. */
    public string $id;

    /** The tenant the reservation belongs to. */
    public string $tenant;

    /** The limit of the nearest period. */
    public int $limit;

    /** The tokens left in the nearest period. */
    public int $remaining;

    /** The moment the nearest period restarts from zero. */
    public \DateTimeImmutable $resetAt;

    /** The quota the reservation was made with, used again when settling. */
    public Quota $quota;

    /**
     * Creates the reservation.
     *
     * @param bool $granted whether the tokens were reserved
     * @param string $id the reservation identifier
     * @param string $tenant the tenant
     * @param int $limit the limit of the nearest period
     * @param int $remaining the tokens left in the nearest period
     * @param \DateTimeImmutable $resetAt the reset time of the nearest period
     * @param Quota $quota the quota in force
     */
    public function __construct(bool $granted, string $id, string $tenant, int $limit, int $remaining, \DateTimeImmutable $resetAt, Quota $quota)
    {
        $this->granted = $granted;
        $this->id = $id;
        $this->tenant = $tenant;
        $this->limit = $limit;
        $this->remaining = $remaining;
        $this->resetAt = $resetAt;
        $this->quota = $quota;
    }

    /**
     * Builds a reservation from an admission decision.
     *
     * @param string $tenant the tenant
     * @param Quota $quota the quota in force
     * @param Admission $admission the decision
     * @param string $id the identifier, empty when not granted
     * @param \DateTimeImmutable $now the current time
     *
     * @internal
     */
    public static function fromAdmission(string $tenant, Quota $quota, Admission $admission, string $id, \DateTimeImmutable $now): self
    {
        $resetAt = Periods::MINUTE === $admission->period ? Periods::minuteReset($now) : Periods::monthReset($now);

        return new self($admission->granted, $id, $tenant, $admission->limit, $admission->remaining, $resetAt, $quota);
    }
}
