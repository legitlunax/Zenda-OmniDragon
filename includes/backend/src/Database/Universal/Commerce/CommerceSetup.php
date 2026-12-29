<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce;

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;

/** SDK deployment operations. Snapshot is connection-free; explicit checks read catalog metadata only. */
final class CommerceSetup
{
    private Repository $configuration;
    private $connectionFactory;
    private array $serialContracts;
    private $capabilityRegistry;

    public function __construct(Repository $configuration, ?callable $connectionFactory = null, array $serialContracts = [], ?callable $capabilityRegistry = null)
    {
        $this->configuration = $configuration;
        $this->connectionFactory = $connectionFactory;
        $this->serialContracts = $serialContracts;
        $this->capabilityRegistry = $capabilityRegistry;
    }

    /**
     * The authority that measured this deployment, when it published a
     * measurement. A candidate carries that geometry instead of the profile
     * geometry, because one table set has one geometry.
     */
    private function capabilityRegistry(): ?\WebEngine\Backend\Database\Universal\CapabilityRegistry
    {
        if ($this->capabilityRegistry === null) return null;
        $registry = ($this->capabilityRegistry)();
        return $registry instanceof \WebEngine\Backend\Database\Universal\CapabilityRegistry ? $registry : null;
    }

    private function candidate(string $revision): array
    {
        $runtime = new AutoDraftRuntime($this->configuration);
        if (!hash_equals($runtime->revision(), $revision)) throw new \DomainException('Configuration changed. Reload before inspecting commerce.');
        $contract = $this->configuration->json('webengine')['game_autodraft']['draft'] ?? null;
        if (!is_array($contract)) throw new \DomainException('Create a universal draft before configuring commerce.');
        return CommerceGatewayFactory::fromContract($contract, $this->configuration->legacy());
    }

    private function connection(): Contracts\SqlConnectionInterface
    {
        if ($this->connectionFactory === null) throw new \LogicException('Commerce diagnostics mechanism is unavailable.');
        $connection = ($this->connectionFactory)();
        if (!$connection instanceof Contracts\SqlConnectionInterface) throw new \LogicException('Commerce diagnostics connection has an invalid contract.');
        return $connection;
    }

    /** Unsaved migration candidate: explicit saved settings, draft identifiers, no approval inference. */
    public function prepare(string $revision): array
    {
        $runtime = new AutoDraftRuntime($this->configuration);
        if (!hash_equals($runtime->revision(), $revision)) throw new \DomainException('Configuration changed. Reload before preparing commerce.');
        $contract = $this->configuration->json('webengine')['game_autodraft']['draft'] ?? null;
        if (!is_array($contract)) throw new \DomainException('Create a universal draft before preparing commerce.');
        AutoDraftRuntime::validate($contract);
        if (!hash_equals($contract['target'], AutoDraftRuntime::target($this->configuration->legacy()))) throw new \DomainException('The universal draft targets another deployment.');
        try {
            $connection = $this->connection();
            // No Bootstrap, profile defaults or active-contract fallback. A missing
            // saved seed is not a refusal: the deployment itself is the source,
            // and the platform's own detection proposes the contract for review.
            $settings = $contract['commerce'] ?? (new Persistence\SettingsRepository($connection))->read('commerce.settings');
            $source = 'the reviewed draft';
            if (!is_array($settings) || $settings === []) {
                $settings = $this->configuration->json('commerce-core', []);
                $source = 'the saved commerce settings';
            }
            if (!is_array($settings) || $settings === []) {
                $detected = (new Diagnostics\SchemaAutoDetector($connection, $this->serialContracts))->detect();
                $settings = is_array($detected['settings'] ?? null) ? $detected['settings'] : [];
                $source = 'the deployment detection';
            }
            if (!is_array($settings) || $settings === []) throw new \DomainException('The deployment could not be detected and no reviewed commerce settings exist. Review the commerce mappings in the universal draft.');
            $settings = CommerceCandidate::fromDraft($contract, $settings, $this->configuration->legacy(), true, $this->capabilityRegistry());
            $validation = (new Diagnostics\DatabaseCompatibilityValidator($connection, $this->serialContracts))->validate($settings);
        } catch (\DomainException $error) { throw $error; }
        catch (\Throwable $error) { throw new \DomainException('SDK commerce candidate preparation is unavailable. No configuration was changed.', 0, $error); }
        if (!hash_equals($runtime->revision(), $revision)) throw new \DomainException('Configuration changed during preparation. Reload and retry.');
        return ['revision'=>$revision, 'scope'=>'candidate', 'commerce'=>$settings, 'validation'=>$validation,
            'complete'=>!empty($validation['compatible']) && !empty($validation['ok']), 'saved'=>false,
            'active_changed'=>false, 'approved'=>false, 'source'=>$source,
            'message'=>'Unsaved commerce candidate prepared from '.$source.' and universal draft identifiers. Review the JSON and diagnostics before staging. Format and serial approval were not inferred.'];
    }

