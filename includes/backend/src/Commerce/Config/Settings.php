<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Config;

use WebEngine\Backend\Database\Universal\Commerce\ProfileVocabulary;

/** Core settings contain mappings and evidence, never a second copy of CMS credentials. */
final class Settings
{
    /**
     * The shortest note that can describe a tested vendor layout.
     *
     * A saved format approval is what authorizes native writes, so the note
     * that supports it has to say something about the tested layout. A
     * placeholder is not evidence of anything.
     */
    public const MINIMUM_FORMAT_EVIDENCE = 20;

    /**
     * The currency owner vocabulary.
     *
     * An owner decides which row a balance belongs to: the account row or
     * the character row. The vocabulary is closed, so an unknown owner is a
     * configuration error and never a default.
     */
    public const CURRENCY_OWNERS = ['account', 'character'];

    /**
     * The currency database vocabulary.
     *
     * A currency lives in the game database or in the account database.
     * These are the two logical names; a deployment may also name the
     * physical database instead.
     */
    public const CURRENCY_DATABASES = ['game', 'account'];

    /**
     * Database names a deployment may still carry from an older layout.
     *
     * These are compatibility aliases, not a second vocabulary: each one
     * names one logical database, so a deployment that used one keeps the
     * meaning it had when the mapping was written.
     */
    public const CURRENCY_DATABASE_ALIASES = ['Me_MuOnline' => 'account'];

    /**
     * The logical database a currency belongs to.
     *
     * The canonical words win, then the configured database names, then the
     * documented compatibility aliases. Anything else is refused, because a
     * currency that names a database nobody configured would otherwise be
     * written to a database the operator did not choose.
     *
     * The account name is checked before the game name. A deployment that
     * uses one database for both answers to both, and the account side is
     * the narrower of the two, so it is the one that wins.
     *
     * @throws \DomainException when the value names no known database
     */
    public static function resolveCurrencyDatabase(string $value, string $gameDatabase, string $accountDatabase): string
    {
        $value = trim($value);
        if ($value === '') {
            throw new \DomainException('A commerce currency needs a database: game or account, or the configured database name.');
        }
        $lower = strtolower($value);
        if (in_array($lower, self::CURRENCY_DATABASES, true)) {
            return $lower;
        }
        if ($accountDatabase !== '' && strcasecmp($value, $accountDatabase) === 0) {
            return 'account';
        }
        if ($gameDatabase !== '' && strcasecmp($value, $gameDatabase) === 0) {
            return 'game';
        }
        foreach (self::CURRENCY_DATABASE_ALIASES as $alias => $logical) {
            if (strcasecmp($value, $alias) === 0) {
                return $logical;
            }
        }
        throw new \DomainException('Unknown commerce currency database "'.$value.'". Use game, account, or the configured game or account database name.');
    }

    /**
     * The logical database of a currency, or the value unchanged.
     *
     * A layer that does not know which physical database names are in force
     * cannot refuse an unknown name, and it must not guess one either. This
     * resolves what it can prove and keeps the rest, so the authoritative
     * gate can still refuse it later.
     */
    public static function canonicalCurrencyDatabase(string $value, string $gameDatabase, string $accountDatabase): string
    {
        try {
            return self::resolveCurrencyDatabase($value, $gameDatabase, $accountDatabase);
        } catch (\DomainException $error) {
            return trim($value);
        }
    }

