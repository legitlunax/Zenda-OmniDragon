<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\GensReadApproval;
use WebEngine\Backend\Game\PublishedAuthority;

/**
 * High-level coordinator for the Universal Database Compatibility Architecture.
 *
 * Orchestrates schema discovery, semantic mapping, dynamic capability detection,
 * schema fingerprint caching, drift detection, and UniversalDataAccess provisioning.
 *
 * @author Gonzalo Ciocca <gonzalo.ciocca@hotmail.com>
 */
final class UniversalDatabaseManager
{
    private ConnectionProvider $connections;
    private Repository $config;
    private DiscoveryEngine $discovery;
    private SemanticMapper $mapper;
    private CapabilityDetector $detector;
    private SchemaCache $cache;
    private AdapterRegistry $adapters;
    private ?UniversalDataAccess $dataAccess = null;
    private ?GensReadApproval $gensApproval = null;

    public function __construct(
        ConnectionProvider $connections,
        Repository $config,
        string $cachePath,
        ?DiscoveryEngine $discovery = null,
        ?SemanticMapper $mapper = null,
        ?CapabilityDetector $detector = null,
        ?SchemaCache $cache = null,
        ?AdapterRegistry $adapters = null
    ) {
        $this->connections = $connections;
        $this->config = $config;
        $this->discovery = $discovery ?? new DiscoveryEngine();
        $this->mapper = $mapper ?? new SemanticMapper();
        $this->detector = $detector ?? new CapabilityDetector();
        $this->cache = $cache ?? new SchemaCache($cachePath);
        $this->adapters = $adapters ?? new AdapterRegistry();
    }

    public function discovery(): DiscoveryEngine
    {
        return $this->discovery;
    }

    public function mapper(): SemanticMapper
    {
        return $this->mapper;
    }

    public function detector(): CapabilityDetector
    {
        return $this->detector;
    }

    public function cache(): SchemaCache
    {
        return $this->cache;
    }

    public function adapters(): AdapterRegistry
    {
        return $this->adapters;
    }

    /**
     * Attach the approved Gens relationship evidence of the active draft.
     *
     * The approval is supplied explicitly by an authorized operator. The
     * manager never collects evidence, never approves a read and never
     * inherits an ambient authorization, and a legacy installation keeps the
     * SDK it always had.
     */
    public function withGensReadApproval(GensReadApproval $approval): self
    {
        $this->gensApproval = $approval;
        // A provisioned SDK was built without the approval, so it is rebuilt
        // instead of being served with evidence it never received.
        $this->dataAccess = null;
        return $this;
    }

    /**
     * Load cached universal schema state into runtime without hitting sys.* views.
     */
    public function bootFromCache(bool $exportConstants = true): ?CapabilityRegistry
    {
        $cached = $this->cache->read(null, $this->authority());
        if ($cached !== null && !$this->isCacheMatchingConfiguredDatabase($cached)) {
            $this->cache->invalidate();
            try {
                $synced = $this->sync();
                if ($exportConstants && isset($synced['mapping']['constants'])) {
                    $this->exportRuntimeConstants($synced['mapping'], true);
                }
                return $synced['registry'] ?? null;
            } catch (\Throwable $e) {
                return null;
            }
        }
        if ($cached === null) {
            if ($this->cache->authorityMismatch($this->authority())) {
                // The evidence belongs to another contract, so it is not
                // served. A fresh scan binds it to the contract in force.
                try {
                    $synced = $this->sync();
                    if ($exportConstants && isset($synced['mapping']['constants'])) {
                        $this->exportRuntimeConstants($synced['mapping'], true);
                    }
                    return $synced['registry'] ?? null;
                } catch (\Throwable $e) {
                    return null;
                }
            }
            return null;
        }
        $registry = new CapabilityRegistry($cached['capabilities']);
        CapabilityRegistry::setActive($registry);
        $this->dataAccess = $this->createDataAccess($cached['mapping'], $registry);
        if ($exportConstants && isset($cached['mapping']['constants'])) {
            $this->exportRuntimeConstants($cached['mapping'], true);
        }
        return $registry;
    }

