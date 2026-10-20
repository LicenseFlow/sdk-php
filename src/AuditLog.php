<?php
namespace LicenseFlow;

/** Opt-in best-effort activity files; no payload, URL query, or error text is written. */
final class AuditLog
{
    public static function mask(?string $key): string
    {
        return !$key ? '-' : (strlen($key) <= 4 ? '****' : '****-' . substr($key, -4));
    }
    private static function safe(string $value): string
    {
        return substr(preg_replace('/[^A-Za-z0-9._-]/', '_', $value), 0, 120);
    }
    public static function middleware(): callable
    {
        return static function (callable $handler): callable {
            return static function ($request, array $options) use ($handler) {
                if (!in_array(strtolower(getenv('LICENSEFLOW_AUDIT_LOG') ?: ''), ['1', 'true', 'yes'], true)) return $handler($request, $options);
                $start = microtime(true);
                $path = preg_replace('#^/(functions/)?v1/#', '', $request->getUri()->getPath());
                $action = explode('/', $path)[0];
                $body = json_decode((string) $request->getBody(), true) ?: [];
                $key = $body['license_key'] ?? $body['licenseKey'] ?? null;
                return $handler($request, $options)->then(
                    static function ($response) use ($start, $action, $key) {
                        self::write($action, $key, $response->getStatusCode(), $start, $response->getHeaderLine('x-request-id'));
                        return $response;
                    },
                    static function ($error) use ($start, $action, $key) {
                        $response = $error instanceof \GuzzleHttp\Exception\RequestException ? $error->getResponse() : null;
                        self::write($action, $key, $response ? $response->getStatusCode() : 0, $start, $response ? $response->getHeaderLine('x-request-id') : '-');
                        return \GuzzleHttp\Promise\Create::rejectionFor($error);
                    }
                );
            };
        };
    }
    private static function write(string $action, ?string $key, int $status, float $start, string $rid): void
    {
        try {
            $dir = getenv('LICENSEFLOW_AUDIT_DIR') ?: (PHP_OS_FAMILY === 'Windows' ? (getenv('LOCALAPPDATA') ?: '.') . '/LicenseFlow/logs' : (getenv('HOME') ?: '.') . '/.licenseflow/logs');
            if (!is_dir($dir) && !@mkdir($dir, 0700, true)) return;
            // Serialize rotation and retention across PHP workers.
            $lock = @fopen($dir . '/.audit.lock', 'c');
            if (!$lock) return;
            try {
                if (!flock($lock, LOCK_EX)) return;
                $stem = $dir . '/licenseflow-audit-' . gmdate('Y-m-d');
                $file = $stem . '.txt';
                for ($i = 1; is_file($file) && filesize($file) >= 10 * 1024 * 1024; $i++) $file = $stem . '.' . $i . '.txt';
                $line = gmdate('Y-m-d\TH:i:s') . '.000Z | actor=app | action=' . self::safe($action) . ' | license=' . self::mask($key) . ' | result=' . ($status >= 200 && $status < 400 ? 'ok' : 'error') . ' | status=' . ($status ?: '-') . ' | duration_ms=' . (int)((microtime(true) - $start) * 1000) . ' | request_id=' . self::safe($rid ?: '-') . "\n";
                @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
                @chmod($file, 0600);
                foreach (glob($dir . '/licenseflow-audit-*.txt') ?: [] as $old) if (filemtime($old) < time() - 14 * 86400) @unlink($old);
            } finally { flock($lock, LOCK_UN); fclose($lock); }
        } catch (\Throwable $ignored) { /* Never break the host application. */ }
    }
}