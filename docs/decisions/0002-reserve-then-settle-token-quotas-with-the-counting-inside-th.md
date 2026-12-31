# Reserve-then-settle token quotas with the counting inside the store

Status: accepted (generated, pending human review)

## Context

Several simultaneous requests of one tenant must never exceed a token budget, while the real token usage is only known after the call. Counting in the middleware would race between processes.

## Decision

The middleware only orchestrates. QuotaStore.reserve atomically checks used plus unexpired reservations plus the estimate against the minute and month limits, all or nothing. QuotaStore.settle releases the reservation and adds the real tokens. Period keys are UTC text, so a new minute or month starts from zero with no reset code. PdoQuotaStore does each operation in one transaction (BEGIN IMMEDIATE on SQLite, advisory lock per tenant on PostgreSQL). Reservation carries the Quota so settle can compute threshold crossings.

## Consequences

Abandoned reservations expire by TTL, so a crashed handler cannot lock tokens forever. A store failure is a policy choice (Allow or Block). Real usage above the estimate is still counted, so a tenant can overshoot by one call at most. SQLite serialises all writers on the file, which suits tests and small deployments.
