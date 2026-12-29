<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce;

use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Omniversal\Commerce\CommerceMode;
use WebEngine\Backend\Omniversal\Items\PublishedItemFormat;
use WebEngine\Backend\Omniversal\Storage\PublishedContainerGeometry;

/** Migration input is not authority: the draft owns shared identifiers and review stays explicit. */
final class CommerceCandidate
{
    /**
     * Binds a reviewed settings set to the draft's own identifiers.
     *
     * The draft owns the shared identifiers and the storage container names;
     * the settings carry the format approval, the geometry and the currency
     * vocabulary. When the settings carry no mapping for an entity, the
     * candidate is built from the draft over the profile geometry, so a
     * deployment that never configured the legacy commerce package can still
     * prepare one instead of refusing with an empty settings set.
     *
     * @param bool $resetApprovals False when the settings already carry the
     *   owner's reviewed approval evidence, which a migration must not discard.
     * @param CapabilityRegistry|null $registry The authority that measured the
     *   deployment. When it published a geometry, that geometry is the one the
     *   candidate carries, because one table set has one geometry.
     */
    public static function fromDraft(array $contract, array $settings, array $site, bool $resetApprovals = true, ?CapabilityRegistry $registry = null): array
    {
        $settings = self::bind($contract, $settings, $registry);
        $unsafe = CommerceMode::isUnsafe($contract);
        if (!is_array($settings['serial'] ?? null)) {
            if (!$unsafe) {
                throw new \DomainException('Commerce candidate requires the reviewed item serial evidence. Supply the complete reviewed commerce contract, including the item serial allocator review, in the universal draft.');
            }
            // Unsafe mode is the owner accepting an unreviewed allocator, so
            // the candidate may carry the native facts of the profile instead
            // of refusing to exist. The allocator is still not reviewed: the
            // mode says the owner accepts that risk.
            $preset = Presets::defaults(is_string($settings['profile'] ?? null) ? $settings['profile'] : 'kayito97k');
            if (is_array($preset['serial'] ?? null)) $settings['serial'] = $preset['serial'];
        }
        // The owner's business toggles are the owner's intent, not an approval:
        // a candidate keeps them, so activating the reviewed contract does not
        // silently close the commerce the owner enabled. The approvals below
        // are the opposite - a candidate never carries them.
        if ($resetApprovals) {
            $settings['format_verified'] = false;
            $settings['format_evidence'] = '';
            $settings['allow_unreviewed_serial_allocator'] = false;
            // These are refusal switches, not compatibility defaults or enabled behavior.
            $settings['subsystems'] = ['storage'=>false, 'economy'=>false, 'recipes'=>false];
        }
        // The mode is the owner's own approval, so it is applied after the
        // reset: a reset never quietly takes it away, and it never invents it.
        if ($unsafe) $settings = CommerceMode::apply($settings, $contract);
        $contract['commerce'] = $settings;
        // Completeness and codec/width checks occur before profile normalization can fill anything.
        return CommerceGatewayFactory::fromContract($contract, $site);
    }

    /**
     * A reviewable starting point for a draft that carries no commerce contract.
     *
     * The identifiers come from the draft, so the operator never has to guess
     * the table and column names the discovery found. The geometry comes from
     * the profile and every approval stays off.
     *
     * The serial section is deliberately absent: an allocator fingerprint is an
     * owner decision, so the existing validator refuses this template by name
     * until the operator supplies the reviewed serial evidence. It is a
     * starting point, never a contract the runtime could accept.
     *
     * @return array<string,mixed>
     */
    public static function template(array $contract, array $settings = [], ?CapabilityRegistry $registry = null): array
    {
        $settings = self::bind($contract, $settings, $registry);
        unset($settings['serial']);
        $settings['enabled'] = false;
        $settings['format_verified'] = false;
        $settings['format_evidence'] = '';
        $settings['allow_unreviewed_serial_allocator'] = false;
        $settings['subsystems'] = ['storage'=>false, 'economy'=>false, 'recipes'=>false];
        // Unsafe mode is the owner accepting the two unreviewed approvals, so
        // the template carries what the mode accepts. The serial section is
        // still the native facts of the profile, never a review.
        if (CommerceMode::isUnsafe($contract)) {
            $preset = Presets::defaults(is_string($settings['profile'] ?? null) ? $settings['profile'] : 'kayito97k');
            if (is_array($preset['serial'] ?? null)) $settings['serial'] = $preset['serial'];
            $settings = CommerceMode::apply($settings, $contract);
        }
        return $settings;
    }

