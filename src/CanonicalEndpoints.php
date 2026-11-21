<?php

namespace LicenseFlow;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Canonical REST paths (SDK v2.3+). The api.licenseflow.dev gateway serves
 * both these and the legacy /functions/v1/<name> paths indefinitely.
 */
final class CanonicalEndpoints
{
    public const PATHS = [
        'verify-license' => '/v1/licenses/verify',
        'activate-license' => '/v1/licenses/activate',
        'deactivate-license' => '/v1/licenses/deactivate',
        'checkout-license' => '/v1/licenses/checkout',
        'checkin-license' => '/v1/licenses/checkin',
        'lease-status' => '/v1/licenses/lease-status',
        'generate-offline-license' => '/v1/licenses/offline',
        'record-usage' => '/v1/usage/record',
        'resolve-entitlements' => '/v1/entitlements/resolve',
        'check-entitlement' => '/v1/entitlements/check',
        'authorize' => '/v1/access/authorize',
        'mcp-gateway' => '/v1/mcp-gateway',
    ];

    /** Canonical path for a legacy gateway request, or null. */
    public static function canonicalPath(string $host, string $path): ?string
    {
        if ($host !== 'api.licenseflow.dev') {
            return null;
        }
        $i = strpos($path, '/functions/v1/');
        if ($i === false) {
            return null;
        }
        $name = substr($path, $i + strlen('/functions/v1/'));
        return self::PATHS[$name] ?? null;
    }

    /** Guzzle middleware: try canonical path, fall back once on a gateway 404. */
    public static function middleware(): callable
    {
        return static function (callable $handler): callable {
            return static function (RequestInterface $request, array $options) use ($handler) {
                $uri = $request->getUri();
                $target = self::canonicalPath($uri->getHost(), $uri->getPath());
                if ($target === null) {
                    return $handler($request, $options);
                }
                $body = (string) $request->getBody();
                $canonical = $request->withUri($uri->withPath($target));
                return $handler($canonical, $options)->then(
                    static function (ResponseInterface $res) use ($handler, $request, $options, $body) {
                        if ($res->getStatusCode() === 404 && !$res->hasHeader('X-LicenseFlow-Route')) {
                            return $handler($request->withBody(\GuzzleHttp\Psr7\Utils::streamFor($body)), $options);
                        }
                        return $res;
                    }
                );
            };
        };
    }
}