    /**
     * Export discovered semantic mapping to legacy runtime constants (_TBL_*, _CLMN_*).
     *
     * Only defines constants that are not already defined, or returns the array of definitions.
     *
     * @param array<string, mixed>|null $mapping
     * @param bool $defineInRuntime Whether to execute define() for each constant
     * @return array<string, string>
     */
    public function exportRuntimeConstants(?array $mapping = null, bool $defineInRuntime = true): array
    {
        $map = $mapping ?? ($this->cache->read()['mapping'] ?? []);
        $constants = $map['constants'] ?? [];
        if (!is_array($constants)) {
            return [];
        }
        // An activated draft owns the mapping constants it publishes, so the
        // discovery must not define a mapping the draft has not reviewed. The
        // discovery mapping stays available as evidence in the cache.
        if (PublishedAuthority::isDraft()) {
            return [];
        }

        if ($defineInRuntime) {
            foreach ($constants as $name => $val) {
                if (is_string($name) && is_string($val) && !defined($name)) {
                    define($name, $val);
                }
            }
        }
        return $constants;
    }

    /**
     * Inspect connected databases (or metadata arrays), map structures semantically,
     * detect capabilities, and optionally persist the validated registry to cache.
     *
     * @param ConnectionProvider|callable|array<string, mixed>|null $source
     * @param array<string, string> $manualOverrides
     * @param bool $persistCache
     * @return array<string, mixed>
     */
    public function inspect($source = null, array $manualOverrides = [], bool $persistCache = false): array
    {
        $target = $source ?? $this->connections;
        if (is_array($target)) {
            $catalog = isset($target['fingerprint'], $target['connections'])
                ? $target
                : $this->discovery->fromMetadata($target);
        } else {
            $catalog = $this->discovery->discover($target);
        }

        $manualOverrides = $this->effectiveOverrides($manualOverrides);

        $mapping = $this->mapper->map($catalog, $manualOverrides);
        $capabilities = $this->detector->detect($mapping, $catalog);
        $registry = new CapabilityRegistry($capabilities);

        if ($persistCache) {
            if ($mapping['ready']) {
                $this->cache->write((string)$catalog['fingerprint'], $mapping, $capabilities, $manualOverrides, $this->authority());
            } else {
                // A failed rescan must not leave the previous ready schema available.
                $this->cache->invalidate();
            }
            CapabilityRegistry::setActive($registry);
            $this->dataAccess = $this->createDataAccess($mapping, $registry);
        }

        return [
            'fingerprint' => $catalog['fingerprint'],
            'shared_database' => $catalog['shared_database'] ?? false,
            'ready' => $mapping['ready'],
            'confidence' => $mapping['confidence'],
            'adapter_family' => $mapping['adapter_family'],
            'catalog' => $catalog,
            'mapping' => $mapping,
            'capabilities' => $capabilities,
            'registry' => $registry,
            'ambiguities' => $mapping['ambiguities'],
            'warnings' => $mapping['warnings'],
        ];
    }

    /**
     * Check live schema fingerprint against cache; if drifted or uncached, re-inspect and update.
     *
     * @param ConnectionProvider|callable|array<string, mixed>|null $source
     * @param array<string, string> $manualOverrides
     * @return array<string, mixed>
     */
    public function sync($source = null, array $manualOverrides = []): array
    {
        $target = $source ?? $this->connections;
        if (is_array($target)) {
            $catalog = isset($target['fingerprint'], $target['connections'])
                ? $target
                : $this->discovery->fromMetadata($target);
        } else {
            $catalog = $this->discovery->discover($target);
        }

        $fingerprint = (string)($catalog['fingerprint'] ?? '');
        $manualOverrides = $this->effectiveOverrides($manualOverrides);
        $cached = $this->cache->read($fingerprint, $this->authority());
        $cachedOverrides = $cached['manual_overrides'] ?? [];
        if (is_array($cachedOverrides)) {
            ksort($cachedOverrides);
        }
        if ($cached !== null && $cachedOverrides === $manualOverrides) {
            $registry = new CapabilityRegistry($cached['capabilities']);
            CapabilityRegistry::setActive($registry);
            $this->dataAccess = $this->createDataAccess($cached['mapping'], $registry);
            return [
                'fingerprint' => $fingerprint,
                'drifted' => false,
                'from_cache' => true,
                'ready' => $cached['mapping']['ready'] ?? true,
                'confidence' => $cached['mapping']['confidence'] ?? 100.0,
                'adapter_family' => $cached['mapping']['adapter_family'] ?? 'xteam',
                'catalog' => $catalog,
                'mapping' => $cached['mapping'],
                'capabilities' => $cached['capabilities'],
                'registry' => $registry,
                'ambiguities' => $cached['mapping']['ambiguities'] ?? [],
                'warnings' => $cached['mapping']['warnings'] ?? [],
            ];
        }

        $hadPreviousCache = $this->cache->read() !== null;
        $report = $this->inspect($catalog, $manualOverrides, true);
        $report['drifted'] = $hadPreviousCache;
        $report['from_cache'] = false;
        return $report;
    }

