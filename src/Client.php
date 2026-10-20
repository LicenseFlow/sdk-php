<?php

namespace LicenseFlow;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\RequestException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class Client
{
    /** @var \GuzzleHttp\Client */
    private $apiClient;

    /** @var string */
    private $apiKey;

    /** @var string|null */
    private $jwtSecret;

    /** @var array<string, mixed> */
    private $cache = [];

    public function __construct(array $config)
    {
        $this->apiKey = $config['api_key'];
        $this->jwtSecret = $config['jwt_secret'] ?? null;

        $stack = \GuzzleHttp\HandlerStack::create();
        // Innermost, so it sees raw responses before Guzzle's http_errors.
        $stack->unshift(CanonicalEndpoints::middleware(), 'licenseflow_canonical');
        $stack->unshift(AuditLog::middleware(), 'licenseflow_audit');

        $this->apiClient = new GuzzleClient([
            'handler' => $stack,
            'base_uri' => rtrim($config['base_url'], '/') . '/',
            'headers' => [
                'x-api-key' => $this->apiKey,
                'Authorization' => 'Bearer ' . $this->apiKey,
                'Content-Type' => 'application/json',
            ],
            'timeout' => $config['timeout'] ?? 10.0,
        ]);
    }

    public function getHardwareId()
    {
        // Simple hardware ID for PHP (often server-side, using hostname/instance ID)
        return gethostname();
    }

    public function activate(array $payload)
    {
        if (!isset($payload['device_id'])) {
            $payload['device_id'] = $this->getHardwareId();
        }

        try {
            $response = $this->apiClient->post('functions/v1/activate-license', [
                'json' => $payload
            ]);
            return json_decode($response->getBody(), true);
        } catch (\Exception $e) {
            throw $this->handleException($e);
        }
    }

    public function verify(array $payload)
    {
        if (!isset($payload['device_id'])) {
            $payload['device_id'] = $this->getHardwareId();
        }

        $licenseKey = $payload['license_key'];
        $deviceId = $payload['device_id'];
        $environmentId = $payload['environment_id'] ?? 'default';
        $cacheKey = "verify:{$licenseKey}:{$deviceId}:{$environmentId}";

        if (isset($this->cache[$cacheKey])) {
            return $this->cache[$cacheKey];
        }

        // Remap to camelCase field names expected by the verify-license backend
        $backendPayload = [
            'licenseKey' => $licenseKey,
            'deviceId' => $deviceId,
        ];
        if (isset($payload['environment_id'])) {
            $backendPayload['environmentId'] = $payload['environment_id'];
        }

        try {
            $response = $this->apiClient->post('functions/v1/verify-license', [
                'json' => $backendPayload
            ]);
            $data = json_decode($response->getBody(), true);

            if ($data['valid'] ?? false) {
                $this->cache[$cacheKey] = $data;
            }

            return $data;
        } catch (\Exception $e) {
            throw $this->handleException($e);
        }
    }

    public function recordUsage(array $payload)
    {
        try {
            $response = $this->apiClient->post('functions/v1/record-usage', [
                'json' => $payload
            ]);
            return array_merge(['success' => true], json_decode($response->getBody(), true));
        } catch (\Exception $e) {
            throw $this->handleException($e);
        }
    }

    public function deactivate(array $payload)
    {
        if (!isset($payload['device_id'])) {
            $payload['device_id'] = $this->getHardwareId();
        }

        try {
            $response = $this->apiClient->post('functions/v1/deactivate-license', [
                'json' => $payload
            ]);
            $this->cache = []; // Clear cache
            return json_decode($response->getBody(), true);
        } catch (\Exception $e) {
            throw $this->handleException($e);
        }
    }