    /**
     * Binds the reviewed settings to the draft's own identifiers.
     *
     * @return array<string,mixed> The settings with the draft's identifiers.
     */
    private static function bind(array $contract, array $settings, ?CapabilityRegistry $registry = null): array
    {
        AutoDraftRuntime::validate($contract);
        $groups = [];
        foreach ($contract['catalog'] as $group) $groups[$group['table']['key']] = $group;
        // The profile supplies the geometry of an entity the settings do not
        // describe. The identifiers always come from the draft.
        $explicitProfile = is_string($settings['profile'] ?? null) && trim($settings['profile']) !== '' ? $settings['profile'] : null;
        $profile = $explicitProfile ?? 'kayito97k';
        if ($explicitProfile === null && $registry !== null) {
            $measuredFormat = PublishedItemFormat::resolve($registry) ?? $registry->itemFormat();
            $measuredBytes = (int)($measuredFormat['item_bytes'] ?? 0);
            if ($measuredBytes === 16) {
                $profile = 'muemu';
            } elseif ($measuredBytes === 25) {
                $profile = 'mudevs';
            } elseif ($measuredBytes === 32) {
                $profile = 'custom';
            }
        }
        $preset = Presets::defaults($profile);
        $settings['profile'] = $profile;
        $settings['mappings'] = is_array($settings['mappings'] ?? null) ? $settings['mappings'] : [];
        // A candidate that nobody configured still has to be complete enough
        // to be reviewed. The profile supplies the blocks that describe the
        // format, the geometry and the currencies; every one of them stays
        // unapproved until the owner reviews the candidate.
        //
        // The serial evidence is deliberately NOT supplied: an allocator
        // fingerprint is an owner decision and is never inferred.
        foreach (['offline_activity','disconnect_procedure','item_bytes','codec',
            'format_verified','format_evidence','allow_unreviewed_serial_allocator','multi_warehouse',
            'warehouse_extension','subsystems'] as $key) {
            if (!array_key_exists($key, $settings) && array_key_exists($key, $preset)) $settings[$key] = $preset[$key];
        }

        // Unified currency vocabulary: candidate currencies are derived directly
        // from the universal draft's mapped tables and columns without guessing a preset.
        $site = ['SQL_DB_NAME' => $settings['game_database'] ?? '', 'SQL_USE_2_DB' => !empty($settings['account_database']) && $settings['account_database'] !== ($settings['game_database'] ?? '')];
        $draftCurrencies = \WebEngine\Backend\Database\Universal\SemanticMapper::currenciesFromDraft($contract, $site);
        if (empty($settings['currencies'])) {
            $settings['currencies'] = !empty($draftCurrencies) ? $draftCurrencies : ($preset['currencies'] ?? []);
        } else {
            foreach ($draftCurrencies as $bCode => $draftCur) {
                if (!isset($settings['currencies'][$bCode])) {
                    $settings['currencies'][$bCode] = $draftCur;
                } else {
                    $settings['currencies'][$bCode]['table'] = $draftCur['table'];
                    $settings['currencies'][$bCode]['key'] = $draftCur['key'];
                    $settings['currencies'][$bCode]['column'] = $draftCur['column'];
                    $settings['currencies'][$bCode]['schema'] = $draftCur['schema'];
                    $settings['currencies'][$bCode]['database'] = $draftCur['database'];
                }
            }
        }
        foreach (CommerceGatewayFactory::SHARED_BINDINGS as $entity=>[$table, $columns]) {
            $group = $groups[$table] ?? null;
            if ($group === null) throw new \DomainException('Commerce candidate requires a universal catalog group: '.$entity);
            if (($group['schema'] ?? 'dbo') !== 'dbo') throw new \DomainException('Commerce candidate requires explicit schema evolution.');
            if (!is_array($settings['mappings'][$entity] ?? null)) {
                $settings['mappings'][$entity] = array_replace($preset['mappings'][$entity] ?? [], [
                    'table'=>$contract['mappings'][$table],
                    'schema'=>'dbo',
                    'database'=>$group['connection']==='Me_MuOnline'?'account':'game',
                ]);
            }
            $settings['mappings'][$entity]['table'] = $contract['mappings'][$table];
            $settings['mappings'][$entity]['schema'] = 'dbo';
            $settings['mappings'][$entity]['database'] = $group['connection'] === 'Me_MuOnline' ? 'account' : 'game';
            foreach ($columns as $field=>$key) {
                if (!isset($group['columns'][$key], $contract['mappings'][$key])) throw new \DomainException('Commerce candidate requires a universal column: '.$entity.'.'.$field);
                $settings['mappings'][$entity][$field] = $contract['mappings'][$key];
            }
        }
        foreach (['reset'=>'_CLMN_CHR_RSTS_', 'grand_reset'=>'_CLMN_CHR_GRSTS_'] as $field=>$key) {
            if (isset($contract['mappings'][$key])) $settings['mappings']['character'][$field] = $contract['mappings'][$key];
        }
        if (isset($contract['storage'])) {
            foreach (AutoDraftRuntime::storageContract($contract)['containers'] as $entity=>$container) {
                if (!is_array($settings['mappings'][$entity] ?? null)) {
                    $settings['mappings'][$entity] = array_replace($preset['mappings'][$entity] ?? [], [
                        'table'=>$container['table'],
                        'schema'=>'dbo',
                        'database'=>$container['connection']==='Me_MuOnline'?'account':'game',
                    ]);
                }
                $map = &$settings['mappings'][$entity];
                $map['table'] = $container['table'];
                $map['schema'] = 'dbo';
                $map['database'] = $container['connection'] === 'Me_MuOnline' ? 'account' : 'game';
                foreach (['key'=>'account_id', 'binary'=>'items', 'money'=>'money', 'password'=>'password', 'number'=>'vault_number'] as $field=>$role) {
                    if (isset($container['columns'][$role])) $map[$field] = $container['columns'][$role];
                }
                unset($map);
            }
        } else {
            // The draft declares no storage container, so the vault mappings
            // stay with the profile geometry and the operator reviews them.
            foreach (['warehouse','ext_warehouse'] as $entity) {
                if (!is_array($settings['mappings'][$entity] ?? null)) {
                    $settings['mappings'][$entity] = $preset['mappings'][$entity] ?? [];
                }
            }
        }
        self::applyMeasuredGeometry($settings, $registry);
        return $settings;
    }

