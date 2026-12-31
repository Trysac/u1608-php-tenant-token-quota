<?php

declare(strict_types=1);

namespace Trysac\PhpTenantTokenQuota\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Trysac\PhpTenantTokenQuota\FailurePolicy;
use Trysac\PhpTenantTokenQuota\InMemoryQuotaStore;
use Trysac\PhpTenantTokenQuota\InvalidQuotaException;
use Trysac\PhpTenantTokenQuota\Quota;
use Trysac\PhpTenantTokenQuota\QuotaStore;
use Trysac\PhpTenantTokenQuota\TokenQuotaMiddleware;

/**
 * Tests of the PSR-15 middleware.
 *
 * @internal
 */
final class TokenQuotaMiddlewareTest extends TestCase
{
    private Psr17Factory $factory;
    private FakeClock $clock;
    private RecordingDispatcher $dispatcher;
    private CountingHandler $handler;

    protected function setUp(): void
    {
        $this->factory = new Psr17Factory();
        $this->clock = new FakeClock(new \DateTimeImmutable('2030-01-01 00:00:10 UTC'));
        $this->dispatcher = new RecordingDispatcher();
        $this->handler = new CountingHandler($this->factory);
    }

    public function testMissingTenantIsABadRequest(): void
    {
        $middleware = $this->make(new InMemoryQuotaStore());
        $response = $middleware->process($this->factory->createServerRequest('GET', '/'), $this->handler);
        self::assertSame(400, $response->getStatusCode());
        self::assertSame('{"error":"tenant_missing"}', (string) $response->getBody());
        self::assertSame(0, $this->handler->calls);
    }

    public function testInvalidTenantsAreBadRequests(): void
    {
        $middleware = $this->make(new InMemoryQuotaStore());
        foreach ([123, '', str_repeat('x', 256)] as $tenant) {
            $request = $this->factory->createServerRequest('GET', '/')->withAttribute('tenant', $tenant);
            self::assertSame(400, $middleware->process($request, $this->handler)->getStatusCode());
        }
        self::assertSame(0, $this->handler->calls);
    }

    public function testGrantedRequestCarriesQuotaHeaders(): void
    {
        $response = $this->send($this->make(new InMemoryQuotaStore()), 'acme');
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('100', $response->getHeaderLine('X-Quota-Limit'));
        self::assertSame('80', $response->getHeaderLine('X-Quota-Remaining'));
        self::assertSame((string) new \DateTimeImmutable('2030-01-01 00:01:00 UTC')->getTimestamp(), $response->getHeaderLine('X-Quota-Reset'));
        self::assertSame(1, $this->handler->calls);
    }

    public function testCustomTenantAttributeIsUsed(): void
    {
        $middleware = new TokenQuotaMiddleware(new InMemoryQuotaStore(), new Quota(100, 1000), new FixedUsage(20, 20), $this->factory, $this->clock, $this->dispatcher, 'org');
        $request = $this->factory->createServerRequest('GET', '/')->withAttribute('org', 'acme');
        self::assertSame(200, $middleware->process($request, $this->handler)->getStatusCode());
    }

    public function testAboveTheQuotaAnswers429(): void
    {
        $middleware = $this->make(new InMemoryQuotaStore(), 60, 60);
        self::assertSame(200, $this->send($middleware, 'acme')->getStatusCode());
        $denied = $this->send($middleware, 'acme');
        self::assertSame(429, $denied->getStatusCode());
        self::assertSame('50', $denied->getHeaderLine('Retry-After'));
        self::assertSame('100', $denied->getHeaderLine('X-Quota-Limit'));
        self::assertSame('40', $denied->getHeaderLine('X-Quota-Remaining'));
        self::assertSame((string) new \DateTimeImmutable('2030-01-01 00:01:00 UTC')->getTimestamp(), $denied->getHeaderLine('X-Quota-Reset'));
        self::assertSame(1, $this->handler->calls);
    }

    public function testStoreFailureWithAllowCallsTheHandler(): void
    {
        $middleware = $this->make(new FailingStore(), 20, 20, FailurePolicy::Allow);
        $response = $this->send($middleware, 'acme');
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(1, $this->handler->calls);
        self::assertSame([], $this->dispatcher->events);
    }

