<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce;

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\DatabaseAdapterInterface;

/** SDK composition boundary. Never opens another session or commits a business operation. */
final class CommerceGatewayFactory
{
    public const SHARED_BINDINGS = [
        'account'=>['_TBL_MI_',['key'=>'_CLMN_USERNM_','blocked'=>'_CLMN_BLOCCODE_','personal_id'=>'_CLMN_SNONUMBER_']],
        'status'=>['_TBL_MS_',['key'=>'_CLMN_MS_MEMBID_','online'=>'_CLMN_CONNSTAT_']],
        'character'=>['_TBL_CHR_',['key'=>'_CLMN_CHR_NAME_','owner'=>'_CLMN_CHR_ACCID_','class'=>'_CLMN_CHR_CLASS_','level'=>'_CLMN_CHR_LVL_','binary'=>'_CLMN_CHR_INV_','money'=>'_CLMN_CHR_ZEN_']],
    ];
    /**
     * The one commerce gateway.
     *
     * The capability registry is the authority that measured the deployment.
     * It is supplied by trusted deployment PHP and never read from the
     * settings, so a contract cannot bring its own measurement with it.
     */
    public static function create(SqlConnectionInterface $connection,array $settings,array $trustedSerialContracts=[],?\WebEngine\Backend\Database\Universal\CapabilityRegistry $capabilities=null): DatabaseAdapterInterface
    {
        return new MssqlGateway($connection,$settings,$trustedSerialContracts,$capabilities);
    }

    public static function settings(Repository $configuration,array $legacyCommerce): array
    {
        $site=$configuration->legacy();
        $runtime=new AutoDraftRuntime($configuration);
        // Commerce never works by itself. The universal draft is the only
        // authority that sets up and configures commerce, so without an
        // activated draft that carries a reviewed commerce contract commerce
        // stays closed. The legacy Commerce Core settings remain migration
        // input for the draft; they can never configure commerce on their own.
        if (!$runtime->enabled()) throw new CommerceNotConfiguredException('Commerce is not configured. The universal draft is the only authority that sets up and configures commerce. Open Server Modes, Universal website draft: AutoConfigure universal draft, import the commerce contract into the draft, check the database, then activate it explicitly. Legacy Commerce Core settings cannot configure commerce by themselves.');
        $contract=$runtime->active();
        if (!is_array($contract['commerce'] ?? null)) throw new CommerceNotConfiguredException('Commerce is not configured. The activated universal draft carries no commerce contract. Open Server Modes, Universal website draft: import the commerce contract into the draft, check the database, then activate it explicitly. Legacy Commerce Core mappings cannot override the activated draft.');
        $settings=self::fromContract($contract,$site);
        // The draft owns the commerce enablement, because the draft is the only
        // authority that configures commerce and the only place the owner can
        // reach. The legacy settings are migration input: they may fill a gap
        // the draft does not answer, but they never close a commerce the owner
        // enabled, because a toggle nobody can reach is a toggle that closes
        // the Webshop, the Item Market and the Workshop forever.
        $settings['enabled']=array_key_exists('enabled',$settings)
            ? (bool)$settings['enabled']
            : (bool)($legacyCommerce['enabled']??false);
        return $settings;
    }

    /**
     * Candidate settings for review, detection and migration.
     *
     * These are never a runtime authority. The universal draft is. A candidate
     * is what an operator is about to review and stage, so resolving one must
     * work before a draft exists - otherwise the operator could never make
     * the draft that would give them an authority.
     */
    public static function candidateSettings(array $site,array $candidate): array
    {
        $settings=$candidate;
        $gameDb=(string)($site['SQL_DB_NAME'] ?? '');
        $configured=(string)($settings['game_database'] ?? '');
        $settings['game_database']=$configured!=='' && $configured!=='MuOnline' ? $configured : ($gameDb ?: ($configured ?: 'MuOnline'));
        $settings['account_database']=!empty($site['SQL_USE_2_DB']) ? (string)($site['SQL_DB_2_NAME'] ?? $settings['game_database']) : (string)($settings['account_database'] ?? $settings['game_database']);
        if (defined('_CLMN_CHR_GRSTS_') && is_string(_CLMN_CHR_GRSTS_) && _CLMN_CHR_GRSTS_!=='' && ($settings['mappings']['character']['grand_reset'] ?? 'MasterResetCount')==='MasterResetCount') $settings['mappings']['character']['grand_reset']=_CLMN_CHR_GRSTS_;
        return $settings;
    }

