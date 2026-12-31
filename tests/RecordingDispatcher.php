<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota\Tests;

use Psr\EventDispatcher\EventDispatcherInterface;
use Trysac\PhpTenantTokenQuota\QuotaThresholdReached;

/**
 * A PSR-14 dispatcher that records the events it receives.
 *
 * @internal
 */
final class RecordingDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    public function dispatch(object $event): object
    {
        $this->events[] = $event;

        return $event;
    }

    /**
     * @return list<string>
     */
    public function labels(): array
    {
        $labels = [];
        foreach ($this->events as $event) {
            $labels[] = $event instanceof QuotaThresholdReached ? $event->tenant . ':' . $event->period . ':' . $event->percent : 'unknown';
        }

        return $labels;
    }
}