    /**
     * Identity-based (keyless) entitlement resolution.
     *
     * Resolves everything an authenticated person is entitled to from their
     * email alone — licenses they own plus any seats assigned to them.
     *
     * @param string $email       Verified email address
     * @param string|null $productId     Optional product ID filter
     * @param string|null $environmentId Optional environment ID
     * @return array
     */
    public function resolveForIdentity(string $email, ?string $productId = null, ?string $environmentId = null): array
    {
        $cacheKey = "identity:{$email}:" . ($productId ?? 'all') . ':' . ($environmentId ?? 'default');
        if (isset($this->cache[$cacheKey])) {
            return $this->cache[$cacheKey];
        }

        $payload = ['email' => $email];
        if ($productId !== null) $payload['productId'] = $productId;
        if ($environmentId !== null) $payload['environmentId'] = $environmentId;

        try {
            $response = $this->apiClient->post('functions/v1/resolve-entitlements', [
                'json' => $payload
            ]);
            $data = json_decode($response->getBody(), true);

            if (!empty($data['resolved'])) {
                $this->cache[$cacheKey] = $data;
            }

            return $data;
        } catch (\Exception $e) {
            throw $this->handleException($e);
        }
    }

    /**
     * Phase 5: Check if license has a feature enabled
     *
     * @param array $verification Response from verify() method
     * @param string $featureCode Feature code to check
     * @return bool True if feature is enabled
     */
    public function hasFeature(array $verification, string $featureCode): bool
    {
        if (!($verification['valid'] ?? false) || !isset($verification['entitlements'])) {
            return false;
        }

        $ent = $verification['entitlements'][$featureCode] ?? null;
        if ($ent === null) {
            return false;
        }

        // Handle different value formats
        if (is_bool($ent)) {
            return $ent;
        }
        if (is_array($ent)) {
            return ($ent['enabled'] ?? false) === true || ($ent['value'] ?? false) === true;
        }
        return $ent === true;
    }

    /**
     * Phase 5: Get entitlement value
     *
     * @param array $verification Response from verify() method
     * @param string $featureCode Feature code to retrieve
     * @return mixed Entitlement value or null
     */
    public function getEntitlement(array $verification, string $featureCode)
    {
        if (!($verification['valid'] ?? false) || !isset($verification['entitlements'])) {
            return null;
        }
        return $verification['entitlements'][$featureCode] ?? null;
    }

    /**
     * Phase 5: Check for software updates
     *
     * @param string $currentVersion Current version (e.g., 'v1.0.0')
     * @param string $productId Product UUID
     * @param string $channel Release channel (default: 'stable')
     * @return array|null Update info or null if no update
     */
    public function checkForUpdates(
        string $currentVersion,
        string $productId,
        string $channel = 'stable'
    ): ?array {
        try {
            $response = $this->apiClient->get('functions/v1/release-management/latest', [
                'query' => [
                    'product_id' => $productId,
                    'channel' => $channel
                ]
            ]);

            $data = json_decode($response->getBody(), true);

            if (!$data || ($data['version'] ?? '') === $currentVersion) {
                return null;
            }

            return [
                'id' => $data['id'],
                'version' => $data['version'],
                'changelog' => $data['changelog'] ?? null,
                'published_at' => $data['published_at']
            ];
        } catch (\Exception $e) {
            // If 404, no release found
            return null;
        }
    }

    /**
     * Phase 5: Download artifact with license verification
     *
     * @param string $licenseKey License key for authorization
     * @param string|null $releaseId Release UUID
     * @param string|null $artifactId Artifact UUID
     * @param string|null $platform Platform name
     * @param string|null $architecture Architecture
     * @return array Download URL and metadata
     */
    public function downloadArtifact(
        string $licenseKey,
        ?string $releaseId = null,
        ?string $artifactId = null,
        ?string $platform = null,
        ?string $architecture = null
    ): array {
        try {
            $response = $this->apiClient->post('functions/v1/artifact-download', [
                'json' => [
                    'license_key' => $licenseKey,
                    'release_id' => $releaseId,
                    'artifact_id' => $artifactId,
                    'platform' => $platform,
                    'architecture' => $architecture
                ]
            ]);

            return json_decode($response->getBody(), true);
        } catch (\Exception $e) {
            throw $this->handleException($e);
        }
    }

    // ── Floating License Lease Methods ──

