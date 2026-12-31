<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota;

/**
 * The decision to grant or refuse tokens, the single place where the limits are compared.
 *
 * @internal
 */
final readonly class Admission
{
    /** True when the tokens fit in both limits. */
    public bool $granted;

    /** Name of the period nearest to its limit. */
    public string $period;

    /** Limit of that period. */
    public int $limit;

    /** Tokens left in that period. */
    public int $remaining;

    /**
     * Creates the decision.
     */
    public function __construct(bool $granted, string $period, int $limit, int $remaining)
    {
        $this->granted = $granted;
        $this->period = $period;
        $this->limit = $limit;
        $this->remaining = $remaining;
    }

    /**
     * Decides whether the tokens fit, given what is already used or reserved.
     *
     * @param Quota $quota the limits
     * @param int $minuteHeld tokens used plus reserved in the minute
     * @param int $monthHeld tokens used plus reserved in the month
     * @param int $tokens the tokens asked for
     */
    public static function evaluate(Quota $quota, int $minuteHeld, int $monthHeld, int $tokens): self
    {
        $minuteFree = $quota->minuteLimit - $minuteHeld;
        $monthFree = $quota->monthLimit - $monthHeld;
        $minuteFits = $tokens <= $minuteFree;
        $monthFits = $tokens <= $monthFree;
        $granted = $minuteFits && $monthFits;
        if ($granted || (!$minuteFits && !$monthFits)) {
            $useMinute = $minuteFree <= $monthFree;
        } else {
            $useMinute = !$minuteFits;
        }
        $free = $useMinute ? $minuteFree : $monthFree;

        return new self(
            $granted,
            $useMinute ? Periods::MINUTE : Periods::MONTH,
            $useMinute ? $quota->minuteLimit : $quota->monthLimit,
            max(0, $free - ($granted ? $tokens : 0)),
        );
    }
}
