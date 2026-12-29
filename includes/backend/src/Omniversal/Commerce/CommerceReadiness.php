<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal\Commerce;

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Omniversal\Storage\PublishedContainerGeometry;

/**
 * What the deployment still needs before every commerce surface can serve.
 *
 * The operator reaches a working Webshop, Item Market and Workshop through a
 * sequence of steps spread over two pages, and a step that fails is a step the
 * operator has to diagnose alone. This is the one place that says what is
 * still missing and where to go for it.
 *
 * Every answer here is the platform's own: the activated draft owns the
 * configuration, the capability registry owns the measurement, and the trusted
 * registries own the reviewed approvals. Nothing is inferred, and a fact the
 * checklist cannot see is reported as "review", never as "ready".
 *
 * The checklist reads configuration only. It never opens a database, so it
 * never probes the deployment and never fails because the database is down.
 * The two facts that live in the deployment database - the live item serial
 * allocator and the active item catalogue - are reported as the review they
 * are, with the page that proves them.
 */
final class CommerceReadiness
{
    /** The deployment needs nothing more here. */
    public const READY = 'ready';

    /** Something is missing and the operator can do it. */
    public const NEEDED = 'needed';

    /** Something has to be looked at before the deployment can serve. */
    public const REVIEW = 'review';

    /** The containers the checklist compares the contract against the measurement. */
    private const CONTAINERS = ['character', 'warehouse', 'ext_warehouse'];

    /** The names the operator meets, in the order the operator meets them. */
    private const LABELS = [
        'character' => 'Character inventory',
        'warehouse' => 'Account warehouse',
        'ext_warehouse' => 'Additional vaults',
    ];

    private Repository $configuration;

    private ?CapabilityRegistry $registry;

    public function __construct(Repository $configuration, ?CapabilityRegistry $registry = null)
    {
        $this->configuration = $configuration;
        $this->registry = $registry;
    }

    /**
     * The checklist, in the order the operator meets it.
     *
     * @return array<int,array{key:string,state:string,label:string,detail:string,action:string}>
     */
    public function inspect(): array
    {
        $rows = [];
        $authority = $this->authority();

        // 1. The draft.
        if ($authority['state'] === 'missing') {
            $rows[] = $this->row('draft', self::NEEDED, 'Universal draft',
                'No universal draft is activated, so nothing can configure commerce.',
                'Server Modes -> Universal website draft -> AutoConfigure universal draft, then check and activate.');
            return $rows;
        }
        if ($authority['state'] === 'invalid') {
            $rows[] = $this->row('draft', self::NEEDED, 'Universal draft',
                'The activated draft does not validate against this deployment, so no contract can be trusted.',
                'Server Modes -> Universal website draft -> check the draft and activate it again.');
            return $rows;
        }
        $rows[] = $this->row('draft', self::READY, 'Universal draft',
            'The activated draft owns the commerce configuration.', '');

        $contract = $authority['contract'];
        $commerce = is_array($contract['commerce'] ?? null) ? $contract['commerce'] : null;

        // 2. The contract.
        if ($commerce === null) {
            $rows[] = $this->row('contract', self::NEEDED, 'Commerce contract',
                'The activated draft carries no commerce contract, so the Webshop, the Item Market and the Workshop cannot resolve one.',
                'Server Modes -> Universal website draft -> AutoConfigure universal draft with the commerce switches.');
            return $rows;
        }
        $rows[] = $this->row('contract', self::READY, 'Commerce contract',
            'The activated draft carries a reviewed commerce contract.', '');

        // 3. The mode.
        $rows[] = $this->modeRow($contract);

        // 4. The enable switch.
        $enabled = (bool)($commerce['enabled'] ?? false);
        $rows[] = $this->row('enabled', $enabled ? self::READY : self::NEEDED, 'Commerce enabled',
            $enabled
                ? 'The Webshop, the Item Market, the Workshop and the warehouse surfaces are open.'
                : 'Commerce is switched off, so every commerce surface stays closed.',
            $enabled ? '' : 'OmniDragon SDK page -> Commerce mode and switches -> tick Enable commerce.');

        // 5. The subsystems.
        $rows[] = $this->subsystemsRow($commerce);

        // 6. The geometry, against the measurement.
        foreach ($this->geometryRows($commerce) as $row) {
            $rows[] = $row;
        }

        // 7. The item serial allocator.
        $rows[] = $this->serialRow($commerce, $contract);

        // 8. The offline-account proof.
        $rows[] = $this->offlineRow($commerce);

        // 9. The item catalogue.
        $rows[] = $this->catalogueRow();

        return $rows;
    }

    /**
     * Whether the configuration has no gap.
     *
     * A line that waits for a confirmation - the live allocator, the active
     * catalogue - is not a gap: it is a fact the operator confirms once. A line
     * that is "needed" is a gap the operator can close.
     */
    public function complete(): bool
    {
        foreach ($this->inspect() as $row) {
            if ($row['state'] === self::NEEDED) {
                return false;
            }
        }
        return true;
    }

