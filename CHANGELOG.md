# Changelog

## v0.1.0 - 2026-12-08

- First version: `FhirClient` (PSR-18), `ClientCredentialsTokenProvider`, `Bundle` helpers,
  data-type helpers, `AllergyIntolerance` / `DocumentReference` / `Appointment` views and `AppointmentBuilder`.
- Versioned updates: `update(..., ifMatch:)`, `updateIfUnchanged()`, `modify()` with automatic retry on conflict,
  `delete(..., ifMatch:)`, and `VersionConflictException` for 412 (and 409 on If-Match requests).
  `read()` fills `meta.versionId` from the ETag header when the body has none.
- Conditional create: `create(..., ifNoneExist:)`.
- Search via `POST [type]/_search`, per call (`viaPost: true`) or for the whole client (`searchViaPost`).
- `BundleBuilder` for transaction and batch Bundles with `urn:uuid` placeholder references, and
  `FhirClient::submit()` returning a `BundleResponse` that maps results back to entries.
- `FhirClient::make()` and `ClientCredentialsTokenProvider::make()` pick up an installed HTTP library automatically.
- Laravel integration: auto-discovered service provider, `config/fhir.php` with multiple connections,
  `Fhir` facade, injectable `FhirClient`, tokens cached in Laravel's cache, `Fhir::useHttpClient()` for tests.
- `Reference::make()` leaves `urn:`, `#` and absolute references unchanged.
- Opt-in integration suite against a live FHIR R4 server (`composer test:integration`, HAPI public
  server by default), plus a weekly/on-demand GitHub Actions workflow for it.