    public function testStoreFailureWithBlockAnswers503(): void
    {
        $middleware = $this->make(new FailingStore(), 20, 20, FailurePolicy::Block);
        $response = $this->send($middleware, 'acme');
        self::assertSame(503, $response->getStatusCode());
        self::assertSame(0, $this->handler->calls);
    }

    public function testSettleFailureKeepsTheResponse(): void
    {
        $middleware = $this->make(new FailingStore(new InMemoryQuotaStore()), 100, 100, FailurePolicy::Block);
        self::assertSame(200, $this->send($middleware, 'acme')->getStatusCode());
        self::assertSame(1, $this->handler->calls);
        self::assertSame([], $this->dispatcher->events);
    }

    public function testThresholdEventsAreSentOncePerPeriod(): void
    {
        $middleware = $this->make(new InMemoryQuotaStore(), 20, 20);
        for ($i = 1; $i <= 5; ++$i) {
            self::assertSame(200, $this->send($middleware, 'acme')->getStatusCode());
            if ($i < 4) {
                self::assertSame([], $this->dispatcher->events);
            }
        }
        self::assertSame(['acme:minute:80', 'acme:minute:100'], $this->dispatcher->labels());
        self::assertSame(429, $this->send($middleware, 'acme')->getStatusCode());
        self::assertCount(2, $this->dispatcher->events);

        $this->clock->advance('+1 minute');
        for ($i = 1; $i <= 5; ++$i) {
            self::assertSame(200, $this->send($middleware, 'acme')->getStatusCode());
        }
        self::assertSame(
            ['acme:minute:80', 'acme:minute:100', 'acme:minute:80', 'acme:minute:100'],
            $this->dispatcher->labels(),
        );
    }

    public function testMonthChangesFromDecemberToJanuary(): void
    {
        $this->clock->set(new \DateTimeImmutable('2029-12-31 23:59:30 UTC'));
        $middleware = $this->make(new InMemoryQuotaStore(), 60, 60, FailurePolicy::Block, new Quota(1000, 100));
        self::assertSame(200, $this->send($middleware, 'acme')->getStatusCode());
        $denied = $this->send($middleware, 'acme');
        self::assertSame(429, $denied->getStatusCode());
        self::assertSame('30', $denied->getHeaderLine('Retry-After'));
        self::assertSame((string) new \DateTimeImmutable('2030-01-01 00:00:00 UTC')->getTimestamp(), $denied->getHeaderLine('X-Quota-Reset'));

        $this->clock->set(new \DateTimeImmutable('2030-01-01 00:00:10 UTC'));
        $granted = $this->send($middleware, 'acme');
        self::assertSame(200, $granted->getStatusCode());
        self::assertSame('40', $granted->getHeaderLine('X-Quota-Remaining'));
    }

    public function testNegativeUsageIsRejected(): void
    {
        $request = $this->factory->createServerRequest('GET', '/')->withAttribute('tenant', 'acme');
        try {
            $this->make(new InMemoryQuotaStore(), -1, 0)->process($request, $this->handler);
            self::fail('a negative estimate must be rejected');
        } catch (InvalidQuotaException) {
            self::assertSame(0, $this->handler->calls);
        }
        $this->expectException(InvalidQuotaException::class);
        $this->make(new InMemoryQuotaStore(), 1, -1)->process($request, $this->handler);
    }

    public function testRejectsAnInvalidTtl(): void
    {
        $this->expectException(InvalidQuotaException::class);
        new TokenQuotaMiddleware(new InMemoryQuotaStore(), new Quota(1, 1), new FixedUsage(0, 0), $this->factory, $this->clock, $this->dispatcher, 'tenant', FailurePolicy::Block, 0);
    }

    private function make(QuotaStore $store, int $estimate = 20, int $real = 20, FailurePolicy $policy = FailurePolicy::Block, ?Quota $quota = null): TokenQuotaMiddleware
    {
        return new TokenQuotaMiddleware(
            $store,
            $quota ?? new Quota(100, 1000),
            new FixedUsage($estimate, $real),
            $this->factory,
            $this->clock,
            $this->dispatcher,
            'tenant',
            $policy,
        );
    }

    private function send(TokenQuotaMiddleware $middleware, string $tenant): ResponseInterface
    {
        /** @var ServerRequestInterface $request */
        $request = $this->factory->createServerRequest('GET', '/')->withAttribute('tenant', $tenant);

        return $middleware->process($request, $this->handler);
    }
}