    /**
     * How many lines are ready, and how many still need the operator.
     *
     * @return array{ready:int,needed:int,review:int,total:int}
     */
    public function summary(): array
    {
        $summary = ['ready' => 0, 'needed' => 0, 'review' => 0, 'total' => 0];
        foreach ($this->inspect() as $row) {
            ++$summary['total'];
            if (isset($summary[$row['state']])) {
                ++$summary[$row['state']];
            }
        }
        return $summary;
    }

    /**
     * The mode the contract carries.
     *
     * A contract that declares no mode is in safe mode: the default is the
     * strict one, never the other way round. A contract that declares an
     * unknown mode is refused rather than read as one of the two.
     *
     * @param array<string,mixed> $contract
     * @return array{key:string,state:string,label:string,detail:string,action:string}
     */
    private function modeRow(array $contract): array
    {
        try {
            $mode = CommerceMode::resolve($contract);
        } catch (\Throwable $error) {
            return $this->row('mode', self::REVIEW, 'Commerce mode',
                'The contract declares a mode the platform does not recognise, so it is read as neither safe nor unsafe.',
                'OmniDragon SDK page -> Commerce mode and switches -> apply safe or unsafe mode again.');
        }
        if ($mode === CommerceMode::UNSAFE) {
            $evidence = CommerceMode::evidence($contract);
            return $this->row('mode', self::READY, 'Commerce mode',
                'Unsafe mode: the item format and the item serial allocator are accepted on the owner statement.'
                    . ($evidence !== '' ? ' Stated: ' . $evidence : ''),
                '');
        }
        return $this->row('mode', self::READY, 'Commerce mode',
            'Safe mode: every approval has to be proven.', '');
    }

    /**
     * The commerce subsystems the owner switched on.
     *
     * @param array<string,mixed> $commerce
     * @return array{key:string,state:string,label:string,detail:string,action:string}
     */
    private function subsystemsRow(array $commerce): array
    {
        $subsystems = is_array($commerce['subsystems'] ?? null) ? $commerce['subsystems'] : [];
        $storage = !empty($subsystems['storage']);
        $economy = !empty($subsystems['economy']);
        $recipes = !empty($subsystems['recipes']);
        $complete = $storage && $economy && $recipes;
        return $this->row('subsystems', $complete ? self::READY : self::NEEDED, 'Commerce subsystems',
            'Storage: ' . ($storage ? 'on' : 'off') . '. Economy: ' . ($economy ? 'on' : 'off')
                . '. Workshop recipes: ' . ($recipes ? 'on' : 'off') . '.',
            $complete ? '' : 'OmniDragon SDK page -> Commerce mode and switches -> tick the storage, economy and recipe switches.');
    }

    /**
     * The geometry of every container, against the measurement.
     *
     * One table set has one geometry. The contract states what the container
     * looked like when it was reviewed; the authority publishes what the
     * deployment measures now. A container the authority never measured
     * publishes no geometry, and that is reported as a review instead of as a
     * mismatch.
     *
     * @param array<string,mixed> $commerce
     * @return array<int,array{key:string,state:string,label:string,detail:string,action:string}>
     */
    private function geometryRows(array $commerce): array
    {
        $rows = [];
        $mappings = is_array($commerce['mappings'] ?? null) ? $commerce['mappings'] : [];
        foreach (self::CONTAINERS as $entity) {
            $label = self::LABELS[$entity];
            $published = PublishedContainerGeometry::resolve($this->registry, $entity);
            $map = is_array($mappings[$entity] ?? null) ? $mappings[$entity] : [];
            $disabled = $entity === 'ext_warehouse' && isset($map['enabled']) && !$map['enabled'];
            if ($published === null) {
                $rows[] = $this->row('geometry.' . $entity, self::REVIEW, $label,
                    'The deployment published no measured geometry for this container, so the contract cannot be confirmed against it.'
                        . ($disabled ? ' The contract also switches the additional vaults off.' : ''),
                    'Server Modes -> re-scan the universal schema cache, so the deployment is measured again.');
                continue;
            }
            $declared = (int)($map['slots'] ?? 0);
            $width = (int)($map['width'] ?? 0);
            $height = (int)($map['height'] ?? 0);
            $agrees = $declared === $published['slots'] && $width === $published['width'] && $height === $published['height'];
            $detail = $agrees
                ? $published['slots'] . ' cells of ' . $published['item_bytes'] . ' bytes, as the deployment measures it.'
                : 'The contract describes ' . $declared . ' cells of ' . $width . 'x' . $height . ', but the deployment measures '
                    . $published['slots'] . ' cells of ' . $published['width'] . 'x' . $published['height'] . '.';
            if ($disabled) {
                $detail .= ' The contract also switches the additional vaults off, so the second vault cannot be reached.';
            }
            $rows[] = $this->row('geometry.' . $entity, $agrees ? self::READY : self::NEEDED, $label, $detail,
                $agrees ? '' : 'Server Modes -> Universal website draft -> AutoConfigure universal draft, so the contract carries the measured geometry.');
        }
        return $rows;
    }

