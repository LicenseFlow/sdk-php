<?php
/**
 * Phase 5 SDK Methods - PHP Implementation
 * Add these methods to the LicenseFlow\Client class
 */

namespace LicenseFlow;

class Client {
    // ... existing methods ...
    
    /**
     * Phase 5: Check if license has a feature enabled
     *
     * @param array $verification Response from verify() method
     * @param string $featureCode Feature code to check
     * @return bool True if feature is enabled
     */
    public function hasFeature(array $verification, string $featureCode): bool {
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
    public function getEntitlement(array $verification, string $featureCode) {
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
        $response = $this->client->get('/functions/v1/release-management/latest', [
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
        $response = $this->client->post('/functions/v1/artifact-download', [
            'json' => [
                'license_key' => $licenseKey,
                'release_id' => $releaseId,
                'artifact_id' => $artifactId,
                'platform' => $platform,
                'architecture' => $architecture
            ]
        ]);
        
        return json_decode($response->getBody(), true);
    }
    
    /**
     * Phase 5: Verify offline license signature
     *
     * @param string $licenseFile JSON string of .lic file contents
     * @param string $publicKey Organization's Ed25519 public key (hex)
     * @return array Verified license data
     * @throws \Exception If signature invalid or license expired
     */
    public function verifyOfflineLicense(string $licenseFile, string $publicKey): array {
        $data = json_decode($licenseFile, true);
        
        if (!isset($data['license']) || !isset($data['signature'])) {
            throw new \Exception('Invalid offline license format');
        }
        
        // Use sodium for Ed25519 verification (requires PHP 7.2+)
        $message = json_encode($data['license'], JSON_UNESCAPED_SLASHES);
        $signature = base64_decode($data['signature']);
        $pubKeyBinary = hex2bin($publicKey);
        
        // Verify signature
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
}

// Dependencies to add to composer.json:
// ext-sodium (built-in PHP 7.2+)
