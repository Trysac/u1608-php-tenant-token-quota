<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Trysac\PhpTenantTokenQuota\InMemoryQuotaStore;
use Trysac\PhpTenantTokenQuota\Quota;
use Trysac\PhpTenantTokenQuota\Tests\CountingHandler;
use Trysac\PhpTenantTokenQuota\Tests\FakeClock;
use Trysac\PhpTenantTokenQuota\Tests\FixedUsage;
use Trysac\PhpTenantTokenQuota\Tests\RecordingDispatcher;
use Trysac\PhpTenantTokenQuota\TokenQuotaMiddleware;

require_once __DIR__ . '/../../vendor/autoload.php';

$factory = new Psr17Factory();
$middleware = new TokenQuotaMiddleware(
    new InMemoryQuotaStore(),
    new Quota(100, 1000),
    new FixedUsage(60, 60),
    $factory,
    new FakeClock(new DateTimeImmutable('2030-01-01 00:00:10 UTC')),
    new RecordingDispatcher(),
);
$handler = new CountingHandler($factory);

foreach (['alpha', 'alpha', 'beta'] as $tenant) {
    $response = $middleware->process($factory->createServerRequest('GET', '/')->withAttribute('tenant', $tenant), $handler);
    $line = sprintf('%s %d remaining=%s', $tenant, $response->getStatusCode(), $response->getHeaderLine('X-Quota-Remaining'));
    if (429 === $response->getStatusCode()) {
        $line .= ' retry-after=' . $response->getHeaderLine('Retry-After');
    }
    echo $line, PHP_EOL;
}