    /**
     * Acquire a temporary floating license lease
     */
    public function checkoutLicense(
        string $licenseKey,
        int $durationSeconds = 3600,
        ?string $requesterId = null,
        string $requesterType = 'sdk',
        ?array $metadata = null
    ): array {
        try {
            $response = $this->apiClient->post('functions/v1/checkout-license', [
                'json' => [
                    'license_key' => $licenseKey,
                    'duration_seconds' => $durationSeconds,
                    'requester_id' => $requesterId ?? $this->getHardwareId(),
                    'requester_type' => $requesterType,
                    'metadata' => $metadata,
                ]
            ]);
            return json_decode($response->getBody(), true);
        } catch (\Exception $e) {
            throw $this->handleException($e);
        }
    }

    /**
     * Release (check-in) a floating license lease
     */
    public function checkinLicense(string $leaseKey): array
    {
        try {
            $response = $this->apiClient->post('functions/v1/checkin-license', [
                'json' => ['lease_key' => $leaseKey]
            ]);
            return json_decode($response->getBody(), true);
        } catch (\Exception $e) {
            throw $this->handleException($e);
        }
    }

    /**
     * Get the status of a floating license lease
     */
    public function getLeaseStatus(string $leaseKey): array
    {
        try {
            $response = $this->apiClient->post('functions/v1/lease-status', [
                'json' => ['lease_key' => $leaseKey]
            ]);
            return json_decode($response->getBody(), true);
        } catch (\Exception $e) {
            throw $this->handleException($e);
        }
    }

    // ── Credits / Usage-Based Billing ──

    public function consumeCredits(int $amount, ?string $description = null, ?string $productId = null, string $currency = 'credits', ?string $referenceId = null, ?string $referenceType = null, ?array $metadata = null): array
    {
        $payload = ['amount' => $amount];
        if ($description) $payload['description'] = $description;
        if ($productId) $payload['product_id'] = $productId;
        if ($currency !== 'credits') $payload['currency'] = $currency;
        if ($referenceId) $payload['reference_id'] = $referenceId;
        if ($referenceType) $payload['reference_type'] = $referenceType;
        if ($metadata) $payload['metadata'] = $metadata;

        try {
            $response = $this->apiClient->post('functions/v1/consume-credits', ['json' => $payload]);
            return json_decode($response->getBody(), true);
        } catch (\Exception $e) {
            throw $this->handleException($e);
        }
    }

    public function getCreditsBalance(?string $productId = null, ?string $currency = null): array
    {
        $query = [];
        if ($productId) $query['product_id'] = $productId;
        if ($currency) $query['currency'] = $currency;

        try {
            $response = $this->apiClient->get('functions/v1/get-credit-balance', ['query' => $query]);
            return json_decode($response->getBody(), true);
        } catch (\Exception $e) {
            throw $this->handleException($e);
        }
    }

    // ── Entitlements Management ──

    public function listEntitlements(): array
    {
        try {
            $response = $this->apiClient->get('functions/v1/manage-entitlements');
            return json_decode($response->getBody(), true);
        } catch (\Exception $e) {
            throw $this->handleException($e);
        }
    }

    public function createEntitlement(string $code, string $name, string $dataType = 'boolean', ?string $description = null, ?array $metadata = null): array
    {
        $payload = ['code' => $code, 'name' => $name, 'data_type' => $dataType];
        if ($description) $payload['description'] = $description;
        if ($metadata) $payload['metadata'] = $metadata;

        try {
            $response = $this->apiClient->post('functions/v1/manage-entitlements', ['json' => $payload]);
            return json_decode($response->getBody(), true);
        } catch (\Exception $e) {
            throw $this->handleException($e);
        }
    }

    public function updateEntitlement(string $entitlementId, array $updates): array
    {
        try {
            $response = $this->apiClient->patch("functions/v1/manage-entitlements/{$entitlementId}", ['json' => $updates]);
            return json_decode($response->getBody(), true);
        } catch (\Exception $e) {
            throw $this->handleException($e);
        }
    }

