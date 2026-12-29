<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

/**
 * Universal Schema Fingerprint & Drift-Aware Cache.
 *
 * Stores discovered semantic mappings and server capabilities so normal
 * website requests never need to scan sys.* catalog views, while automatically
 * detecting schema drift and invalidating stale mappings when the database
 * structure changes.
 */
final class SchemaCache
{
    private string $filePath;
    private ?array $memoryCache = null;

    public function __construct(string $cacheDirOrFile)
    {
        $normalized = rtrim($cacheDirOrFile, '/\\');
        if (substr($normalized, -5) === '.json') {
            $this->filePath = $normalized;
        } else {
            $this->filePath = $normalized . '/universal-schema.cache.json';
        }
    }

    public function path(): string
    {
        return $this->filePath;
    }

    /**
     * Read cached universal schema state. If $expectedFingerprint is provided and
     * differs from the stored fingerprint, drift is detected and null is returned.
     *
     * The expected authority is the contract the evidence was produced under.
     * Evidence produced for another contract is not served for this one, so a
     * cache that belongs to a superseded draft cannot answer a read as if it
     * were current.
     *
     * @param string|null $expectedFingerprint
     * @param string|null $expectedAuthority
     * @return array<string, mixed>|null
     */
    public function read(?string $expectedFingerprint = null, ?string $expectedAuthority = null): ?array
    {
        $data = $this->memoryCache;
        if ($data === null) {
            if (!is_file($this->filePath)) {
                return null;
            }
            $raw = @file_get_contents($this->filePath);
            if (!is_string($raw) || $raw === '') {
                return null;
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded) || empty($decoded['fingerprint']) || !is_array($decoded['mapping'] ?? null) || !is_array($decoded['capabilities'] ?? null)) {
                return null;
            }
            $data = $this->memoryCache = $decoded;
        }

        if ($expectedFingerprint !== null && $expectedFingerprint !== '' && !hash_equals((string)$data['fingerprint'], $expectedFingerprint)) {
            return null;
        }

        if ($expectedAuthority !== null && (string)($data['authority'] ?? '') !== $expectedAuthority) {
            return null;
        }

        return $data;
    }

    /**
     * Whether the cached evidence was produced under another authority.
     *
     * A cache that does not exist at all is not a mismatch: there is simply
     * no evidence, which every reader already handles.
     */
    public function authorityMismatch(string $authority): bool
    {
        $data = $this->read();
        if ($data === null) return false;
        return (string)($data['authority'] ?? '') !== $authority;
    }

    /**
     * Check whether the live/supplied schema fingerprint differs from the cached snapshot.
     */
    public function hasDrift(string $currentFingerprint): bool
    {
        $cached = $this->read();
        if ($cached === null) {
            return true;
        }
        return !hash_equals((string)$cached['fingerprint'], $currentFingerprint);
    }

    /**
     * Store validated universal schema mapping and capabilities atomically.
     *
     * @param string $fingerprint
     * @param array<string, mixed> $mapping
     * @param array<string, mixed> $capabilities
     * @param array<string, string> $manualOverrides
     * @param string $authority The contract the evidence was produced under.
     * @return array<string, mixed>
     */
    public function write(string $fingerprint, array $mapping, array $capabilities, array $manualOverrides = [], string $authority = ''): array
    {
        $payload = [
            'version' => 1,
            'fingerprint' => $fingerprint,
            // The authority the evidence was produced under. An envelope
            // written before this field existed belongs to no contract, which
            // is the legacy profile.
            'authority' => $authority,
            'updated_at' => gmdate('c'),
            'manual_overrides' => $manualOverrides,
            'mapping' => $mapping,
            'capabilities' => $capabilities,
        ];

        $dir = dirname($this->filePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $tmpFile = $this->filePath . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmpFile, $encoded, LOCK_EX) !== false) {
            if (!@rename($tmpFile, $this->filePath)) {
                @copy($tmpFile, $this->filePath);
                @unlink($tmpFile);
            }
        }
        $this->memoryCache = $payload;
        return $payload;
    }

    /**
     * Invalidate and remove cached schema state.
     */
    public function invalidate(): void
    {
        $this->memoryCache = null;
        if (is_file($this->filePath)) {
            @unlink($this->filePath);
        }
    }
}

