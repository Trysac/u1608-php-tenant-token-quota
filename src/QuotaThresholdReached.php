<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota;

/**
 * PSR-14 event sent once per period when a tenant reaches an alert percentage.
 */
final readonly class QuotaThresholdReached
{
    /** The tenant. */
    public string $tenant;

    /** The period name, minute or month. */
    public string $period;

    /** The alert percentage reached. */
    public int $percent;

    /** The moment the threshold was noticed. */
    public \DateTimeImmutable $at;

    /**
     * Creates the event.
     *
     * @param string $tenant the tenant
     * @param string $period the period name
     * @param int $percent the percentage reached
     * @param \DateTimeImmutable $at the moment
     */
    public function __construct(string $tenant, string $period, int $percent, \DateTimeImmutable $at)
    {
        $this->tenant = $tenant;
        $this->period = $period;
        $this->percent = $percent;
        $this->at = $at;
    }
}
