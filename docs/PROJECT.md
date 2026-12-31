# Project record

## Objective

Give each tenant of a PHP application a token quota per minute and per calendar month, enforced by a PSR-15 middleware that stays correct under simultaneous requests.

## Scope

- In scope: the public API described in [README.md](../README.md): the middleware, the `QuotaStore` contract with the in-memory and PDO implementations (SQLite and PostgreSQL), `Quota`, `FailurePolicy`, `QuotaThresholdReached`, `UsageExtractor`, and the error classes.
- In scope: reservations that are all-or-nothing and expire by TTL, settlement with real usage, and PSR-14 threshold events at each configured percentage.
- Out of scope: counting tokens, billing, and framework integration. The application supplies token estimates and real usage through `UsageExtractor`.

## Timeline

| Date | Event                                                 |
| ---- | ----------------------------------------------------- |
| 2026 | Repository created from the factory utility template. |

## Effort metrics

| Metric                  | Value               |
| ----------------------- | ------------------- |
| Tokens (input / output) | 4849149 / 233956    |
| Hours (human)           | pending measurement |
| Cost (USD)              | 1.5762              |
