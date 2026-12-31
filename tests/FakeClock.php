<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota\Tests;

use Psr\Clock\ClockInterface;

/**
 * A PSR-20 clock that only moves when told to.
 *
 * @internal
 */
final class FakeClock implements ClockInterface
{
    public function __construct(private \DateTimeImmutable $now) {}

    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }

    public function set(\DateTimeImmutable $now): void
    {
        $this->now = $now;
    }

    public function advance(string $modifier): void
    {
        $this->now = $this->now->modify($modifier);
    }
}
