<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

/**
 * Automatic Server Capability Detector.
 *
 * Inspects semantic mappings and catalog metadata to determine which game
 * features and website operations are genuinely supported by the connected
 * database structures—never assuming that a static emulator name implies
 * a feature if the required tables or columns are absent or incompatible.
 *
 * @author Gonzalo Ciocca <gonzalo.ciocca@hotmail.com>
 */
final class CapabilityDetector
{
    /**
     * Evaluate capabilities from semantic mapping result and catalog metadata.
     *
     * @param array<string, mixed> $mapping Result of SemanticMapper::map()
     * @param array<string, mixed> $catalog Result of DiscoveryEngine::discover() or fromMetadata()
     * @return array<string, mixed>
     */
    public function detect(array $mapping, array $catalog = []): array
    {
        $domains = $mapping['domains'] ?? [];
        $chr = $domains['character'] ?? ['status' => 'missing', 'columns' => []];
        $acc = $domains['account'] ?? ['status' => 'missing', 'columns' => []];
        $ac = $domains['account_character'] ?? ['status' => 'missing', 'columns' => []];
        $ml = $domains['master_level'] ?? ['status' => 'missing', 'columns' => []];
        $enh = $domains['enhance_skill_tree'] ?? ['status' => 'missing', 'columns' => []];
        $gens = $domains['gens'] ?? ['status' => 'missing', 'columns' => []];
        $cs = $domains['castle_siege'] ?? ['status' => 'missing', 'columns' => []];
        $csReg = $domains['castle_reg'] ?? ['status' => 'missing', 'columns' => []];
        $csSgl = $domains['castle_guildlist'] ?? ['status' => 'missing', 'columns' => []];
        $guild = $domains['guild'] ?? ['status' => 'missing', 'columns' => []];
        $guildMemb = $domains['guild_member'] ?? ['status' => 'missing', 'columns' => []];
        $vip = $domains['vip'] ?? ['status' => 'missing', 'columns' => []];
        $wh = $domains['warehouse'] ?? ['status' => 'missing', 'columns' => []];
        $extWh = $domains['ext_warehouse'] ?? ['status' => 'missing', 'columns' => []];
        $cashshop = $domains['cashshop'] ?? ['status' => 'missing', 'columns' => []];
        $credits = $domains['legacy_credits'] ?? ['status' => 'missing', 'columns' => []];
        $ch = $domains['connection_history'] ?? ['status' => 'missing', 'columns' => []];

        $chrMatched = ($chr['status'] ?? '') === 'matched';
        $resets = $chrMatched && (($chr['columns']['resets']['status'] ?? '') === 'matched');
        $grandResets = $chrMatched
            && (($chr['columns']['grand_resets']['status'] ?? '') === 'matched')
            && (($chr['columns']['grand_resets']['column'] ?? '') !== ($chr['columns']['resets']['column'] ?? ''));
        $leadership = $chrMatched && (($chr['columns']['leadership']['status'] ?? '') === 'matched');

        $masterProgression = (($ml['status'] ?? '') === 'matched')
            && (($ml['columns']['master_level']['status'] ?? '') === 'matched');
        $inlineMaster = $masterProgression && !empty($ml['inline']);
        $masterSkillReset = $masterProgression
            && !$inlineMaster
            && (($ml['columns']['master_skill']['status'] ?? '') === 'matched');

        $enhanceSkillTree = (($enh['status'] ?? '') === 'matched')
            && (($enh['columns']['enhance_skill']['status'] ?? '') === 'matched');

        $gensSupported = (($gens['status'] ?? '') === 'matched')
            && (($gens['columns']['family']['status'] ?? '') === 'matched')
            && (($gens['columns']['contribution']['status'] ?? '') === 'matched');
        $gensStoredRank = $gensSupported && (($gens['columns']['rank']['status'] ?? '') === 'matched');

        $castleSiege = (($cs['status'] ?? '') === 'matched')
            && (($cs['columns']['owner_guild']['status'] ?? '') === 'matched');
        $castleReg = (($csReg['status'] ?? '') === 'matched');
        $castleGuildList = (($csSgl['status'] ?? '') === 'matched');

        $guildsSupported = (($guild['status'] ?? '') === 'matched')
            && (($guildMemb['status'] ?? '') === 'matched');
        $guildUnions = $guildsSupported && (($guild['columns']['union']['status'] ?? '') === 'matched');
        $guildRanks = $guildsSupported && (($guildMemb['columns']['status']['status'] ?? '') === 'matched');

        $accountControlCode = (($acc['status'] ?? '') === 'matched')
            && (($acc['columns']['ctl_code']['status'] ?? '') === 'matched');

        // Count character slots
        $nameSlots = 0;
        $indexSlots = 0;
        if (($ac['status'] ?? '') === 'matched') {
            for ($i = 1; $i <= 10; $i++) {
                if (($ac['columns']['slot_' . $i]['status'] ?? '') === 'matched') {
                    $nameSlots++;
                }
                if (($ac['columns']['idx_slot_' . $i]['status'] ?? '') === 'matched') {
                    $indexSlots++;
                }
            }
        }
        $indexedCharacters = $indexSlots > 0 && (($chr['columns']['character_index']['status'] ?? '') === 'matched');
        $slotCount = max($nameSlots, $indexSlots, 5);

        // Event ranking capabilities
        $events = $mapping['events'] ?? [];
        $weeklyEvents = isset($events['bloodcastle']) || isset($events['chaoscastle']) || isset($events['devilsquare']) || isset($events['illusiontemple']) || isset($events['duel']);
        $modernEvents = $weeklyEvents || isset($events['event_score']);

        // Item binary format inference
        $itemFormat = $this->inferItemBinaryFormat($chr, $wh, $mapping['adapter_family'] ?? 'xteam', $mapping);

        // Unified CommerceCore & Storage Fusion analysis
        $fusion = (new CommerceCoreFusion())->analyze($mapping, $catalog, $itemFormat);
        $itemFormat['codec'] = $fusion['codec'];
        $itemFormat['layout_id'] = $fusion['layout_id'];
        $itemFormat['read_ready'] = $fusion['round_trip']['read_ready'];
        $itemFormat['write_ready'] = $fusion['round_trip']['write_ready'];
        $itemFormat['status'] = $fusion['round_trip']['status'];
        $itemFormat['reason'] = $fusion['round_trip']['reason'];

        // WZ_MD5 function availability
        $accConn = $acc['connection'] ?? 'Me_MuOnline';
        $wzMd5Available = !empty($catalog['connections'][$accConn]['has_wzmd5'])
            || !empty($catalog['connections']['MuOnline']['has_wzmd5']);

        $flags = [
            'resets' => $resets,
            'grand_resets' => $grandResets,
            'leadership' => $leadership,
            'master_progression' => $masterProgression,
            'inline_master_level' => $inlineMaster,
            'master_skill_reset' => $masterSkillReset,
            'enhance_skill_tree' => $enhanceSkillTree,
            'gens' => $gensSupported,
            'gens_stored_rank' => $gensStoredRank,
            'castle_siege' => $castleSiege,
            'castle_siege_registration' => $castleReg,
            'castle_siege_guild_list' => $castleGuildList,
            'guilds' => $guildsSupported,
            'guild_unions' => $guildUnions,
            'guild_ranks' => $guildRanks,
            'account_control_code' => $accountControlCode,
            'account_guid' => (($acc['status'] ?? '') === 'matched') && (($acc['columns']['member_guid']['status'] ?? '') === 'matched'),
            'connection_history' => ($ch['status'] ?? '') === 'matched',
            'vip_system' => ($vip['status'] ?? '') === 'matched',
            'cashshop' => ($cashshop['status'] ?? '') === 'matched',
            'legacy_credits' => ($credits['status'] ?? '') === 'matched',
            'warehouse' => ($wh['status'] ?? '') === 'matched',
            'ext_warehouse' => ($extWh['status'] ?? '') === 'matched',
            // The three native roles are reported apart. A column that could
            // be read as more than one of them is not evidence for any.
            'vault_count_source' => (($ac['status'] ?? '') === 'matched') && (($ac['columns']['vault_count']['status'] ?? '') === 'matched'),
            'warehouse_extension_source' => (($ac['status'] ?? '') === 'matched') && (($ac['columns']['warehouse_extension']['status'] ?? '') === 'matched'),
            'active_vault_source' => (($ac['status'] ?? '') === 'matched') && (($ac['columns']['active_vault']['status'] ?? '') === 'matched'),
            'indexed_characters' => $indexedCharacters,
            'event_weekly_scores' => $weeklyEvents,
            'modern_event_rankings' => $modernEvents,
            'wz_md5_available' => $wzMd5Available,
        ];

        return [
            'flags' => $flags,
            'operations' => $fusion['operations'],
            'storage_readiness' => $fusion['storage_readiness'],
            'commerce_readiness' => $fusion['commerce_readiness'],
            'serial_allocator' => $fusion['serial_allocator'],
            'transaction_safety' => $fusion['transaction_safety'],
            'character_slots_count' => $slotCount,
            'item_format' => $itemFormat,
            'currencies' => array_keys($mapping['currencies'] ?? []),
            'events' => array_keys($events),
            'offline_systems' => array_keys($mapping['offline_systems'] ?? []),
        ];
    }

