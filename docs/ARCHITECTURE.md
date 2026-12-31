# Architecture

One file per type; each responsibility lives in one place.

- `TokenQuotaMiddleware` (PSR-15) reads the tenant attribute, reserves an estimate, calls the handler exactly once outside any `try` that handles store errors, settles the real usage, and dispatches one `QuotaThresholdReached` per `Crossing`. It adds the quota headers to the handler's response, or to the 429 answer.
- `QuotaStore` has `reserve` and `settle`. All counting is inside the stores.
- `Admission` is the only place where limits are compared and the period nearest to its limit is chosen.
- `Alerts` is the only place where alert percentages are computed. A percentage is reported only once, when usage first reaches it.
- `Periods` builds UTC period keys (`Y-m-d H:i` for the minute, `Y-m` for the month) and reset times. A new key starts from zero, so no reset code exists, including from December to January.
- `Guard` validates arguments: tenant length, non-negative tokens, TTL of at least 1.
- `Ids` generates 32-character hexadecimal reservation identifiers from `random_bytes`.
- `InMemoryQuotaStore` keeps usage and reservations in two arrays. Reservations and per-minute usage are capped at `maxEntries`, oldest first; monthly usage is never evicted, because that would reset a quota.
- `PdoQuotaStore` uses the tables `quota_usage(tenant, period, used, alerted)` and `quota_reservations(id, tenant, minute_key, month_key, tokens, expires_at)`. Each method runs in one transaction; usage is written with `INSERT ... ON CONFLICT(tenant, period) DO UPDATE`. On failure it rolls back and rethrows; PDO errors become `StoreException`.
- `Reservation` carries an extra `quota` field because `settle` receives no `Quota` argument and needs the limits and alert percentages.

Errors: `QuotaException` is the base class with `errorCode()`; `InvalidQuotaException` (`invalid_quota`) and `StoreException` (`store_failure`) extend it. Exceptions thrown by a PSR-14 listener propagate to the caller.

Old minute rows of a tenant are removed on its next reservation or settle; month rows are kept.
