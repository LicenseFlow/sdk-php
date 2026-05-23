<?php
require __DIR__ . '/../../vendor/autoload.php';
use LicenseFlow\Client;

foreach (['LICENSEFLOW_API_URL','LICENSEFLOW_API_KEY','LICENSE_KEY','REVOKED_LICENSE_KEY'] as $k) {
    if (!getenv($k)) { fwrite(STDERR, "Missing $k\n"); exit(2); }
}
$c = new Client(getenv('LICENSEFLOW_API_URL'), getenv('LICENSEFLOW_API_KEY'));
$lk = getenv('LICENSE_KEY'); $rk = getenv('REVOKED_LICENSE_KEY');

$c->activate($lk, 'ci-php');
if (!$c->verify($lk)->valid) { fwrite(STDERR, "active must verify\n"); exit(1); }
if ($c->verify($rk)->valid) { fwrite(STDERR, "revoked must not verify\n"); exit(1); }
$c->deactivate($lk);
echo "PHP SDK E2E ✓\n";