    public function deleteEntitlement(string $entitlementId): array
    {
        try {
            $response = $this->apiClient->delete("functions/v1/manage-entitlements/{$entitlementId}");
            return json_decode($response->getBody(), true);
        } catch (\Exception $e) {
            throw $this->handleException($e);
        }
    }

    public function assignEntitlementToLicense(string $entitlementId, string $licenseId, array $value): array
    {
        try {
            $response = $this->apiClient->post("functions/v1/manage-entitlements/{$entitlementId}/assign-to-license", [
                'json' => ['license_id' => $licenseId, 'value' => $value]
            ]);
            return json_decode($response->getBody(), true);
        } catch (\Exception $e) {
            throw $this->handleException($e);
        }
    }

    public function assignEntitlementToPolicy(string $entitlementId, string $policyId, array $defaultValue): array
    {
        try {
            $response = $this->apiClient->post("functions/v1/manage-entitlements/{$entitlementId}/assign-to-policy", [
                'json' => ['policy_id' => $policyId, 'default_value' => $defaultValue]
            ]);
            return json_decode($response->getBody(), true);
        } catch (\Exception $e) {
            throw $this->handleException($e);
        }
    }

    // ── Heartbeat ──

    /**
     * Start a blocking heartbeat loop (use in a separate thread/process)
     */
    public function heartbeat(string $licenseKey, int $intervalSeconds = 60, int $maxBeats = 0): void
    {
        $count = 0;
        while ($maxBeats === 0 || $count < $maxBeats) {
            try {
                $this->verify(['license_key' => $licenseKey]);
            } catch (\Exception $e) {
                error_log('LicenseFlow heartbeat failed: ' . $e->getMessage());
            }
            sleep($intervalSeconds);
            $count++;
        }
    }

    /**
     * Phase 5: Verify offline license signature
     *
     * @param string $licenseFile JSON string of .lic file contents
     * @param string $publicKey Organization's Ed25519 public key (hex)
     * @return array Verified license data
     * @throws \Exception If signature invalid or license expired
     */
    public function verifyOfflineLicense(string $licenseFile, string $publicKey): array
    {
        $data = json_decode($licenseFile, true);

        if (!isset($data['license']) || !isset($data['signature'])) {
            throw new \Exception('Invalid offline license format');
        }

        // Use sodium for Ed25519 verification (requires PHP 7.2+)
        // Note: separators in JSON might be important for signature matching
        // In JS we used JSON.stringify(data.license)
        $message = json_encode($data['license'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $signature = base64_decode($data['signature']);
        $pubKeyBinary = hex2bin($publicKey);

        // Verify signature
        if (!function_exists('sodium_crypto_sign_verify_detached')) {
            throw new \Exception('PHP sodium extension is required for Ed25519 verification');
        }

        $isValid = sodium_crypto_sign_verify_detached($signature, $message, $pubKeyBinary);

        if (!$isValid) {
            throw new \Exception('Invalid offline license signature');
        }

        // Check expiration
        $validUntil = new \DateTime($data['license']['valid_until']);
        $now = new \DateTime();

        if ($validUntil < $now) {
            throw new \Exception('Offline license has expired');
        }

        return $data['license'];
    }

    public function validateProofOffline(string $proof, ?string $secret = null)
    {
        $key = $secret ?: $this->jwtSecret;
        if (!$key) {
            throw new Exception("JWT Secret is required for offline validation");
        }

        try {
            $decoded = JWT::decode($proof, new Key($key, 'HS256'));
            return [
                'valid' => true,
                'payload' => (array)$decoded
            ];
        } catch (\Exception $e) {
            return [
                'valid' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    private function handleException(\Exception $e)
    {
        if ($e instanceof RequestException && $e->hasResponse()) {
            $response = $e->getResponse();
            $status = $response->getStatusCode();
            $body = json_decode($response->getBody(), true);
            $message = $body['message'] ?? $body['error'] ?? $e->getMessage();

            if ($status === 429) {
                return new RateLimitException($message);
            }
            if ($status === 400 || $status === 404) {
                return new InvalidLicenseException($message);
            }
            return new \Exception($message, $status);
        }

        return new NetworkException($e->getMessage());
    }
}
