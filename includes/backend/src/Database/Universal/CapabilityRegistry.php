<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

/**
 * Dynamic Server Capability Registry.
 *
 * Holds verified database capabilities, detected currencies, character slot
 * limits, and binary item format metadata for the active runtime schema.
 */
final class CapabilityRegistry
{
    /** @var self|null */
    private static ?self $activeInstance = null;

    /** @var array<string, bool> */
    private array $flags;

    /** @var array<string, array{supported: bool, status: string, reason: string}> */
    private array $operations;

    /** @var array<string, mixed> */
    private array $metadata;

    /** An authoritative registry is the sole capability authority for its owner. */
    private bool $authoritative = false;

    /**
     * @param array<string, mixed> $detectedOutput Output from CapabilityDetector::detect()
     */
    public function __construct(array $detectedOutput = [])
    {
        $this->authoritative = ($detectedOutput['authoritative'] ?? false) === true;
        $this->flags = [];
        foreach (($detectedOutput['flags'] ?? []) as $key => $val) {
            if (is_string($key)) {
                $this->flags[$key] = (bool)$val;
            }
        }
        $this->operations = [];
        foreach (($detectedOutput['operations'] ?? []) as $opKey => $opVal) {
            if (is_string($opKey) && is_array($opVal)) {
                $this->operations[$opKey] = [
                    'supported' => (bool)($opVal['supported'] ?? false),
                    'status' => (string)($opVal['status'] ?? 'unsupported'),
                    'reason' => (string)($opVal['reason'] ?? ''),
                ];
            }
        }
        $this->metadata = [
            'character_slots_count' => (int)($detectedOutput['character_slots_count'] ?? 5),
            'item_format' => is_array($detectedOutput['item_format'] ?? null) ? $detectedOutput['item_format'] : ['item_bytes' => 16, 'codec_family' => 'extended_16byte'],
            'storage_readiness' => is_array($detectedOutput['storage_readiness'] ?? null) ? $detectedOutput['storage_readiness'] : [],
            'commerce_readiness' => is_array($detectedOutput['commerce_readiness'] ?? null) ? $detectedOutput['commerce_readiness'] : [],
            'serial_allocator' => is_array($detectedOutput['serial_allocator'] ?? null) ? $detectedOutput['serial_allocator'] : [],
            'transaction_safety' => is_array($detectedOutput['transaction_safety'] ?? null) ? $detectedOutput['transaction_safety'] : [],
            'currencies' => is_array($detectedOutput['currencies'] ?? null) ? array_values($detectedOutput['currencies']) : [],
            'events' => is_array($detectedOutput['events'] ?? null) ? array_values($detectedOutput['events']) : [],
            'offline_systems' => is_array($detectedOutput['offline_systems'] ?? null) ? array_values($detectedOutput['offline_systems']) : [],
        ];
    }

    public static function setActive(?self $instance): void
    {
        self::$activeInstance = $instance;
    }

    public static function active(): ?self
    {
        return self::$activeInstance;
    }

    /**
     * An authoritative registry owns its capability decisions completely.
     *
     * The activated draft uses this so that an undeclared capability is not
     * supported, instead of inheriting an ambient constant or the global
     * registry default. It never changes the persisted registry payload.
     */
    public function isAuthoritative(): bool
    {
        return $this->authoritative;
    }

    public function hasFlag(string $capability): bool
    {
        return array_key_exists($capability, $this->flags);
    }

    public function has(string $capability, bool $default = false): bool
    {
        return $this->supports($capability, $default);
    }

    public function supports(string $capability, bool $default = true): bool
    {
        if (array_key_exists($capability, $this->flags)) {
            return $this->flags[$capability];
        }
        if (array_key_exists($capability, $this->operations)) {
            return $this->operations[$capability]['supported'];
        }
        return $default;
    }

    public function hasOperation(string $operation): bool
    {
        return array_key_exists($operation, $this->operations);
    }

    public function supportsOperation(string $operation, bool $default = false): bool
    {
        if (array_key_exists($operation, $this->operations)) {
            return $this->operations[$operation]['supported'];
        }
        return $default;
    }

