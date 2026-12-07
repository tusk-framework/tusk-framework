# Changelog

All notable changes to `tusk-framework/framework` are documented in this file.

## [1.2.0] - 2026-12-07

### Added
- **Engine Control API `v1` PHP SDK (`#7`)**: added `EngineControlClientInterface`, `EngineHealthStatus`, `EngineReadinessStatus`, `EngineMetadata`, `EngineControlClientConfig`, and `HttpEngineControlClient` (PSR-7/PSR-18) with strict `v1` version checks, bearer token redaction, and idempotent `GET` retries.
- **Provider-Neutral Components (`#8`)**: added `SecretStoreInterface`, `SecretValue` (redacted in `__toString`, `__debugInfo`, and `jsonSerialize`), `EnvironmentSecretStore` (with `*_FILE` support), `InMemorySecretStore`, `InMemoryKeyValueStore`, `InMemoryLock`, and `ComponentProviderRegistry` (blocking in-memory fallback in production mode).

### Documentation
- Moved `.superpowers/sdd` reports under `docs/superpowers/sdd`.

## [1.1.0] - 2026-12-07

### Added
- **Web Security Primitives (`#75`)**: added `PasswordHasher`, `TokenHasher`, `CorsMiddleware`, `CsrfMiddleware`, and `SecurityHeadersMiddleware` in `tusk-security`.
- **Container & AOT Wiring**: added circular-dependency detection in `Container` and AOT wiring improvements in `ApplicationBuilder`.

### Changed
- Enforced `"minimum-stability": "stable"` in `composer.json` and verified PHPStan across packages (`#74`).

## [1.0.1] - 2026-12-07

### Security & Fixed
- Resolved P0 framework security and RoadRunner worker-isolation issues (`#67`–`#73`), including request-scope cleanup, validation/serialization hardening, and path safety.

## [1.0.0]

### Changed
- `tusk migrate` now applies pending versioned Doctrine migrations instead of performing direct SchemaTool synchronization. The local-only SchemaTool convenience is `tusk schema:sync --force`; production use is prohibited.
- Generated projects include migration configuration, a migrations directory, and database workflow guidance. Existing databases are not baselined automatically; production migration and rollback require explicit acknowledgements.
- Framework commands, including `migrate:status` and `make:migration`, can be used before `tusk build`. Compiled application commands remain available after building and cannot override reserved Framework command names.
