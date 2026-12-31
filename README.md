# php-tenant-token-quota

PSR-15 middleware that gives each tenant a token quota per minute and per calendar month, safe with simultaneous requests.

A PHP application with several tenants must stop one tenant from using up the AI budget, including under simultaneous requests. The middleware reserves an estimate before the handler runs, settles the real usage afterwards, lets abandoned reservations expire after a TTL, answers 429 above the quota, and sends a PSR-14 event once per period at 80 % and 100 %. Counting tokens, billing and frameworks are not part of the library: you provide a `UsageExtractor`.

## Install

The package is not published on Packagist. Install it from the repository:

```
composer config repositories.quota vcs https://github.com/Trysac/u1608-php-tenant-token-quota
composer require trysac/u1608-php-tenant-token-quota:dev-main
```

Requires PHP 8.4 or later. Runtime dependencies are the PSR interfaces for HTTP messages, middleware, factories, event dispatching and clocks.

## Usage

```php
<?php
require 'vendor/autoload.php';
use Trysac\PhpTenantTokenQuota\{InMemoryQuotaStore, Quota};
$store = new InMemoryQuotaStore();
$now = new DateTimeImmutable('2030-01-01 00:00:00 UTC');
$r = $store->reserve('acme', new Quota(100, 1000), 60, $now, 300);
echo $r->granted ? 'granted' : 'denied', ' ', $r->remaining, PHP_EOL;
```

This prints `granted 40`. A complete middleware example with two tenants is in `tests/Fixtures/example.php`; run it with `php tests/Fixtures/example.php` after `composer install`.

## Public API

- `TokenQuotaMiddleware` (PSR-15) takes a `QuotaStore`, a `Quota`, a `UsageExtractor`, a PSR-17 `ResponseFactoryInterface`, a PSR-20 `ClockInterface`, a PSR-14 `EventDispatcherInterface`, the name of the request attribute holding the tenant (default `tenant`), a `FailurePolicy` (default `Block`) and the reservation TTL in seconds (default 300).
- `Quota(int $minuteLimit, int $monthLimit, array $alertPercents = [80, 100])` is a readonly value object of token limits and alert percentages.
- `QuotaStore` has two methods: `reserve(string $tenant, Quota $quota, int $tokens, DateTimeImmutable $now, int $ttlSeconds): Reservation` and `settle(Reservation $reservation, int $realTokens, DateTimeImmutable $now): list<Crossing>`.
- `InMemoryQuotaStore(int $maxEntries = 10000)` keeps its data in one process; reservations and per-minute usage are capped, oldest first; monthly usage keeps one row per tenant and is never evicted.
- `PdoQuotaStore(PDO $pdo)` works over SQLite and PostgreSQL. Other drivers throw `InvalidQuotaException`. Call `createSchema()` once to create the tables.
- `UsageExtractor` has `estimate(ServerRequestInterface $request): int` and `realUsage(ServerRequestInterface $request, ResponseInterface $response): int`.
- `FailurePolicy::Allow` calls the handler without a quota when the store fails; `FailurePolicy::Block` answers 503.
- `QuotaThresholdReached` is a PSR-14 event with `tenant`, `period`, `percent` and `at`. It is dispatched once per period and percentage.
- `Reservation` exposes `granted`, `id`, `tenant`, `limit`, `remaining`, `resetAt` and `quota` for the period nearest to its limit. `Crossing` exposes `period` and `percent`.

Responses of the middleware: 400 with `{"error":"tenant_missing"}` when the tenant attribute is absent or invalid; 429 with `{"error":"quota_exceeded"}` and a `Retry-After` header above the quota; 503 with `{"error":"quota_unavailable"}` when the store fails under `Block`. Every answer that passes through the quota carries `X-Quota-Limit`, `X-Quota-Remaining` and `X-Quota-Reset` (a Unix timestamp).

## Errors

Every error extends `QuotaException`, which provides `errorCode()` and truncates its message to 200 characters.

- `InvalidQuotaException` (code `invalid_quota`) is thrown for limits below 1, alert percentages outside 1 to 100, a negative token count, a TTL below 1, a tenant name outside 1 to 255 bytes, `maxEntries` below 1, or an unsupported PDO driver.
- `StoreException` (code `store_failure`) wraps PDO errors raised during an operation.

## Limits

- A tenant name is 1 to 255 bytes long.
- Periods are UTC calendar minutes (`Y-m-d H:i`) and months (`Y-m`). A new minute or month starts from zero.
- A reservation is granted only when used tokens, unexpired reserved tokens and the new tokens fit both limits. Settling adds the real tokens, which may exceed the estimate.
- An unsettled reservation stops counting after its TTL.
- Settling a reservation the store does not know still counts the real usage in the periods of the settle time.
- The SQLite store sets a busy timeout of 5000 ms and uses `BEGIN IMMEDIATE`. The PostgreSQL store uses a transaction-scoped advisory lock per tenant.
- The in-memory store is not shared between processes.

## PostgreSQL tests

The PostgreSQL tests run only when the environment variable `QUOTA_PG_DSN` is set to a PDO DSN of a scratch database. Otherwise they skip with the reason `QUOTA_PG_DSN is not set; PostgreSQL tests are skipped`.

## Security

See [docs/SECURITY.md](docs/SECURITY.md) for the threat model and its limits.

## How to verify

```
composer install
php vendor/bin/phpunit
php tests/Fixtures/example.php
```

The parallel SQLite test starts four real PHP processes over one temporary database file.