    /** Explicit owner-reviewed migration. Stages only, never enables commerce or autodraft. */
    public static function stageLegacy(Repository $configuration,array $legacyCommerce,string $revision,?\WebEngine\Backend\Database\Universal\CapabilityRegistry $capabilities=null): array
    {
        $runtime=new AutoDraftRuntime($configuration);
        if (!hash_equals($runtime->revision(),$revision)) throw new \DomainException('Configuration changed. Reload before importing commerce.');
        $stored=$configuration->json('webengine');
        $contract=$stored['game_autodraft']['draft'] ?? null;
        if (!is_array($contract)) throw new \DomainException('Create a universal draft before importing commerce.');
        // The legacy settings carry the owner's format approval and the
        // geometry; the draft owns the identifiers. The import binds them to
        // the draft, so a legacy table name can never conflict with the
        // discovered one and refuse the import.
        $settings=self::candidateSettings($configuration->legacy(),$legacyCommerce);
        $contract['commerce']=CommerceCandidate::fromDraft($contract,$settings,$configuration->legacy(),false,$capabilities);
        // Reject conflicting SQL rather than preserving two independent mappings.
        self::fromContract($contract,$configuration->legacy());
        $runtime->stage($contract,$revision);
        return $contract;
    }

    /**
     * A replacement draft never silently loses a reviewed commerce contract.
     *
     * The commerce extension is reviewed data bound to the universal mappings,
     * so it is carried onto a replacement contract only when that contract
     * still accepts it. A replacement that cannot keep it is reported instead
     * of being staged without it, because a draft without a commerce contract
     * blocks the Webshop, the Item Market, the Workshop and every warehouse
     * and inventory surface.
     *
     * @param array<int,array<string,mixed>|null> $sources Contracts that may carry a reviewed extension.
     * @return array{0:array<string,mixed>,1:string|null} The contract and the reason it could not keep an extension.
     */
    public static function tryCarryExtension(array $contract,array $sources,array $site): array
    {
        // The caller supplied its own extension: it is the reviewed one.
        if (is_array($contract['commerce'] ?? null)) return [$contract,null];
        foreach ($sources as $source) {
            if (!is_array($source) || !is_array($source['commerce'] ?? null)) continue;
            $candidate=$contract;
            $candidate['commerce']=$source['commerce'];
            try {
                $contract['commerce']=self::fromContract($candidate,$site);
            } catch (\DomainException $error) {
                return [$contract,'The reviewed commerce contract cannot be kept by the replacement draft ('.$error->getMessage().'). Stage the commerce contract again for the replacement draft before replacing it.'];
            }
            return [$contract,null];
        }
        return [$contract,null];
    }

    /** Carries a reviewed commerce contract onto a replacement draft, or refuses the replacement. */
    public static function carryExtension(array $contract,array $sources,array $site): array
    {
        [$contract,$reason]=self::tryCarryExtension($contract,$sources,$site);
        if ($reason!==null) throw new \DomainException($reason);
        return $contract;
    }