    /**
     * Infer item binary slot size (10, 16, or 32 bytes) from warehouse/inventory column length.
     *
     * @param array<string, mixed> $chrDomain
     * @param array<string, mixed> $whDomain
     * @param string $adapterFamily
     * @param array<string, mixed> $mapping
     * @return array<string, mixed>
     */
    private function inferItemBinaryFormat(array $chrDomain, array $whDomain, string $adapterFamily, array $mapping = []): array
    {
        $whLen = $whDomain['columns']['items']['max_length'] ?? null;
        $invLen = $chrDomain['columns']['inventory']['max_length'] ?? null;
        $explicitLayout = $mapping['item_layout_id'] ?? null;

        // The declared column size is a capacity, not the stored length, so the
        // server family is the stronger signal. The Season 21 family stores
        // 25-byte cells: its DDL sizes every storage column for 25 bytes
        // (5975 = 239 cells, 6000 = 240, 2575 = 103, 800 = 32).
        if ($adapterFamily === 'kayito97k') {
            return [
                'item_bytes' => 10,
                'codec_family' => 'legacy_10byte',
                'warehouse_bytes' => $whLen ?? 1200,
                'inventory_bytes' => $invLen ?? 1080,
                'layout_id' => null,
            ];
        }
        if ($adapterFamily === 'spk') {
            return [
                'item_bytes' => 32,
                'codec_family' => 'modern_32byte',
                'warehouse_bytes' => $whLen ?? 3840,
                'inventory_bytes' => $invLen ?? 3776,
                'layout_id' => is_string($explicitLayout) ? $explicitLayout : 'muemu16-serial64-tailff-v1',
            ];
        }
        if ($adapterFamily === 'mudevs-s21' || $adapterFamily === 'mudevs') {
            return [
                'item_bytes' => 25,
                'codec_family' => 's21_25byte',
                'warehouse_bytes' => $whLen ?? 6000,
                'inventory_bytes' => $invLen ?? 5975,
                'layout_id' => is_string($explicitLayout) ? $explicitLayout : 'mudevs-s21-25byte-v1',
            ];
        }
        // Without a family hint the capacity decides, but only when it is
        // unambiguous: 5975 is divisible by 25 and by nothing else plausible.
        if ($invLen === 5975) {
            return [
                'item_bytes' => 25,
                'codec_family' => 's21_25byte',
                'warehouse_bytes' => $whLen ?? 6000,
                'inventory_bytes' => $invLen,
                'layout_id' => is_string($explicitLayout) ? $explicitLayout : 'mudevs-s21-25byte-v1',
            ];
        }
        if ($whLen === 1200 || $invLen === 760 || $invLen === 1080) {
            return [
                'item_bytes' => 10,
                'codec_family' => 'legacy_10byte',
                'warehouse_bytes' => $whLen ?? 1200,
                'inventory_bytes' => $invLen ?? 1080,
                'layout_id' => null,
            ];
        }
        if ($whLen !== null && $whLen >= 3840 && ($whLen % 32 === 0)) {
            if ($whLen === 3840 && ($invLen === null || $invLen <= 3792)) {
                return [
                    'item_bytes' => 16,
                    'codec_family' => 'extended_16byte',
                    'warehouse_bytes' => $whLen,
                    'inventory_bytes' => $invLen ?? 1728,
                    'layout_id' => null,
                ];
            }
            if ($whLen >= 7680 || ($invLen !== null && $invLen >= 7500)) {
                return [
                    'item_bytes' => 32,
                    'codec_family' => 'modern_32byte',
                    'warehouse_bytes' => $whLen,
                    'inventory_bytes' => $invLen ?? 7552,
                    'layout_id' => is_string($explicitLayout) ? $explicitLayout : null,
                ];
            }
        }
        return [
            'item_bytes' => 16,
            'codec_family' => 'extended_16byte',
            'warehouse_bytes' => $whLen ?? 3840,
            'inventory_bytes' => $invLen ?? 3776,
            'layout_id' => null,
        ];
    }
}

