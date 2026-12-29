<?php
declare(strict_types=1);
namespace WebEngine\Backend\Game;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;
use WebEngine\Backend\Database\Universal\UniversalDataAccessInterface;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Http\Exception;
final class ReadService
{
    private UniversalDataAccessInterface $dataAccess;
    /** @var callable|null Fresh revision-checked SDK for each opt-in operation. */
    private $draftReadAccess = null;
    public function __construct(ConnectionProvider $connections, ?UniversalDataAccessInterface $dataAccess = null)
    {
        // Legacy constructors retain runtime-constant compatibility. Production
        // injects the manager-backed SDK, including reviewed discovery mappings.
        $this->dataAccess = $dataAccess ?? new UniversalDataAccess($connections);
    }
    /** Explicit opt-in composition; never falls back to manager discovery or profiles. */
    public static function fromActiveDraft(ConnectionProvider $connections, AutoDraftRuntime $runtime): self
    {
        $snapshot = $runtime->readSnapshot($connections);
        $contract = $snapshot['contract'];
        $projection = AutoDraftRuntime::readProjection($contract);
        if ($projection['version'] !== 1 || $projection['scope'] !== 'core_reads_only') {
            throw new \DomainException('Unsupported game read projection.');
        }
        // Keep this partial mapping private to this two-operation service. It is
        // not a general SDK/mutation registration and must not enter schema cache.
        // The activated draft is the sole capability authority here: a capability
        // it does not declare is not supported, and no ambient constant or global
        // registry is consulted for any decision.
        $capabilities = new CapabilityRegistry(['flags'=>$contract['capabilities'], 'authoritative'=>true]);
        $reader = new self($snapshot['connections'], new UniversalDataAccess($snapshot['connections'], $projection['mapping'], $capabilities));
        $identity = $projection['cache_identity']['key'];
        $reader->draftReadAccess = static function() use ($runtime, $connections, $identity, $projection, $capabilities): UniversalDataAccessInterface {
            $current = $runtime->readSnapshot($connections);
            $currentProjection = AutoDraftRuntime::readProjection($current['contract']);
            if (!hash_equals($identity, $currentProjection['cache_identity']['key'])) {
                throw new \DomainException('Active draft changed. Rebuild the game reader before reading.');
            }
            return new UniversalDataAccess($current['connections'], $projection['mapping'], $capabilities);
        };
        return $reader;
    }
    public function online(): int
    {
        try {
            $access = $this->draftReadAccess !== null ? ($this->draftReadAccess)() : $this->dataAccess;
            return $access->getOnlineCount();
        } catch (\Throwable $e) { throw new Exception(503, 'Game database is unavailable.', [], $e); }
    }
    public function characters(string $account): array
    {
        try {
            $access = $this->draftReadAccess !== null ? ($this->draftReadAccess)() : $this->dataAccess;
            return $access->getAccountCharacterSummaries($account);
        } catch (\Throwable $e) { throw new Exception(503, 'Character data is unavailable.', [], $e); }
    }
}
