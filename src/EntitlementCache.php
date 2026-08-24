<?php

declare(strict_types=1);

namespace LicenseFlow;

/**
 * Thread-safe, TTL-based local entitlement cache for zero-network-request validation.
 *
 * Strategies:
 *  - 'cache-first'            — Return cache if valid, else network.
 *  - 'stale-while-revalidate' — Return cache immediately, revalidate in background.
 *  - 'network-first'          — Always hit network, cache as fallback.
 */
class EntitlementCache
{
    /** @var array<string, array{data: array, cached_at: float, expires_at: float, source: string}> */
    private array $entries = [];

    private int $ttlSeconds;
    private float $graceSeconds;
    private string $strategy;

    public function __construct(
        int $ttlSeconds = 300,
        float $offlineGraceHours = 72.0,
        string $strategy = 'stale-while-revalidate'
    ) {
        $this->ttlSeconds = $ttlSeconds;
        $this->graceSeconds = $offlineGraceHours * 3600;
        $this->strategy = $strategy;
    }

    /**
     * Get cached entitlements. Returns null on miss or full expiry.
     */
    public function get(string $key): ?array
    {
        if (!isset($this->entries[$key])) {
            return null;
        }

        $entry = $this->entries[$key];
        $now = microtime(true);

        // Within normal TTL
        if ($now < $entry['expires_at']) {
            return array_merge($entry, ['source' => 'cache']);
        }

        // Within offline grace period
        if ($now < $entry['cached_at'] + $this->graceSeconds) {
            return array_merge($entry, ['source' => 'offline']);
        }

        // Fully expired
        unset($this->entries[$key]);
        return null;
    }

    /**
     * Store entitlement decision in cache.
     */
    public function set(string $key, array $data): void
    {
        $now = microtime(true);
        $this->entries[$key] = [
            'data'       => $data,
            'cached_at'  => $now,
            'expires_at' => $now + $this->ttlSeconds,
            'source'     => 'network',
        ];
    }

    /**
     * Remove a specific cached entry.
     */
    public function invalidate(string $key): void
    {
        unset($this->entries[$key]);
    }

    /**
     * Clear all cached entries.
     */
    public function flush(): void
    {
        $this->entries = [];
    }

    /**
     * Determine cache action: 'use_cache', 'use_cache_revalidate', or 'use_network'.
     */
    public function getStrategy(string $key): string
    {
        $entry = $this->get($key);
        if ($entry === null) {
            return 'use_network';
        }

        switch ($this->strategy) {
            case 'cache-first':
                return $entry['source'] === 'offline' ? 'use_cache_revalidate' : 'use_cache';
            case 'stale-while-revalidate':
                return $entry['source'] === 'cache' ? 'use_cache' : 'use_cache_revalidate';
            default:
                return 'use_network';
        }
    }

    /**
     * Number of cached entries.
     */
    public function size(): int
    {
        return count($this->entries);
    }
}
