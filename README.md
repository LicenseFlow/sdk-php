# # licenseflow-php

Official PHP SDK for LicenseFlow.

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