    /** Reviewed database/codec extension belongs to the universal contract, not module settings. */
    public static function fromContract(array $contract,array $site): array
    {
        $contract=AutoDraftRuntime::validate($contract);
        if (!hash_equals($contract['target'],AutoDraftRuntime::target($site))) throw new \DomainException('Universal SDK commerce contract belongs to another database configuration.');
        if (!is_array($contract['commerce'] ?? null)) throw new \DomainException('Missing Universal SDK commerce contract. Import the commerce contract into the universal draft and activate it: the Webshop, the Player Item Market, the Workshop and the warehouse and inventory surfaces cannot resolve a commerce contract without it.');
        $settings=$contract['commerce'];
        // The draft owns the commerce mode, so the runtime honours it here and
        // nowhere else. In unsafe mode the owner accepted the two unreviewed
        // approvals; every other check below still applies.
        $settings=\WebEngine\Backend\Omniversal\Commerce\CommerceMode::apply($settings,$contract);
        foreach (['profile','mappings','currencies','offline_activity','serial','disconnect_procedure','item_bytes','codec','format_verified','multi_warehouse','warehouse_extension'] as $key) if (!array_key_exists($key,$settings)) throw new \DomainException('Incomplete Universal SDK commerce contract: '.$key);
        foreach (['mappings','currencies','offline_activity','serial','disconnect_procedure','multi_warehouse','warehouse_extension'] as $key) if (!is_array($settings[$key])) throw new \DomainException('Invalid Universal SDK commerce section: '.$key);
        $required=[
            'account'=>['database','schema','table','key','blocked','personal_id'],
            'status'=>['database','schema','table','key','online','disconnected_at'],
            'character'=>['database','schema','table','key','owner','class','level','reset','grand_reset','binary','money','blocked','slots','width','height','offset'],
            'warehouse'=>['database','schema','table','key','binary','money','password','slots','normal_slots','width','height','offset'],
            'ext_warehouse'=>['database','schema','table','key','binary','money','password','number','slots','normal_slots','width','height','offset','enabled'],
        ];
        foreach ($required as $entity=>$fields) foreach ($fields as $field) if (!is_array($settings['mappings'][$entity] ?? null) || !array_key_exists($field,$settings['mappings'][$entity])) throw new \DomainException('Incomplete Universal SDK commerce entity: '.$entity.'.'.$field);
        $settings['game_database']=(string)($site['SQL_DB_NAME'] ?? '');
        $settings['account_database']=!empty($site['SQL_USE_2_DB']) ? (string)($site['SQL_DB_2_NAME'] ?? '') : $settings['game_database'];
        // SDK-owned currency identities must never be replaced by a legacy credit lookup.
        foreach ($settings['currencies'] as &$currency) if (is_array($currency)) unset($currency['credit_config']);
        unset($currency);
        $settings=MappingValidator::validate($settings);
        foreach (self::SHARED_BINDINGS as $entity=>[$table,$columns]) {
            $map=$settings['mappings'][$entity];
            if (($contract['mappings'][$table] ?? null)!==$map['table']) throw new \DomainException('Universal SDK commerce table conflicts with the universal mapping: '.$entity);
            $group=$contract['catalog'][$table] ?? null;
            if ($group===null) foreach ($contract['catalog'] as $candidate) if (($candidate['table']['key'] ?? '')===$table) { $group=$candidate; break; }
            $logical=($group['connection'] ?? '')==='Me_MuOnline' ? 'account' : 'game';
            if ($map['database']!==$logical || $map['schema']!=='dbo') throw new \DomainException('Universal SDK commerce connection conflicts with the universal mapping: '.$entity);
            foreach ($columns as $field=>$constant) if (($contract['mappings'][$constant] ?? null)!==$map[$field]) throw new \DomainException('Universal SDK commerce column conflicts with the universal mapping: '.$entity.'.'.$field);
        }
        foreach (['reset'=>'_CLMN_CHR_RSTS_','grand_reset'=>'_CLMN_CHR_GRSTS_'] as $field=>$constant) if (isset($contract['mappings'][$constant]) && $contract['mappings'][$constant]!==$settings['mappings']['character'][$field]) throw new \DomainException('Universal SDK commerce progression mapping conflicts: '.$field);
        return $settings;
    }

    /** Metadata-only draft check. Runtime still requires unique keys, codec and allocator proof. */
    public static function inspect(array $contract,array $site,callable $fetch): array
    {
        $settings=self::fromContract($contract,$site); $metadata=[]; $errors=[];
        $maps=$settings['mappings'];
        foreach ($settings['currencies'] as $code=>$currency) if (!empty($currency['active']) && $code!=='ZEN') $maps['currency.'.$code]=$currency;
        foreach ($settings['offline_activity'] as $index=>$activity) $maps['activity.'.$index]=array_replace($activity,['database'=>'game']);
        foreach ($maps as $entity=>$map) {
            if ($entity==='ext_warehouse' && empty($map['enabled'])) continue;
            $logical=$map['database']==='account' && !empty($site['SQL_USE_2_DB']) ? 'Me_MuOnline' : 'MuOnline';
            if (!array_key_exists($logical,$metadata)) $metadata[$logical]=$fetch($logical);
            if (!is_array($metadata[$logical])) throw new \DomainException('Invalid Universal SDK commerce metadata.');
            $columns=[];
            foreach ($metadata[$logical] as $row) if (strcasecmp((string)($row['table_name'] ?? ''),$map['table'])===0 && strcasecmp((string)($row['schema_name'] ?? 'dbo'),$map['schema'])===0) $columns[strtolower((string)($row['column_name'] ?? ''))]=$row;
            if (!$columns) { $errors[]='Missing Universal SDK commerce table: '.$entity; continue; }
            foreach (['key','owner','class','level','reset','grand_reset','binary','money','blocked','personal_id','online','disconnected_at','password','number','column','active_column'] as $field) {
                if (!isset($map[$field]) || $map[$field]==='' || ($field==='owner' && strpos($entity,'currency.')===0) || ($field==='owner' && strpos($entity,'activity.')===0)) continue;
                $row=$columns[strtolower($map[$field])] ?? null;
                if ($row===null) $errors[]='Missing Universal SDK commerce column: '.$entity.'.'.$field;
                elseif ($field==='binary' && (!in_array(strtolower((string)($row['data_type'] ?? '')),['binary','varbinary','image'],true) || (!empty($settings['allow_unreviewed_serial_allocator']) ? ((int)($row['max_length'] ?? 0)!==-1 && (int)($row['max_length'] ?? 0)<$map['slots']*$settings['item_bytes']) : ((int)($row['max_length'] ?? 0)!==$map['slots']*$settings['item_bytes'])))) $errors[]='Universal SDK commerce binary geometry mismatch: '.$entity;
            }
        }
        return ['ok'=>!$errors,'errors'=>$errors];
    }
}