<?php
require __DIR__ . '/../src/AuditLog.php';
use LicenseFlow\AuditLog;
function check($condition, $message) { if (!$condition) throw new RuntimeException($message); }
check(AuditLog::mask('LF-SECRET-9A2C') === '****-9A2C', 'License must be masked');
check(AuditLog::mask('tiny') === '****', 'Short keys must be fully masked');
$dir = sys_get_temp_dir() . '/lf-php-' . bin2hex(random_bytes(8));
putenv('LICENSEFLOW_AUDIT_DIR=' . $dir);
// Exercise the actual writer without a network or provider dependency.
$write = new ReflectionMethod(AuditLog::class, 'write');
$write->setAccessible(true);
$write->invoke(null, 'verify', 'LF-SECRET-9A2C', 200, microtime(true), 'request-123');
$files = glob($dir . '/licenseflow-audit-*.txt');
check(count($files) === 1, 'Expected one daily file');
$line = file_get_contents($files[0]);
check(strpos($line, 'SECRET') === false, 'Full license must not be written');
check(strpos($line, 'request_id=request-123') !== false, 'Request correlation missing');
$old = $dir . '/licenseflow-audit-2000-01-01.txt'; file_put_contents($old, 'old'); touch($old, 1);
$write->invoke(null, 'verify', null, 0, microtime(true), '-');
check(!is_file($old), 'Expired activity file must be deleted');
foreach (glob($dir . '/*') as $file) unlink($file);
unlink($dir . '/.audit.lock'); rmdir($dir);
echo "PHP activity-file tests passed\n";