    /**
     * The item serial allocator.
     *
     * The platform refuses to infer this approval. In safe mode the live
     * procedure has to be proved against the trusted registry, which the
     * database check does; the checklist states that instead of pretending to
     * know it. In unsafe mode the owner accepted it, and the checklist says so.
     *
     * @param array<string,mixed> $commerce
     * @param array<string,mixed> $contract
     * @return array{key:string,state:string,label:string,detail:string,action:string}
     */
    private function serialRow(array $commerce, array $contract): array
    {
        // The runtime serves the approvals the mode carries, so the checklist
        // reads the same effective settings the runtime would serve.
        $effective = CommerceMode::apply($commerce, $contract);
        if (!empty($effective['allow_unreviewed_serial_allocator'])) {
            return $this->row('serial', self::READY, 'Item serial generator',
                'The allocator is accepted on the owner statement, so items can carry a serial.', '');
        }
        $serial = is_array($commerce['serial'] ?? null) ? $commerce['serial'] : null;
        if ($serial === null || (string)($serial['procedure'] ?? '') === '') {
            return $this->row('serial', self::NEEDED, 'Item serial generator',
                'The contract names no item serial procedure, so no item can carry a serial.',
                'Server Modes -> Universal website draft -> AutoConfigure universal draft, so the contract names the procedure of this deployment.');
        }
        return $this->row('serial', self::REVIEW, 'Item serial generator',
            'The contract names ' . (string)$serial['procedure'] . '. The live procedure has to be proved against the trusted registry before it can mint a serial.',
            'OmniDragon SDK page -> Check database -> review the item serial allocator.');
    }

    /**
     * The offline-account proof.
     *
     * A mapped activity flag that the deployment leaves empty proves nothing,
     * and an account that is not proven offline keeps every write refused. The
     * checklist names the mapped flags, because that is what the operator has
     * to look at.
     *
     * @param array<string,mixed> $commerce
     * @return array{key:string,state:string,label:string,detail:string,action:string}
     */
    private function offlineRow(array $commerce): array
    {
        $activity = is_array($commerce['offline_activity'] ?? null) ? $commerce['offline_activity'] : [];
        $flags = [];
        foreach ($activity as $entry) {
            if (!is_array($entry) || (string)($entry['active_column'] ?? '') === '') {
                continue;
            }
            $flags[] = (string)$entry['table'] . '.' . (string)$entry['active_column'];
        }
        if (!$flags) {
            return $this->row('offline', self::READY, 'Offline-account proof',
                'No offline-activity table maps an activity flag, so no write can be refused by a flag that could not be read.', '');
        }
        return $this->row('offline', self::REVIEW, 'Offline-account proof',
            count($flags) . ' offline-activity table(s) map an activity flag (' . implode(', ', $flags) . '). A flag that is empty proves nothing, so the write is refused.',
            'Server Modes -> Universal website draft -> review the offline_activity mapping: map a column the deployment fills in, or remove that table.');
    }

    /**
     * The item catalogue.
     *
     * The catalogue lives in the deployment database, so the checklist cannot
     * see it. It states the one thing the operator has to confirm, and where.
     *
     * @return array{key:string,state:string,label:string,detail:string,action:string}
     */
    private function catalogueRow(): array
    {
        return $this->row('catalogue', self::REVIEW, 'Item catalogue',
            'The catalogue lives in the deployment database, so the checklist cannot read it. The storefront has nothing to sell until a version is active.',
            'Commerce -> Item catalogue -> import or activate a catalogue version.');
    }

    /**
     * The activated draft, and whether it can be trusted.
     *
     * @return array{state:string,contract:array<string,mixed>}
     */
    private function authority(): array
    {
        $stored = $this->configuration->json('webengine', []);
        $stored = is_array($stored) ? $stored : [];
        $active = $stored['game_autodraft']['active'] ?? null;
        if (!is_array($active) || $active === []) {
            return ['state' => 'missing', 'contract' => []];
        }
        try {
            $runtime = new AutoDraftRuntime($this->configuration);
            $contract = $runtime->active();
        } catch (\Throwable $error) {
            // An active draft that does not validate is reported as a review,
            // never as a configuration that can be trusted.
            return ['state' => 'invalid', 'contract' => []];
        }
        return ['state' => 'active', 'contract' => is_array($contract) ? $contract : []];
    }

    /**
     * @return array{key:string,state:string,label:string,detail:string,action:string}
     */
    private function row(string $key, string $state, string $label, string $detail, string $action): array
    {
        return ['key' => $key, 'state' => $state, 'label' => $label, 'detail' => $detail, 'action' => $action];
    }
}