    /**
     * The owner a currency balance belongs to.
     *
     * @throws \DomainException when the value names no known owner
     */
    public static function resolveCurrencyOwner(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            throw new \DomainException('A commerce currency needs an owner: account or character.');
        }
        $lower = strtolower($value);
        if (!in_array($lower, self::CURRENCY_OWNERS, true)) {
            throw new \DomainException('Unknown commerce currency owner "'.$value.'". Use account or character.');
        }
        return $lower;
    }

    public static function defaults(): array
    {
        return ['profile'=>'kayito97k','enabled'=>false,'format_verified'=>false,'allow_unreviewed_serial_allocator'=>false,
            'format_evidence'=>'','item_bytes'=>10,'codec'=>'kayito97k-10',
            'disconnect_grace_seconds'=>60,'mappings'=>[],'currencies'=>[],
            'serial'=>[],'disconnect_procedure'=>[],'offline_activity'=>[], 'subsystems'=>[
                'storage'=>false,'economy'=>false,'recipes'=>false],'codec_layout'=>[],
            // The multi-vault model. The three roles are separate on purpose:
            // the selector says which vault is active, the count says how
            // many the account may use, and neither of them says anything
            // about the extension. Nothing here is inferred from a name.
            'multi_warehouse'=>[
                'model'=>'',
                'state_table'=>'',
                'state_schema'=>'dbo',
                'state_key_column'=>'',
                'active_vault_column'=>null,
                'vault_count_column'=>null,
                'max_vaults'=>5,
                'default_unlocked'=>1,
                'chunking'=>['enabled'=>false,'chunk_slots'=>null],
            ],
            // The warehouse extension is a second 8x15 area inside the same
            // vault. It is an entitlement, it is optional, and it is not
            // another vault. It is off unless the deployment says so.
            'warehouse_extension'=>[
                'supported'=>false,
                'entitlement'=>[
                    'kind'=>'none',
                    'database'=>'game',
                    'schema'=>'dbo',
                    'table'=>'',
                    'key_column'=>'',
                    'value_column'=>'',
                    'expires_column'=>'',
                    'value_means'=>'',
                ],
            ],
            'game_database'=>'MuOnline','account_database'=>'MuOnline',
            'capabilities'=>[],
            'media'=>['max_image_edge'=>\WebEngine\Backend\Commerce\Domain\Items\ItemImageNormalizer::DEFAULT_MAX_EDGE,
                'max_image_bytes'=>\WebEngine\Backend\Commerce\Domain\Items\ItemImageNormalizer::DEFAULT_MAX_BYTES]];
    }

    public static function validate(array $input): array
    {
        foreach(['password','credential','username','host','dsn','SQL_DB_PASS'] as $secret)
            if(array_key_exists($secret,$input))throw new \DomainException('Commerce Core inherits the CMS connection settings.');
        $unknown=array_diff(array_keys($input),array_keys(self::defaults()));
        if($unknown)throw new \DomainException('Unknown Commerce Core setting.');
        $next=array_replace(self::defaults(),$input);
        if(!is_string($next['profile'])||!ProfileVocabulary::isEmulator($next['profile']))throw new \DomainException('Choose a supported adapter preset.');
        foreach(['enabled','format_verified','allow_unreviewed_serial_allocator'] as $key)if(!is_bool($next[$key]))throw new \DomainException('Core switches must be booleans.');
        if(!is_int($next['item_bytes'])||!in_array($next['item_bytes'],[10,16,25,32],true))throw new \DomainException('Choose a supported item byte width.');
        if(!is_string($next['codec'])||!in_array($next['codec'],['kayito97k-10','muemu-16','mudevs-25','custom-32'],true))throw new \DomainException('Choose a supported item codec.');
        if(\WebEngine\Backend\Commerce\Domain\Items\ItemCodecCatalog::width($next['codec'])!==$next['item_bytes'])throw new \DomainException('Codec and item width must agree.');
        if($next['profile']==='kayito97k'&&$next['item_bytes']===32)throw new \DomainException('Kayito does not support the extended 32-byte codec.');
        if(!is_int($next['disconnect_grace_seconds'])||$next['disconnect_grace_seconds']<0||$next['disconnect_grace_seconds']>3600)throw new \DomainException('Disconnect grace must be between 0 and 3600 seconds.');
        if(!is_string($next['format_evidence'])||strlen($next['format_evidence'])>1000||preg_match('/[\x00-\x1f\x7f]/',$next['format_evidence']))throw new \DomainException('Supply valid format-verification evidence.');
        $next['format_evidence']=trim($next['format_evidence']);
        if($next['format_verified']&&$next['format_evidence']==='')throw new \DomainException('Record tested vendor format evidence before verifying an item format.');
        if(!is_string($next['game_database'])||trim($next['game_database'])===''||strlen($next['game_database'])>128)throw new \DomainException('Invalid game database mapping.');
        \WebEngine\Backend\Database\Universal\Commerce\SqlIdentifier::database($next['game_database']);
        $next['game_database']=trim($next['game_database']);
        if(!is_string($next['account_database'])||trim($next['account_database'])===''||strlen($next['account_database'])>128)throw new \DomainException('Invalid account database mapping.');
        \WebEngine\Backend\Database\Universal\Commerce\SqlIdentifier::database($next['account_database']);
        $next['account_database']=trim($next['account_database']);
        if(!is_array($next['media']))throw new \DomainException('Invalid Core media configuration.');
        if(!is_int($next['media']['max_image_edge'])
            ||$next['media']['max_image_edge']<\WebEngine\Backend\Commerce\Domain\Items\ItemImageNormalizer::MIN_MAX_EDGE
            ||$next['media']['max_image_edge']>\WebEngine\Backend\Commerce\Domain\Items\ItemImageNormalizer::MAX_MAX_EDGE)
            throw new \DomainException('The item image edge must be between 64 and 4096 pixels.');
        if(!is_int($next['media']['max_image_bytes'])
            ||$next['media']['max_image_bytes']<\WebEngine\Backend\Commerce\Domain\Items\ItemImageNormalizer::MIN_MAX_BYTES
            ||$next['media']['max_image_bytes']>\WebEngine\Backend\Commerce\Domain\Items\ItemImageNormalizer::MAX_MAX_BYTES)
            throw new \DomainException('The item image size budget must be between 16 KiB and 8 MiB.');
        $next['media']=['max_image_edge'=>$next['media']['max_image_edge'],'max_image_bytes'=>$next['media']['max_image_bytes']];
        foreach(['mappings','currencies','serial','disconnect_procedure','offline_activity','codec_layout','subsystems','multi_warehouse','warehouse_extension'] as $key)
            if(!is_array($next[$key])||count($next[$key])>100)throw new \DomainException('Invalid Core mapping configuration.');
        $next=self::mergeWarehouseVocabulary($next);
        $flags=self::defaults()['subsystems'];
        if(array_diff(array_keys($next['subsystems']),array_keys($flags)))throw new \DomainException('Unknown Core subsystem.');
        foreach($next['subsystems'] as $key=>$value){if(!is_bool($value))throw new \DomainException('Subsystem switches must be booleans.');$flags[$key]=$value;}
        $next['subsystems']=$flags;
        $defaultCurrency=null;
        foreach($next['currencies'] as $code=>&$currency){
            if(!is_string($code)||!preg_match('/\A[A-Z][A-Z0-9_]{0,19}\z/D',$code)||!is_array($currency))throw new \DomainException('Use uppercase currency codes and valid mappings.');
            if(!is_int($currency['maximum']??null)||$currency['maximum']<1||$currency['maximum']>2000000000)throw new \DomainException('Currency maximum must not exceed 2,000,000,000.');
            if(!is_bool($currency['active']??null))throw new \DomainException('Currency activity must be a boolean.');
            // The currency vocabulary belongs to this class, so the settings
            // file, the AdminCP and the adapter cannot disagree about what a
            // currency means. The owner is a closed vocabulary and is always
            // canonical. The database may name the physical database, and
            // this layer does not know which name the CMS configuration
            // will put in force, so a name it cannot resolve is kept as it
            // was written and the adapter decides.
            if(array_key_exists('owner',$currency)){
                if(!is_string($currency['owner']))throw new \DomainException('Invalid commerce currency owner.');
                $currency['owner']=self::resolveCurrencyOwner($currency['owner']);
            }
            if(array_key_exists('database',$currency)){
                if(!is_string($currency['database'])||trim($currency['database'])==='')throw new \DomainException('Invalid commerce currency database.');
                $currency['database']=self::canonicalCurrencyDatabase($currency['database'],(string)$next['game_database'],(string)$next['account_database']);
            }
            if(isset($currency['default'])){
                if(!is_bool($currency['default']))throw new \DomainException('Currency default must be a boolean.');
                if($currency['default']){if($defaultCurrency!==null)throw new \DomainException('Only one currency can be the store default.');$defaultCurrency=$code;}
            }
        }
        unset($currency);
        // Bound deeply nested/untrusted JSON and ensure no credential-shaped keys can hide in it.
        self::inspect($next,0);
        return $next;
    }

    private static function inspect(array $input,int $depth,string $path=''): void
    {
        if($depth>8)throw new \DomainException('Core settings are nested too deeply.');
        foreach($input as $key=>$value){
            $field=$path===''?(string)$key:$path.'.'.$key;
            $vaultColumn=in_array($field,['mappings.warehouse.password','mappings.ext_warehouse.password'],true)&&($value===null||(is_string($value)&&preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,127}\z/D',$value)));
            if(!$vaultColumn&&is_string($key)&&preg_match('/password|passwd|secret|token|credential|^dsn$/i',$key))throw new \DomainException('Credentials cannot be stored in Core configuration.');
            if(is_array($value))self::inspect($value,$depth+1,$field);
            elseif(!is_scalar($value)&&$value!==null)throw new \DomainException('Invalid Core configuration value.');
            elseif(is_string($value)&&strlen($value)>2000)throw new \DomainException('A Core configuration value is too long.');
        }
    }

    /**
     * The multi-vault and extension vocabulary, merged and checked.
     *
     * The two blocks are nested, so a partial configuration keeps the
     * defaults instead of losing them. The three roles stay separate: the
     * active-vault selector, the vault count, and the extension entitlement
     * source. A column is only accepted as one of them when it is declared
     * as one of them.
     */
    private static function mergeWarehouseVocabulary(array $next): array
    {
        $defaults=self::defaults();
        foreach(['multi_warehouse','warehouse_extension'] as $key){
            if(!is_array($next[$key]??null))throw new \DomainException('Invalid Core warehouse configuration.');
            $next[$key]=array_replace($defaults[$key],$next[$key]);
        }
        if(!is_array($next['multi_warehouse']['chunking']??null))throw new \DomainException('Invalid Core chunking contract.');
        $next['multi_warehouse']['chunking']=array_replace($defaults['multi_warehouse']['chunking'],$next['multi_warehouse']['chunking']);
        if(!is_array($next['warehouse_extension']['entitlement']??null))throw new \DomainException('Invalid Core extension entitlement source.');
        $next['warehouse_extension']['entitlement']=array_replace($defaults['warehouse_extension']['entitlement'],$next['warehouse_extension']['entitlement']);

        $multi=$next['multi_warehouse'];
        if(!is_string($multi['model'])||!in_array($multi['model'],['','split_table','single_indexed','blob_array'],true))
            throw new \DomainException('Choose a supported multi-vault storage model.');
        foreach(['state_table','state_key_column'] as $field)
            if(!is_string($multi[$field])||($multi[$field]!==''&&!self::identifier($multi[$field])))
                throw new \DomainException('Invalid multi-vault state mapping.');
        if(!is_string($multi['state_schema'])||!self::identifier($multi['state_schema']))
            throw new \DomainException('Invalid multi-vault state schema.');
        foreach(['active_vault_column','vault_count_column'] as $field)
            if($multi[$field]!==null&&(!is_string($multi[$field])||!self::identifier($multi[$field])))
                throw new \DomainException('Invalid multi-vault column mapping.');
        if(!is_int($multi['max_vaults'])||$multi['max_vaults']<1||$multi['max_vaults']>100)
            throw new \DomainException('The multi-vault limit must be between 1 and 100.');
        if(!is_int($multi['default_unlocked'])||$multi['default_unlocked']<0||$multi['default_unlocked']>100)
            throw new \DomainException('The default unlocked vault count must be between 0 and 100.');
        $multi['chunking']['enabled']=self::switch($multi['chunking']['enabled']??false);
        $chunkSlots=$multi['chunking']['chunk_slots']??null;
        if($chunkSlots!==null&&(!is_int($chunkSlots)||$chunkSlots<1||$chunkSlots>4096))
            throw new \DomainException('The chunking contract must declare a chunk size.');
        if(($multi['chunking']['enabled']??false)===true&&$chunkSlots===null)
            throw new \DomainException('An enabled chunking contract must declare its chunk size.');
        $next['multi_warehouse']=$multi;

        $extension=$next['warehouse_extension'];
        $extension['supported']=self::switch($extension['supported']??false);
        $source=$extension['entitlement'];
        if(!is_string($source['kind'])||!in_array($source['kind'],['none','column'],true))
            throw new \DomainException('Choose a supported extension entitlement source.');
        if(!is_string($source['database'])||!in_array($source['database'],['game','account'],true))
            throw new \DomainException('Invalid extension entitlement database.');
        foreach(['schema','table','key_column','value_column','expires_column'] as $field)
            if(!is_string($source[$field])||($source[$field]!==''&&!self::identifier($source[$field])))
                throw new \DomainException('Invalid extension entitlement mapping.');
        if(!is_string($source['value_means'])||!in_array($source['value_means'],['','enabled'],true))
            throw new \DomainException('The extension entitlement meaning must be reviewed before it is used.');
        if($source['kind']==='column'){
            foreach(['table','key_column','value_column'] as $field)
                if($source[$field]==='')throw new \DomainException('The extension entitlement source is incomplete.');
            if($source['value_means']!=='enabled')
                throw new \DomainException('The extension entitlement meaning must be reviewed before it is used.');
        }
        $next['warehouse_extension']=$extension;
        return $next;
    }

    /**
     * A switch as a boolean, from the shapes a form or a JSON payload use.
     */
    private static function switch($value): bool
    {
        if(is_bool($value))return $value;
        if($value===1||$value==='1'||$value==='true')return true;
        if($value===0||$value==='0'||$value==='false'||$value===''||$value===null)return false;
        throw new \DomainException('Core switches must be booleans.');
    }

    private static function identifier(string $value): bool
    {
        return (bool)preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,127}\z/D',$value);
    }

    /**
     * Refuse to persist a format approval that no evidence supports.
     *
     * The rule applies when an approval is granted or kept, never when
     * settings are read, so an existing deployment keeps working until its
     * operator records the evidence the approval claims. Settings that are
     * not verified are unaffected.
     */
    public static function assertFormatApproval(array $settings): void
    {
        if (empty($settings['format_verified'])) {
            return;
        }
        $evidence=trim((string)($settings['format_evidence']??''));
        if (mb_strlen($evidence) < self::MINIMUM_FORMAT_EVIDENCE) {
            throw new \DomainException('Record the tested vendor format evidence before verifying an item format. The note must describe the tested layout in at least '.self::MINIMUM_FORMAT_EVIDENCE.' characters.');
        }
    }
}
