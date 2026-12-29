<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce;
final class MappingValidator
{
    public static function validate(array $settings): array
    {
        $profile = $settings['profile'] ?? 'kayito97k';
        if (!is_string($profile)) throw new \DomainException('Invalid commerce profile.');
        $defaults = Presets::defaults($profile);
        // Replace list/config arrays as complete values, not recursive numeric merges.
        $result = array_replace($defaults,$settings);
        // The two warehouse vocabulary blocks are nested, so a partial
        // configuration keeps the defaults instead of losing them.
        foreach(['multi_warehouse','warehouse_extension'] as $block) {
            if (isset($settings[$block]) && !is_array($settings[$block])) throw new \DomainException('Invalid commerce warehouse configuration.');
            $result[$block] = array_replace($defaults[$block], $settings[$block] ?? []);
        }
        if (isset($settings['multi_warehouse']['chunking']) && !is_array($settings['multi_warehouse']['chunking'])) throw new \DomainException('Invalid commerce chunking contract.');
        $result['multi_warehouse']['chunking'] = array_replace($defaults['multi_warehouse']['chunking'], $settings['multi_warehouse']['chunking'] ?? []);
        if (isset($settings['warehouse_extension']['entitlement']) && !is_array($settings['warehouse_extension']['entitlement'])) throw new \DomainException('Invalid commerce extension entitlement source.');
        $result['warehouse_extension']['entitlement'] = array_replace($defaults['warehouse_extension']['entitlement'], $settings['warehouse_extension']['entitlement'] ?? []);
        $result['mappings'] = $defaults['mappings'];
        foreach ($settings['mappings'] ?? [] as $key=>$value) {
            if (!isset($result['mappings'][$key]) || !is_array($value)) throw new \DomainException('Invalid commerce entity mapping.');
            // Older AdminCP forms saved this numeric field as text. Accept only
            // bounded decimal integers; invalid geometry still fails below.
            if (isset($value['normal_slots']) && is_string($value['normal_slots']) && preg_match('/\A[0-9]{1,4}\z/D', $value['normal_slots'])) {
                $value['normal_slots'] = (int)$value['normal_slots'];
            }
            $result['mappings'][$key] = array_replace($result['mappings'][$key],$value);
        }
        foreach (['enabled','format_verified','allow_unreviewed_serial_allocator'] as $key) if (!is_bool($result[$key])) throw new \DomainException('Invalid commerce activation flag.');
        foreach (['game_database','account_database'] as $key) { if (!is_string($result[$key])) throw new \DomainException('Invalid commerce database.'); SqlIdentifier::database($result[$key]); }
        if (!in_array($result['item_bytes'],[10,16,25,32],true) || !is_string($result['codec']) || !preg_match('/^[a-z0-9-]{1,50}$/D',$result['codec'])) throw new \DomainException('Invalid commerce item format.');
        if (!is_int($result['disconnect_grace_seconds']) || $result['disconnect_grace_seconds']<0 || $result['disconnect_grace_seconds']>3600) throw new \DomainException('Invalid commerce disconnect grace period.');
        foreach ($result['mappings'] as $kind=>$mapping) {
            if (!in_array($mapping['database']??null,['game','account'],true)) throw new \DomainException('Invalid commerce entity database.');
            foreach ($mapping as $key=>$value) {
                if ($key==='database' || in_array($key,['slots','width','height','offset','enabled','normal_slots'],true)) continue;
                if ($value===null && in_array($key,['password','personal_id','blocked','reset','grand_reset'],true)) continue;
                if (!is_string($value)) throw new \DomainException('Invalid commerce column mapping.');
                SqlIdentifier::quote($value);
            }
            if (isset($mapping['enabled'])&&!is_bool($mapping['enabled'])) throw new \DomainException('Invalid commerce storage flag.');
            if($kind==='account'&&($mapping['blocked']===null||$mapping['personal_id']===null))throw new \DomainException('Commerce requires verified account block and personal-ID mappings.');
            if($kind==='character'&&$mapping['blocked']===null)throw new \DomainException('Commerce requires a verified character block mapping.');
            if (isset($mapping['slots'])) {
                foreach (['slots','width','height','offset'] as $key) if (!is_int($mapping[$key]) || $mapping[$key]<($key==='offset'?0:1) || $mapping[$key]>4096) throw new \DomainException('Invalid commerce storage layout.');
                // The grid must fit inside the container. A vendor container may declare
                // trailing reserved cells (MuDevs Season 21 keeps three cells past the
                // 8x28 grid); those cells are preserved and never placed into.
                if ($mapping['offset']+$mapping['width']*$mapping['height']>$mapping['slots']) throw new \DomainException('Commerce storage dimensions exceed the slot count.');
                // The normal region is how much of the container a vault has
                // without the extension. It is a region of whole rows, and
                // it cannot be larger than the container.
                if (isset($mapping['normal_slots'])) {
                    if (!is_int($mapping['normal_slots']) || $mapping['normal_slots']<1 || $mapping['normal_slots']>$mapping['slots']) throw new \DomainException('Invalid commerce normal region.');
                    if ($mapping['normal_slots']%$mapping['width']!==0) throw new \DomainException('The commerce normal region is not a whole number of rows.');
                }
            }
        }
        $multi=$result['multi_warehouse'];
        if (!is_string($multi['model']) || !in_array($multi['model'],['','split_table','single_indexed','blob_array'],true)) throw new \DomainException('Invalid commerce multi-vault model.');
        foreach (['state_table','state_key_column'] as $field) {
            if (!is_string($multi[$field] ?? '')) throw new \DomainException('Invalid commerce multi-vault state mapping.');
            if ($multi[$field] !== '') SqlIdentifier::quote($multi[$field]);
        }
        foreach (['active_vault_column','vault_count_column'] as $field) {
            if (($multi[$field] ?? null)===null) continue;
            if (!is_string($multi[$field])) throw new \DomainException('Invalid commerce multi-vault column mapping.');
            SqlIdentifier::quote($multi[$field]);
        }
        if (!is_int($multi['max_vaults'] ?? 0) || $multi['max_vaults']<1 || $multi['max_vaults']>100) throw new \DomainException('Invalid commerce multi-vault limit.');
        if (!is_int($multi['default_unlocked'] ?? 0) || $multi['default_unlocked']<0 || $multi['default_unlocked']>100) throw new \DomainException('Invalid commerce default vault count.');
        $result['multi_warehouse']['chunking']['enabled'] = in_array($multi['chunking']['enabled'] ?? false, [true, 1, '1', 'true'], true);
        $chunkSlots=$multi['chunking']['chunk_slots'] ?? null;
        if ($chunkSlots!==null && (!is_int($chunkSlots) || $chunkSlots<1 || $chunkSlots>4096)) throw new \DomainException('Invalid commerce chunk size.');
        if (($multi['chunking']['enabled'] ?? false)===true && $chunkSlots===null) throw new \DomainException('An enabled chunking contract must declare its chunk size.');
        $extension=$result['warehouse_extension'];
        $result['warehouse_extension']['supported'] = in_array($extension['supported'] ?? false, [true, 1, '1', 'true'], true);
        $source=$extension['entitlement'];
        if (!is_string($source['kind']) || !in_array($source['kind'],['none','column'],true)) throw new \DomainException('Invalid commerce extension entitlement source.');
        if (!is_string($source['database']) || !in_array($source['database'],['game','account'],true)) throw new \DomainException('Invalid commerce extension entitlement database.');
        if (!is_string($source['value_means'] ?? '') || !in_array($source['value_means'],['','enabled'],true)) throw new \DomainException('Invalid commerce extension entitlement meaning.');
        foreach (['schema','table','key_column','value_column','expires_column'] as $field) {
            if (!is_string($source[$field] ?? '')) throw new \DomainException('Invalid commerce extension entitlement mapping.');
            if ($source[$field] !== '') SqlIdentifier::quote($source[$field]);
        }
        if ($profile==='kayito97k' && ($result['item_bytes']!==10 || $result['codec']!=='kayito97k-10' || (empty($result['allow_unreviewed_serial_allocator']) && ($result['mappings']['character']['slots']!==76 || $result['mappings']['warehouse']['slots']!==120)))) {
            // A distinct, explicitly reviewed profile is needed for custom main.dll formats.
            $result['capabilities']=$defaults['capabilities'];$result['capabilities']['write_supported']=false;
        } else $result['capabilities']=$defaults['capabilities'];
        if ($profile==='muemu' && ($result['item_bytes']!==16 || $result['codec']!=='muemu-16')) $result['capabilities']['write_supported']=false;
        if (in_array($profile, ['spkmobile', 'mudevs', 'custom'], true) || ($result['item_bytes'] === 32 && $result['codec'] === 'custom-32')) {
            $layouts=TrustedItemContracts::layouts();
            $layoutId=$result['codec_layout']['id']??'';
            $hasReviewedLayout=is_string($layoutId)&&isset($layouts[$layoutId])&&(!empty($layouts[$layoutId]['verified_by_deployment'])||!empty($result['allow_unreviewed_serial_allocator']));
            if ($result['item_bytes']!==32 || $result['codec']!=='custom-32') {
                $result['capabilities']['write_supported']=false;
            } elseif ($hasReviewedLayout && !empty($result['format_verified'])) {
                $result['capabilities']['write_supported']=true;
            }
        }
        foreach (['serial','disconnect_procedure'] as $key) {
            if (!is_array($result[$key])) throw new \DomainException('Invalid commerce procedure mapping.');
            $result[$key]=array_replace($defaults[$key],$result[$key]);
            foreach (['schema','procedure'] as $field) SqlIdentifier::quote((string)$result[$key][$field]);
        }
        SqlIdentifier::quote((string)$result['serial']['column']);
        if (!in_array($result['serial']['bits'],[32,64],true) || (!is_int($result['serial']['argument']) && $result['serial']['argument']!==null)) throw new \DomainException('Invalid commerce serial procedure contract.');
        if($result['serial']['bits']!==($result['item_bytes']===32?64:32))throw new \DomainException('Commerce serial width does not match the configured item codec.');
        if (!is_array($result['offline_activity']) || count($result['offline_activity'])>16) throw new \DomainException('Invalid commerce offline activity mapping.');
        foreach ($result['offline_activity'] as $mapping) {
            if (!is_array($mapping) || !in_array($mapping['owner']??null,['account','character'],true)) throw new \DomainException('Invalid offline activity owner.');
            foreach (['schema','table','key'] as $key) SqlIdentifier::quote((string)($mapping[$key]??''));
        }
        if (!is_array($result['currencies']) || count($result['currencies'])>32) throw new \DomainException('Invalid commerce currency mapping.');
        foreach ($result['currencies'] as $code=>&$currency) {
            if (!is_string($code)||!preg_match('/^[A-Z][A-Z0-9_]{0,19}$/D',$code)||!is_array($currency)) throw new \DomainException('Invalid commerce currency.');
            $currency=array_replace(['database'=>'game','schema'=>'dbo','owner'=>'account','maximum'=>2000000000,'active'=>false],$currency);
            if (is_numeric($currency['maximum'] ?? null)) {
                $currency['maximum'] = (int)$currency['maximum'];
            }
            if (!is_bool($currency['active'] ?? null)) {
                $currency['active'] = in_array($currency['active'], [true, 1, '1', 'true', 'yes'], true);
            }
            // The currency vocabulary is owned by the settings, so the adapter
            // and the AdminCP cannot disagree about what a currency means.
            // An unknown value is refused rather than defaulted: it used to
            // become the game database, which moves a balance to a database
            // the operator did not name.
            $currency['database'] = \WebEngine\Backend\Commerce\Config\Settings::resolveCurrencyDatabase(
                (string)$currency['database'],
                (string)($result['game_database'] ?? ''),
                (string)($result['account_database'] ?? '')
            );
            $currency['owner'] = \WebEngine\Backend\Commerce\Config\Settings::resolveCurrencyOwner((string)$currency['owner']);
            if (!in_array($currency['database'],['game','account'],true) || !in_array($currency['owner'],['account','character'],true) || !is_bool($currency['active']) || !is_int($currency['maximum']) || $currency['maximum']<1 || $currency['maximum']>2000000000) throw new \DomainException('Invalid commerce currency bounds.');
            foreach (['schema','table','key','column'] as $key) SqlIdentifier::quote((string)($currency[$key]??''));
            if ($currency['key']===$currency['column']) throw new \DomainException('Currency key and balance columns must differ.');
        } unset($currency);
        return $result;
    }
}
