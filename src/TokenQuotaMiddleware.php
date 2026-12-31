<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota;

use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * PSR-15 middleware applying token quotas per tenant, per minute and per calendar month.
 *
 * It reserves an estimate before the handler runs and settles the real usage afterwards.
 * Answers: 400 without a tenant, 429 above the quota, 503 when the store fails under the Block policy.
 */
final class TokenQuotaMiddleware implements MiddlewareInterface
{
    /**
     * Creates the middleware.
     *
     * @param QuotaStore $store the counting store
     * @param Quota $quota the limits applied to every tenant
     * @param UsageExtractor $usage the token estimate and real usage
     * @param ResponseFactoryInterface $responses the factory of the 400, 429 and 503 answers
     * @param ClockInterface $clock the clock
     * @param EventDispatcherInterface $events the dispatcher of threshold events
     * @param string $tenantAttribute the request attribute that holds the tenant
     * @param string $policy FailurePolicy::Allow or FailurePolicy::Block, what to do when the store fails
     * @param int $ttlSeconds seconds after which an abandoned reservation expires
     *
     * @throws InvalidQuotaException when ttlSeconds is below 1
     */
    public function __construct(
        private readonly QuotaStore $store,
        private readonly Quota $quota,
        private readonly UsageExtractor $usage,
        private readonly ResponseFactoryInterface $responses,
        private readonly ClockInterface $clock,
        private readonly EventDispatcherInterface $events,
        private readonly string $tenantAttribute = 'tenant',
        private readonly string $policy = FailurePolicy::Block,
        private readonly int $ttlSeconds = 300,
    ) {
        if ($ttlSeconds < 1) {
            throw new InvalidQuotaException('ttlSeconds must be at least 1');
        }
    }

    /**
     * Applies the quota around the handler.
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $tenant = $request->getAttribute($this->tenantAttribute);
        if (!is_string($tenant) || !Guard::isTenant($tenant)) {
            return $this->plain(400, 'tenant_missing');
        }
        $now = $this->clock->now();
        $estimate = $this->usage->estimate($request);
        Guard::usage($estimate);

        try {
            $reservation = $this->store->reserve($tenant, $this->quota, $estimate, $now, $this->ttlSeconds);
        } catch (StoreException) {
            $reservation = null;
        }
        if (null === $reservation) {
            return FailurePolicy::Allow === $this->policy ? $handler->handle($request) : $this->plain(503, 'quota_unavailable');
        }
        if (!$reservation->granted) {
            return $this->deny($reservation, $now);
        }

        $response = $handler->handle($request);
        $real = $this->usage->realUsage($request, $response);
        Guard::usage($real);

        $settledAt = $this->clock->now();
        try {
            $crossings = $this->store->settle($reservation, $real, $settledAt);
        } catch (StoreException) {
            $crossings = [];
        }
        foreach ($crossings as $crossing) {
            $this->events->dispatch(new QuotaThresholdReached($tenant, $crossing->period, $crossing->percent, $settledAt));
        }

        return $this->withQuotaHeaders($response, $reservation);
    }

    private function deny(Reservation $reservation, \DateTimeImmutable $now): ResponseInterface
    {
        $retry = max(1, $reservation->resetAt->getTimestamp() - $now->getTimestamp());
        $response = $this->plain(429, 'quota_exceeded')->withHeader('Retry-After', (string) $retry);

        return $this->withQuotaHeaders($response, $reservation);
    }

    private function plain(int $status, string $code): ResponseInterface
    {
        $response = $this->responses->createResponse($status)->withHeader('Content-Type', 'application/json');
        $response->getBody()->write('{"error":"' . $code . '"}');

        return $response;
    }

    private function withQuotaHeaders(ResponseInterface $response, Reservation $reservation): ResponseInterface
    {
        return $response
            ->withHeader('X-Quota-Limit', (string) $reservation->limit)
            ->withHeader('X-Quota-Remaining', (string) $reservation->remaining)
            ->withHeader('X-Quota-Reset', (string) $reservation->resetAt->getTimestamp());
    }
}
