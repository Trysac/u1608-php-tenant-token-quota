# Security notes

## Threat model

`trysac/u1608-php-tenant-token-quota` is a library without network or file I/O of its own; its persistence goes through the PDO connection the application provides.

Defended:

- **SQL injection**: every value reaches the database as a bound parameter. The table and column names are fixed strings in the code.
- **Oversized or invalid input**: tenant names longer than 255 bytes or empty are rejected; negative token counts and TTLs below 1 are rejected; alert percentages outside 1 to 100 and limits below 1 are rejected.
- **Unbounded memory in the in-memory store**: reservations and per-minute usage are capped by `maxEntries` (default 10000), oldest first. Monthly usage takes one row per tenant and is not capped, so tenant names must come from a trusted source.
- **Reservation identifier guessing**: identifiers are 128 random bits from `random_bytes`.
- **Information leakage in errors**: exception messages are truncated to 200 characters, and PDO errors are reported as `store_failure` without the driver message. Error responses contain only a fixed code.
- **Store outage**: `FailurePolicy::Block` answers 503 without calling the handler; `FailurePolicy::Allow` calls the handler without counting.

Not defended:

- **Tenant spoofing**: the tenant is read from a request attribute that the application sets. The library does not authenticate it.
- **Quota bypass under `Allow`**: when the store fails, the call runs without a quota.
- **Lost usage**: when `settle` fails, the middleware swallows the `StoreException` and the real usage is not counted, so a tenant can exceed its quota.
- **Multi-process use of the in-memory store**: its counters are per process and are not shared.
- **Estimate accuracy**: the reservation uses the estimate from `UsageExtractor`; a wrong estimate lets a tenant use more than the limit until settlement.
- **Listener failures**: exceptions thrown by a PSR-14 listener propagate to the caller after the response is computed.

To report a vulnerability, contact the maintainers through the repository's security reporting channel.
