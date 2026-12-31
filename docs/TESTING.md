# Testing

## Running

```sh
composer install
php vendor/bin/phpunit
php tests/Fixtures/example.php
```

## Test files

- `tests/QuotaTest.php`: `Quota` defaults and validation, and the error classes (codes and 200-character message limit).
- `tests/InternalsTest.php`: UTC period keys and reset times, including a month reset from the end of January; `Alerts` ordering and deduplication; `Admission` choice of the nearest period; `Ids` format.
- `tests/QuotaStoreContract.php`: a trait with the behaviour every store must have: grants and denials, all-or-nothing reservation, month as nearest period, settle releasing the estimate, real usage above the estimate, TTL expiry, minute and year-end rollover, UTC keys, threshold crossings returned once, several thresholds in one settle, tenant independence, settling unknown reservations, and invalid arguments.
- `tests/InMemoryQuotaStoreTest.php`: uses the contract; checks the `maxEntries` validation and eviction of the oldest reservations and usage rows.
- `tests/PdoQuotaStoreSqliteTest.php`: uses the contract over `sqlite::memory:`; checks idempotent `createSchema()`, rollback and rethrow on failure, and a parallel test that starts four `PHP_BINARY` processes with `proc_open` on `tests/Fixtures/worker.php` over one temporary SQLite file and asserts the quota is never exceeded.
- `tests/PdoQuotaStorePostgresTest.php`: uses the contract over PostgreSQL. It runs only when `QUOTA_PG_DSN` is set and otherwise skips with a visible reason.
- `tests/StoreEquivalenceTest.php`: a seeded property test comparing `PdoQuotaStore` with `InMemoryQuotaStore` over random sequences.
- `tests/TokenQuotaMiddlewareTest.php`: tests of the middleware.
- `tests/ExampleTest.php`: runs `tests/Fixtures/example.php` and asserts its output for two tenants.

Helpers in `tests/`: `FakeClock` (a PSR-20 clock that moves only when told to), `RecordingDispatcher` (a PSR-14 dispatcher that records events), `FixedUsage` (a `UsageExtractor` with fixed numbers), `CountingHandler` (a handler that counts its calls), `FailingStore` (a store that fails on reserve, or on settle when wrapping an inner store).

## Scope

The tests use no network, no remote service and no real model. The only optional external dependency is PostgreSQL, enabled by `QUOTA_PG_DSN`.