    /** Explicit catalog inspection; does not execute the allocator or mutate SQL. */
    public function diagnose(string $revision): array
    {
        $settings = $this->candidate($revision);
        try { $report = (new Diagnostics\DatabaseCompatibilityValidator($this->connection(), $this->serialContracts))->validate($settings); }
        catch (\Throwable $error) { throw new \DomainException('SDK commerce diagnostics could not complete. Check database access and retry. No configuration was changed.', 0, $error); }
        return ['revision'=>$revision, 'scope'=>'staged', 'validation'=>$report, 'active_changed'=>false, 'saved'=>false];
    }

    /** One click checks and stages the reviewed candidate; activation remains explicit. */
    public function oneClick(string $revision): array
    {
        $report = $this->diagnose($revision);
        if (empty($report['validation']['compatible']) || empty($report['validation']['ok'])) {
            return $report + ['complete'=>false, 'message'=>'Setup needs attention. No configuration was changed.'];
        }
        $settings = $this->candidate($revision);
        $settings['subsystems'] = array_fill_keys(array_keys($settings['subsystems'] ?? []), false);
        $contract = $this->stage($settings, $revision);
        return array_replace($report, ['complete'=>true, 'saved'=>true, 'contract'=>$contract,
            'message'=>'SDK setup checked and staged an inactive commerce contract. Review and explicitly activate the universal draft.']);
    }

    /** Generates review evidence only. Unknown fingerprints never become trusted through a click. */
    public function serialContract(string $revision): array
    {
        $settings = $this->candidate($revision);
        try { $review = (new Diagnostics\SchemaDiagnosticService($this->connection(), $settings))->reviewSerialAllocator($this->serialContracts); }
        catch (\Throwable $error) { throw new \DomainException('SDK item serial inspection is unavailable. No contract or procedure was changed.', 0, $error); }
        return ['revision'=>$revision, 'scope'=>'staged', 'serial_review'=>$review,
            'saved'=>false, 'active_changed'=>false, 'approved'=>false,
            'message'=>!empty($review['ok']) ? 'The serial allocator matches an existing reviewed contract. Other write gates still apply.'
                : 'Serial contract prepared for review only. Unknown or missing allocators remain unverified; no SQL procedure or trusted registry was changed.'];
    }

    public function snapshot(): array
    {
        $runtime = new AutoDraftRuntime($this->configuration);
        $revision = $runtime->revision();
        $stored = $this->configuration->json('webengine');
        $active = $stored['game_autodraft']['active'] ?? null;
        $draft = $stored['game_autodraft']['draft'] ?? null;
        return [
            'revision'=>$revision,
            'draft_authority'=>$runtime->enabled(),
            'active'=>$this->status($active),
            'draft'=>$this->status($draft),
            'commerce'=>is_array($draft['commerce'] ?? null) ? $draft['commerce'] : [],
            'database_checked'=>false,
            'write_ready'=>false,
        ];
    }

    private function status($contract): string
    {
        if ($contract === null) return 'absent';
        if (!is_array($contract)) return 'invalid';
        try {
            AutoDraftRuntime::validate($contract);
            if (!hash_equals($contract['target'], AutoDraftRuntime::target($this->configuration->legacy()))) return 'invalid';
            if (!is_array($contract['commerce'] ?? null)) return 'missing';
            CommerceGatewayFactory::fromContract($contract, $this->configuration->legacy());
            return 'configured';
        } catch (\DomainException $error) { return 'invalid'; }
    }

    /** Explicit reviewed JSON, not inferred defaults or a legacy runtime override. */
    public function stage(array $commerce, string $revision): array
    {
        $runtime = new AutoDraftRuntime($this->configuration);
        if (!hash_equals($runtime->revision(), $revision)) throw new \DomainException('Configuration changed. Reload before staging commerce.');
        $contract = $this->configuration->json('webengine')['game_autodraft']['draft'] ?? null;
        if (!is_array($contract)) throw new \DomainException('Create a universal draft before staging commerce.');
        $commerce['enabled'] = false;
        $contract['commerce'] = $commerce;
        // Validate completeness, target, connection roles, format and shared mappings before persistence.
        $contract['commerce'] = CommerceGatewayFactory::fromContract($contract, $this->configuration->legacy());
        $runtime->stage($contract, $revision);
        return $contract;
    }
}