# Changelog

All notable changes to the LicenseFlow PHP SDK will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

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
