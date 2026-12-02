# Changelog

All notable changes to the LicenseFlow PHP SDK will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Security
- Require `firebase/php-jwt` ^7.0 (GHSA-2x45-7fc3-mxwq). `validateProofOffline()` now rejects HS256 secrets shorter than 32 bytes instead of accepting them; it returns `valid => false` with `Provided key is too short`.

### Changed
- Minimum PHP version is now 8.0 (required by `firebase/php-jwt` 7; PHP 7.4 is end-of-life).

## [2.3.0] - 2026-10-13

### Changed
- Core calls (verify, activate, deactivate, checkout, lease status, offline, usage, entitlements, authorize) use the new canonical API addresses on api.licenseflow.dev, e.g. `/v1/licenses/verify`.
- If the gateway does not recognise a new address it falls back once to the legacy path. Self-hosted and direct backend URLs keep using legacy paths.
- Legacy paths remain supported indefinitely; no code changes are required.

## [2.1.1] - 2026-03-09

### Changed
- Standardized API endpoints to use branded `api.licenseflow.dev` gateway
- Improved error handling in `handleException` for better Guzzle 7 compatibility
- Removed redundant FQCN references in exception handling for cleaner linting

## [2.1.0] - 2026-02-17

### Added
- Environment scoping support: `environment_id` parameter now supported in all license operations
- Cache isolation between environments to prevent cross-environment cache collisions

### Changed
- Updated `verify()` method to include `environment_id` in cache key generation
- Cache key format now: `"verify:{$licenseKey}:{$deviceId}:{$environmentId}"`
- Defaults to `'default'` environment when `environment_id` is not provided

### Technical Details
- **Breaking Change**: None - fully backward compatible
- **Migration**: No code changes required for existing implementations
- **Usage**: Pass `environment_id` in payload array to scope licenses to specific environments

## [2.0.0] - Previous Release

Initial release with core license management features.
