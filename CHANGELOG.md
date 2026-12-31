# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Add `TokenQuotaMiddleware`, a PSR-15 per-tenant token quota per minute and per month, with `InMemoryQuotaStore`, `PdoQuotaStore` (SQLite, PostgreSQL), 429 headers, a failure policy and PSR-14 threshold events.
- Initial project structure from the factory utility template.