    /**
     * The geometry the authority measured, when it published one.
     *
     * The profile preset describes what a deployment of that family usually
     * holds; the authority measured what this deployment actually holds. A
     * candidate that carries the preset where the measurement disagrees would
     * describe a table set that does not exist, and the reviewed contract could
     * never be accepted against the live schema. So the measurement wins, and
     * the profile geometry stays only for a deployment the authority did not
     * measure - which is the behaviour that deployment already had.
     *
     * @param array<string,mixed> $settings
     */
    private static function applyMeasuredGeometry(array &$settings, ?CapabilityRegistry $registry): void
    {
        if ($registry === null) {
            return;
        }
        $format = PublishedItemFormat::resolve($registry);
        if ($format !== null) {
            $settings['item_bytes'] = $format['item_bytes'];
            $settings['codec'] = $format['codec'];
            $bytesToProfile = [10 => 'kayito97k', 16 => 'muemu', 25 => 'mudevs', 32 => 'custom'];
            $expectedProfile = $bytesToProfile[(int)$format['item_bytes']] ?? null;
            if ($expectedProfile !== null && ($settings['profile'] ?? '') !== $expectedProfile) {
                $targetPreset = Presets::defaults($expectedProfile);
                $settings['profile'] = $expectedProfile;
                $settings['capabilities'] = $targetPreset['capabilities'] ?? ($settings['capabilities'] ?? []);
                if (isset($settings['serial']) && is_array($settings['serial'])) {
                    $settings['serial']['bits'] = (int)$format['item_bytes'] === 32 ? 64 : 32;
                }
            }
        }
        foreach (['character'=>'inventory','warehouse'=>'warehouse','ext_warehouse'=>'ext_warehouse'] as $entity=>$domain) {
            if (!is_array($settings['mappings'][$entity] ?? null)) {
                continue;
            }
            $geometry = PublishedContainerGeometry::resolve($registry, $domain);
            if ($geometry === null) {
                continue;
            }
            $settings['mappings'][$entity]['slots'] = $geometry['slots'];
            $settings['mappings'][$entity]['width'] = $geometry['width'];
            $settings['mappings'][$entity]['height'] = $geometry['height'];
            $settings['mappings'][$entity]['offset'] = $geometry['offset'];
            // The character inventory has no usable-region rule; the vaults do.
            if ($entity !== 'character') {
                $settings['mappings'][$entity]['normal_slots'] = $geometry['normal_slots'];
            }
            // A container the authority published is a container the deployment
            // has. The extended vault is opt-in in a profile, so a candidate
            // that kept the preset would describe a vault this deployment does
            // not have, and the reviewed contract could never be accepted
            // against the live schema.
            if ($entity === 'ext_warehouse') {
                $settings['mappings'][$entity]['enabled'] = true;
            }
        }
    }
}