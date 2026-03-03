# LicenseFlow PHP SDK

**Stop Building Licensing Infrastructure. Start Shipping Software.**

The official PHP SDK for LicenseFlow. Protect your intellectual property, enforce entitlements, and manage software distribution with enterprise-grade security.

## Installation

```bash
composer require licenseflow/php-sdk
```

## Quick Start

```php
<?php

require 'vendor/autoload.php';

use LicenseFlow\Client;
use LicenseFlow\RateLimitException;

$client = new Client([
    'base_url' => 'https://your-project.supabase.co',
    'api_key' => 'lf_live_xxxxxxxxxxxx', // Generated from the SaaS platform
    'jwt_secret' => 'your-jwt-secret'
]);

try {
    // 1. Activate License
    $activation = $client->activate([
        'license_key' => 'XXXX-YYYY-ZZZZ-AAAA',
        'device_name' => 'Web Server 01'
    ]);
    echo "Activated: " . ($activation['success'] ? 'Yes' : 'No') . "\n";

    // 2. Verify License (Uses internal memory cache)
    $verification = $client->verify([
        'license_key' => 'XXXX-YYYY-ZZZZ-AAAA'
    ]);
    echo "Valid: " . ($verification['valid'] ? 'Yes' : 'No') . "\n";

} catch (RateLimitException $e) {
    echo "Rate limit exceeded\n";
} catch (\Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
```

## Features

- **Hardware ID**: Automatic server-side identification.
- **In-memory Caching**: Efficient verification with TTL support.
- **PSR-4 Compliant**: Standard PHP autoloading.
- **Offline Proofs**: Validate JWT signatures without network.

## Phase 5: Entitlements

Check access to specific features:

```php
// Check boolean feature
if ($client->hasFeature($verification, 'ai_features')) {
    enableAI();
}

// Get specific entitlement value
$limit = $client->getEntitlement($verification, 'max_users');
echo "User limit: " . $limit;
```

## Phase 5: Release Management

Check for updates and download artifacts:

```php
// Check for updates
$update = $client->checkForUpdates('prod_123', 'v1.0.0', 'stable');

if ($update) {
    echo "New version available: " . $update['version'] . "\n";
    
    // Get download link
    $download = $client->downloadArtifact([
        'license_key' => 'LF-KEY-123',
        'release_id' => $update['id'],
        'platform' => 'windows',
        'architecture' => 'x64'
    ]);
    
    echo "Download URL: " . $download['url'];
}
```

## Phase 5: Offline Licensing

Verify a license file without internet access:

```php
$licenseContent = file_get_contents('license.lic');
$publicKey = 'YOUR_ORG_PUBLIC_KEY_HEX';

try {
    $license = $client->verifyOfflineLicense($licenseContent, $publicKey);
    echo "Offline license valid!\n";
} catch (Exception $e) {
    echo "Invalid license: " . $e->getMessage();
}
```
