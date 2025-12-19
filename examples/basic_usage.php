<?php

require_once __DIR__ . '/../vendor/autoload.php';

use LicenseFlow\Client;

$client = new Client([
    'base_url' => 'https://api.test',
    'api_key' => 'test-api-key'
]);

echo "--- LicenseFlow PHP Example ---\n";

// 1. Activate
echo "Activating license...\n";
$activation = $client->activate([
    'license_key' => 'DEMO-KEY',
    'device_name' => 'PHP-Server'
]);
print_r($activation);

// 2. Verify
echo "Verifying license...\n";
$verify = $client->verify(['license_key' => 'DEMO-KEY']);
echo "Is Valid: " . ($verify['valid'] ? 'Yes' : 'No') . "\n";

// 3. Deactivate
echo "Deactivating license...\n";
$deactivation = $client->deactivate(['license_key' => 'DEMO-KEY']);
print_r($deactivation);
