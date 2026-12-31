# Stack

## Used

| Tool | Why |
|---|---|
| PHP 8.4 or later | Typed readonly classes, `declare(strict_types=1)` in every file. |
| Composer | Installs the package; PSR-4 autoloading from `src/` and `tests/`. |
| psr/http-message 2.x | Request and response types used by the middleware and `UsageExtractor`. |
| psr/http-server-middleware 1.x | The `MiddlewareInterface` and `RequestHandlerInterface` contracts. |
| psr/http-factory 1.x | `ResponseFactoryInterface` for the 400, 429 and 503 answers. |
| psr/event-dispatcher 1.x | PSR-14 dispatch of `QuotaThresholdReached`. |
| psr/clock 1.x | PSR-20 clock injected into the middleware. |
| PDO (SQLite, PostgreSQL) | Persistent shared counting in `PdoQuotaStore`. |
| nyholm/psr7 1.8 (development only) | PSR-7 and PSR-17 implementation for tests and the example. Not used in `src/`. |
| PHPUnit | Test runner. |

## Discarded

The specification names no discarded alternatives.
