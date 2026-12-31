<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota;

/**
 * The token limits of one tenant.
 */
final readonly class Quota
{
    /** Tokens allowed per UTC minute. */
    public int $minuteLimit;

    /** Tokens allowed per UTC calendar month. */
    public int $monthLimit;

    /**
     * Percentages of a limit at which a threshold event is reported.
     *
     * @var list<int>
     */
    public array $alertPercents;

    /**
     * Creates the quota.
     *
     * @param int $minuteLimit tokens per minute, at least 1
     * @param int $monthLimit tokens per month, at least 1
     * @param list<int> $alertPercents alert percentages, each from 1 to 100
     *
     * @throws InvalidQuotaException when a limit or a percentage is out of range
     */
    public function __construct(int $minuteLimit, int $monthLimit, array $alertPercents = [80, 100])
    {
        if ($minuteLimit < 1 || $monthLimit < 1) {
            throw new InvalidQuotaException('limits must be at least 1');
        }
        foreach ($alertPercents as $percent) {
            if ($percent < 1 || $percent > 100) {
                throw new InvalidQuotaException('alert percentages must be between 1 and 100');
            }
        }
        $this->minuteLimit = $minuteLimit;
        $this->monthLimit = $monthLimit;
        $this->alertPercents = $alertPercents;
    }
}