    /** Resolve the same effective configuration for inspection and cache reuse. */
    private function effectiveOverrides(array $manualOverrides): array
    {
        if (empty($manualOverrides)) {
            $storedWeb = $this->config->json('webengine', []);
            $savedOverrides = $storedWeb['universal_database']['manual_overrides'] ?? [];
            if (is_array($savedOverrides)) {
                $manualOverrides = $savedOverrides;
            }
        }
        ksort($manualOverrides);
        return $manualOverrides;
    }

    /**
     * The capability registry of the last scan, without scanning again.
     *
     * A consumer that only needs the published evidence - a measured geometry,
     * a confirmed item format - must not trigger a live scan to get it, and
     * must never see evidence that belongs to another database. This reads the
     * schema cache for the authority in force and returns nothing when there is
     * no cache, or when the cache belongs to another authority.
     */
    public function cachedRegistry(): ?CapabilityRegistry
    {
        try {
            $cached = $this->cache->read(null, $this->authority());
        } catch (\Throwable $error) {
            return null;
        }
        if (!is_array($cached) || !is_array($cached['capabilities'] ?? null)) {
            return null;
        }
        return new CapabilityRegistry($cached['capabilities']);
    }

    /**
     * Obtain the schema-agnostic UniversalDataAccess instance.
     */
    public function dataAccess(): UniversalDataAccess
    {
        if ($this->dataAccess !== null) {
            return $this->dataAccess;
        }
        $cached = $this->cache->read(null, $this->authority());
        if ($cached !== null && !$this->isCacheMatchingConfiguredDatabase($cached)) {
            $this->cache->invalidate();
            try {
                $this->sync();
                if ($this->dataAccess !== null) {
                    return $this->dataAccess;
                }
            } catch (\Throwable $e) {}
            $cached = $this->cache->read();
        }
        if ($cached === null && $this->cache->authorityMismatch($this->authority())) {
            // The evidence belongs to another contract, so it is not served.
            // A fresh scan binds it to the contract in force; a scan that is
            // impossible leaves the runtime without discovery evidence rather
            // than with evidence that belongs to another contract.
            try {
                $this->sync();
                if ($this->dataAccess !== null) {
                    return $this->dataAccess;
                }
            } catch (\Throwable $e) {}
            $cached = $this->cache->read(null, $this->authority());
        }
        if ($cached !== null) {
            $registry = new CapabilityRegistry($cached['capabilities']);
            CapabilityRegistry::setActive($registry);
            return $this->dataAccess = $this->createDataAccess($cached['mapping'], $registry);
        }
        return $this->dataAccess = $this->createDataAccess([], new CapabilityRegistry());
    }

    private function isCacheMatchingConfiguredDatabase(array $cached): bool
    {
        if (basename($this->cache->path()) !== 'universal-schema.cache.json') {
            return true;
        }
        $web = $this->config->json('webengine', []);
        $configuredGameDb = trim((string)($web['SQL_DB_NAME'] ?? ''));
        if ($configuredGameDb === '') {
            return true;
        }
        $cachedCharDb = trim((string)($cached['mapping']['domains']['character']['database'] ?? ''));
        if ($cachedCharDb !== '' && strcasecmp($configuredGameDb, $cachedCharDb) !== 0) {
            return false;
        }
        return true;
    }

    /** The contract the cached evidence must belong to. */
    private function authority(): string
    {
        return AutoDraftRuntime::cacheAuthority($this->config);
    }

    private function createDataAccess(array $mapping, CapabilityRegistry $registry): UniversalDataAccess
    {
        $web = $this->config->json('webengine', []);
        $policy = $web['universal_database']['sdk_policy'] ?? [];
        if (!is_array($policy)) throw new \DomainException('SDK mutation policy must be a configuration object.');
        return new UniversalDataAccess($this->connections, $mapping, $registry, $this->adapters, $policy, $this->gensApproval);
    }
}

