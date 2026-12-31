<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota;

/**
 * An alert percentage reached for the first time in a period.
 */
final readonly class Crossing
{
    /** The period name, minute or month. */
    public string $period;

    /** The alert percentage that was reached. */
    public int $percent;

    /**
     * Creates the crossing.
     *
     * @param string $period the period name, minute or month
     * @param int $percent the percentage reached
     */
    public function __construct(string $period, int $percent)
    {
        $this->period = $period;
        $this->percent = $percent;
    }
}