    /**
     * @return array{supported: bool, status: string, reason: string}
     */
    public function operationStatus(string $operation): array
    {
        return $this->operations[$operation] ?? [
            'supported' => false,
            'status' => 'unsupported',
            'reason' => 'Operation "' . $operation . '" has not been verified for this profile.',
        ];
    }

    /**
     * @return array<string, array{supported: bool, status: string, reason: string}>
     */
    public function operations(): array
    {
        return $this->operations;
    }

    /**
     * @return array<string, mixed>
     */
    public function storageReadiness(?string $domain = null): array
    {
        $all = $this->metadata['storage_readiness'] ?? [];
        if ($domain !== null) {
            return is_array($all[$domain] ?? null) ? $all[$domain] : [];
        }
        return $all;
    }

    /**
     * @return array<string, mixed>
     */
    public function commerceReadiness(?string $module = null): array
    {
        $all = $this->metadata['commerce_readiness'] ?? [];
        if ($module !== null) {
            return is_array($all['modules'][$module] ?? null) ? $all['modules'][$module] : [];
        }
        return $all;
    }

    /**
     * @return array<string, mixed>
     */
    public function serialAllocator(): array
    {
        return $this->metadata['serial_allocator'] ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function transactionSafety(): array
    {
        return $this->metadata['transaction_safety'] ?? [];
    }

    /**
     * @return array<string, bool>
     */
    public function flags(): array
    {
        return $this->flags;
    }

    public function characterSlotsCount(): int
    {
        // The activated draft owns the character slot count through its
        // published limits, so a reported count and the published limit cannot
        // disagree. A draft that declares no slot limit keeps the discovered
        // count, exactly as the item format keeps its inference.
        if (\WebEngine\Backend\Game\PublishedAuthority::isDraft()) {
            $published = \WebEngine\Backend\Game\PublishedAuthority::limits();
            if (isset($published['character_slots']) && is_int($published['character_slots']) && $published['character_slots'] > 0) {
                return $published['character_slots'];
            }
        }
        return (int)($this->metadata['character_slots_count'] ?? 5);
    }

    /**
     * @return array<string, mixed>
     */
    public function itemFormat(): array
    {
        // An activated draft owns the item codec and width through its
        // reviewed commerce contract. The discovery inference and the measured
        // column sizes stay evidence, so a legacy installation is unchanged and
        // the persisted registry payload never changes.
        if (\WebEngine\Backend\Game\PublishedAuthority::isDraft()) {
            $published = \WebEngine\Backend\Game\PublishedAuthority::itemFormat();
            if ($published === null) return $this->metadata['item_format'];
            return array_merge($this->metadata['item_format'], $published);
        }
        return $this->metadata['item_format'];
    }

    /**
     * @return array<int, string>
     */
    public function currencies(): array
    {
        return $this->metadata['currencies'];
    }

    public function supportsCurrency(string $code): bool
    {
        return in_array(strtolower($code), array_map('strtolower', $this->currencies()), true);
    }

    /**
     * @return array<int, string>
     */
    public function events(): array
    {
        return $this->metadata['events'];
    }

    public function toArray(): array
    {
        return [
            'flags' => $this->flags,
            'operations' => $this->operations,
            'storage_readiness' => $this->storageReadiness(),
            'commerce_readiness' => $this->commerceReadiness(),
            'serial_allocator' => $this->serialAllocator(),
            'transaction_safety' => $this->transactionSafety(),
            // The envelope reports the discovered evidence. The effective slot
            // count may follow an activated draft, and that runtime decision
            // never rewrites the evidence the cache keeps.
            'character_slots_count' => (int)($this->metadata['character_slots_count'] ?? 5),
            // The envelope reports the discovered evidence. The effective item
            // format may follow an activated draft, and that runtime decision
            // never rewrites the evidence the cache keeps.
            'item_format' => $this->metadata['item_format'],
            'currencies' => $this->currencies(),
            'events' => $this->events(),
            'offline_systems' => $this->metadata['offline_systems'] ?? [],
        ];
    }
}

