# LicenseFlow PHP SDK

[![Packagist Version](https://img.shields.io/packagist/v/licenseflow/php-sdk)](https://packagist.org/packages/licenseflow/php-sdk)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](https://opensource.org/licenses/MIT)

**Stop Building Licensing Infrastructure. Start Shipping Software.**

The official PHP SDK for [LicenseFlow](https://licenseflow.dev). Protect your intellectual property, enforce entitlements, and manage software distribution with enterprise-grade security.

## Installation

```bash
composer require licenseflow/php-sdk
```

## Quick Start

```php
<?php
require 'vendor/autoload.php';

use LicenseFlow\Client;

$client = new Client([
    'baseUrl' => 'https://api.licenseflow.dev',
    'api_key' => 'lf_live_xxxxxxxxxxxx',
    'jwt_secret' => 'your-jwt-secret' // at least 32 bytes (HS256)
]);

$activation = $client->activate([
    'license_key' => 'XXXX-YYYY-ZZZZ-AAAA',
    'device_name' => 'Web Server 01'
]);
echo "Activated: " . ($activation['success'] ? 'Yes' : 'No') . "\n";

$verification = $client->verify([
    'license_key' => 'XXXX-YYYY-ZZZZ-AAAA'
]);
echo "Valid: " . ($verification['valid'] ? 'Yes' : 'No') . "\n";
```

---

## Entitlement Caching

The SDK includes `EntitlementCache` for TTL-based caching and offline grace period support.

```php
$client = new Client([
    'baseUrl'      => 'https://api.licenseflow.dev',
    'api_key'      => 'lf_live_xxxxxxxxxxxx',
    'jwt_secret'   => 'your-jwt-secret', // at least 32 bytes (HS256)
    'cache_ttl'    => 300,       // Cache TTL in seconds (default: 5 min)
    'offline_grace'=> 259200    // Offline grace in seconds (default: 72h)
]);

// First call: fetches from API and caches the result
$result = $client->verify(['license_key' => 'XXXX-YYYY-ZZZZ-AAAA']);

// Subsequent calls within TTL: served from in-memory cache
$result = $client->verify(['license_key' => 'XXXX-YYYY-ZZZZ-AAAA']);

// During outage within grace period: stale cache returned
// After grace expires: OfflineLicenseException thrown
```

---

## API Reference

### Core Methods

| Method | Description |
|--------|-------------|
| `activate(array $payload)` | Activate on a device |
| `verify(array $payload)` | Verify license (cached) |
| `deactivate(array $payload)` | Deactivate from a device |
| `recordUsage(array $payload)` | Track usage metrics |
| `getHardwareId()` | Get server hostname ID |

### Entitlements

```php
if ($client->hasFeature($verification, 'ai_features')) {
    enableAI();
}

$limit = $client->getEntitlement($verification, 'max_users');
echo "User limit: $limit";
```

### Floating Licenses (Leases)

```php
$lease = $client->checkoutLicense([
    'license_key' => 'XXXX-XXXX',
    'duration_seconds' => 3600,
    'requester_id' => 'worker-' . getmypid(),
    'requester_type' => 'worker'
]);
echo "Lease: " . $lease['lease_key'] . "\n";

$client->checkinLicense($lease['lease_key']);
$status = $client->getLeaseStatus($lease['lease_key']);
```

### Credits

```php
$result = $client->consumeCredits([
    'amount' => 100,
    'description' => 'AI tokens'
]);
echo "Remaining: " . $result['remaining'];

$balance = $client->getCreditsBalance();
```

### Release Management

```php
$update = $client->checkForUpdates('prod_123', 'v1.0.0', 'stable');

if ($update) {
    $download = $client->downloadArtifact([
        'license_key' => 'XXXX-XXXX',
        'release_id' => $update['id'],
        'platform' => 'linux',
        'architecture' => 'x64'
    ]);
    echo "Download: " . $download['url'];
}
```

### Offline Licensing

```php
$licenseContent = file_get_contents('license.lic');
$license = $client->verifyOfflineLicense($licenseContent, 'ORG_PUBLIC_KEY_HEX');
echo "Valid until: " . $license['valid_until'];
```

### Heartbeat

```php
$client->startHeartbeat('XXXX-XXXX', 60); // interval in seconds
$client->stopHeartbeat();
```

---

## Error Handling

```php
use LicenseFlow\RateLimitException;
use LicenseFlow\InvalidLicenseException;

try {
    $client->activate([...]);
} catch (RateLimitException $e) {
    echo "Rate limit exceeded\n";
} catch (InvalidLicenseException $e) {
    echo "Invalid license\n";
} catch (\Exception $e) {
    echo "Error: " . $e->getMessage();
}
```

## Features

- **PSR-4 Compliant** — Standard PHP autoloading
- **Guzzle HTTP** — Battle-tested HTTP client
- **In-memory Caching** — `EntitlementCache` with configurable TTL and environment isolation
- **Offline Grace Period** — Continue operating up to 72h without connectivity
- **Ed25519** — Cryptographic offline license verification

## License

MIT

## Links

- 📖 [Documentation](https://docs.licenseflow.dev)
- 🐛 [Issues](https://github.com/LicenseFlow/sdk-php/issues)
- 🏠 [Homepage](https://licenseflow.dev)
