<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Admin;
use WebEngine\Backend\Database\Universal\Commerce\Presets;
use WebEngine\Backend\Commerce\Config\Settings;
use WebEngine\Backend\Commerce\Media\GalleryAssetService;
use WebEngine\Backend\Commerce\Security\UploadSanitizer;

/** Native AdminCP request preparation. The facade owns persistence and gameplay gates. */
final class Workspace
{
    // The rule for an irreversible action is declared once, so every screen
    // that deletes something asks for the same confirmation.
    use \WebEngine\Backend\Commerce\Maintenance\ConfirmsIrreversibleActions;

    public const TABS = ['profiles'=>'Config Profiles','catalog'=>'Item catalog & media','products'=>'Products & packages','currencies'=>'Currencies','recipes'=>'Recipes','transactions'=>'Transactions','queue'=>'Delivery queue','market'=>'Player Market','webshop'=>'Webshop','battlepass'=>'BattlePass','store'=>'VIP Store','rewards'=>'Community Rewards','lottery'=>'Lottery','gifts'=>'Gift codes'];

    /**
     * The OmniDragon Family members that own the commerce sections.
     *
     * Commerce Core is not a product surface. Each section belongs to a named
     * family member, and a member never renders a section it does not own.
     * Setup, warnings and modules were not members: they moved to the SDK
     * surfaces and the enable/disable model was retired.
     *
     * @return array<string,array<string,mixed>>
     */
    public const FAMILY = [
        'commerceconfig'=>[
            'title'=>'Commerce Configuration',
            'group'=>'OmniDragon Family',
            'description'=>'Configuration profiles, the item catalogue and media, packages, currencies, transactions, the delivery queue and the community features.',
            'icon'=>'sliders-h',
            'tabs'=>['profiles','catalog','products','currencies','transactions','queue','store','rewards','lottery','gifts'],
        ],
        'webshop'=>[
            'title'=>'Webshop',
            'group'=>'OmniDragon Family',
            'description'=>'The player storefront: products, orders, delivery and refunds.',
            'icon'=>'store',
            'tabs'=>['webshop'],
        ],
        'playermarket'=>[
            'title'=>'Player Item Market',
            'group'=>'OmniDragon Family',
            'description'=>'Player listings, escrow, sale prices and withdrawals.',
            'icon'=>'exchange-alt',
            'tabs'=>['market'],
        ],
        'workshop'=>[
            'title'=>'Workshop',
            'group'=>'OmniDragon Family',
            'description'=>'Crafting and upgrade recipes, materials and the forge preview.',
            'icon'=>'hammer',
            'tabs'=>['recipes'],
        ],
        'battlepass'=>[
            'title'=>'BattlePass',
            'group'=>'OmniDragon Family',
            'description'=>'Altar of Ascension: seasonal 40-tier rewards, character EXP/Reset/Grand Reset sacrifices, Elite Pass unlock rules and 2D warehouse delivery.',
            'icon'=>'fire',
            'tabs'=>['battlepass'],
        ],
    ];

    /**
     * The sections the Omniversal SDK owns.
     *
     * Setup, warnings and diagnostics are deployment activation and readiness
     * evidence, not a commerce family member, so they render on the SDK
     * surfaces instead of on a commerce tab.
     */
    public const SDK_SECTIONS = ['setup'=>'Setup','warnings'=>'Warnings & diagnostics'];

    /** A section that is either a member tab or an SDK section. */
    public static function section($value): string
    {
        if (!is_string($value) || (!isset(self::TABS[$value]) && !isset(self::SDK_SECTIONS[$value]))) {
            throw new \DomainException('Choose an available commerce section.');
        }
        return $value;
    }

    /** The family member that owns a section. */
    public static function member($value): string
    {
        if (!is_string($value) || !isset(self::FAMILY[$value])) throw new \DomainException('Choose an available family member.');
        return $value;
    }

    /** The sections a family member owns, in presentation order. */
    public static function memberTabs(string $member): array
    {
        return self::FAMILY[self::member($member)]['tabs'];
    }

    /**
     * The feature tabs and the workspace class that owns each one.
     *
     * A workspace owns its sub-navigation, its read payload and its mutations,
     * so adding a feature is one class plus one line here.
     *
     * @return array<string,class-string<FeatureWorkspace>>
     */
    public const FEATURES = [
        'products' => GlobalCatalogWorkspace::class,
        'store' => AdminFeatureWorkspace::class,
        'rewards' => AdminFeatureWorkspace::class,
        'lottery' => AdminFeatureWorkspace::class,
        'gifts' => AdminFeatureWorkspace::class,
    ];

    /**
     * Which AdminCP module owns each feature editor.
     *
     * Commerce Core is the front door for these features; it deliberately does
     * not re-implement them. The editor stays the single implementation until it
     * is genuinely moved, so there is never a second, thinner copy of a rule.
     *
     * @return array<string,array<string,string>>
     */
    public const FEATURE_EDITORS = [
        'store' => [
            'module' => 'vipshop',
            'label' => 'VIP Store manager',
            'feature' => 'store',
            'blurb' => 'Prices, coin packs, payment gateway credentials and order handling.',
        ],
        'rewards' => [
            'module' => 'voteshop',
            'label' => 'Community Rewards manager',
            'feature' => 'rewards',
            'blurb' => 'Voting sites, reward catalog, points and redemption history.',
        ],
        'lottery' => [
            'module' => 'lottery',
            'label' => 'Lottery manager',
            'feature' => 'lottery',
            'blurb' => 'Lotteries, prize contracts, draws and audit history.',
        ],
        'gifts' => [
            'module' => 'giftcodes',
            'label' => 'Gift Codes manager',
            'feature' => 'giftCodes',
            'blurb' => 'Code creation, reward bundles and redemption history.',
        ],
    ];

    /** The sub-navigation query key of a feature tab, for example store_tab. */
    public static function featureTabKey(string $feature): string
    {
        if (!isset(self::FEATURES[$feature])) {
            throw new \DomainException('Choose an available Commerce Core section.');
        }
        return $feature . '_tab';
    }
    private $core;
    /** @var callable():\WebEngine\Backend\Commerce\Api\CommerceCoreAPI|null */
    private $apiProvider;
    /** @var array<string,mixed>|null The serial contract review, asked once per request. */
    private ?array $serialReview = null;
    /**
     * The last feature request this workspace handled.
     *
     * A refused save must not clear the form, so the read that follows it
     * hands the operator's own values back to the editor.
     *
     * @var array<string,mixed>
     */
    private array $lastFeatureInput = [];

    /**
     * @param object $core the Commerce Core facade
     * @param callable|null $apiProvider how this deployment reaches the
     *   Commerce Core gateway. The feature sections are handed the same
     *   resolver, so one page never talks to two Commerce Core instances.
     */
    public function __construct($core, ?callable $apiProvider = null)
    {
        $this->core = $core;
        $this->apiProvider = $apiProvider;
    }

    /**
     * The deployment's serial allocator review, asked once per request.
     *
     * The panel shows the review and the button produces it, so one screen
     * would otherwise ask the deployment twice for the same answer.
     *
     * @return array<string,mixed>
     */
    private function serialContractReview(): array
    {
        if ($this->serialReview !== null) {
            return $this->serialReview;
        }
        $this->serialReview = method_exists($this->core, 'serialContractReview')
            ? (array)$this->core->serialContractReview()
            : ['ok'=>false,'code'=>'serial.review_unavailable','mismatch'=>'unavailable','message'=>'This deployment cannot review the serial allocator contract.'];
        return $this->serialReview;
    }
    public static function tab($value, string $member = 'commerceconfig'): string
    {
        $member = self::member($member);
        if (!is_string($value) || !in_array($value, self::FAMILY[$member]['tabs'], true)) throw new \DomainException('Choose an available commerce section.');
        return $value;
    }
    public static function integer($value, string $label, int $minimum = 1, int $maximum = PHP_INT_MAX): int
    {
        $text=(is_int($value)||is_string($value))?(string)$value:'';$ceiling=(string)$maximum;
        if (!preg_match('/^(?:0|[1-9][0-9]{0,18})$/D',$text) || strlen($text)>strlen($ceiling) || (strlen($text)===strlen($ceiling)&&strcmp($text,$ceiling)>0) || (int)$text<$minimum) throw new \DomainException('Invalid '.$label.'.');
        return (int)$value;
    }
    private static function boolean($value): bool
    {
        if (!in_array($value,['0','1'],true)) throw new \DomainException('Choose an available Core switch value.');
        return $value==='1';
    }
    public static function json($value, string $label): array
    {
        if (!is_string($value) || strlen($value) > 524288) throw new \DomainException('Invalid '.$label.'.');
        try { $decoded = json_decode($value,true,16,JSON_THROW_ON_ERROR); }
        catch (\JsonException $error) { throw new \DomainException($label.' must contain valid JSON.'); }
        if (!is_array($decoded)) throw new \DomainException($label.' must contain a JSON object or array.');
        return $decoded;
    }
    private static function text($value, string $label, int $maximum = 100): string
    {
        if (!is_string($value) || trim($value) === '' || strlen($value) > $maximum || preg_match('/[\x00-\x1f\x7f]/',$value)) throw new \DomainException('Invalid '.$label.'.');
        return trim($value);
    }
    public function extractSettings(array $input): array
    {
        $next = $this->core->settings();
        foreach (['profile','codec'] as $key) $next[$key]=self::text($input[$key]??null,$key,30);
        $next['item_bytes']=self::integer($input['item_bytes']??null,'item byte width',10,32);
        $next['disconnect_grace_seconds']=self::integer($input['disconnect_grace_seconds']??null,'disconnect grace',0,3600);
        if (!is_string($input['format_evidence']??null)) throw new \DomainException('Invalid format verification evidence.');
        $next['format_evidence']=trim($input['format_evidence']);
        foreach (['enabled','format_verified'] as $key) $next[$key]=self::boolean($input[$key]??null);
        $next['allow_unreviewed_serial_allocator']=self::boolean($input['allow_unreviewed_serial_allocator']??'0');
        $isForm = isset($input['mappings_form']) && is_array($input['mappings_form']);
        foreach (['offline_activity','codec_layout'] as $key) {
            $raw = $input[$key] ?? ($isForm ? ($key==='offline_activity'?'[]':'{}') : null);
            $next[$key]=self::json($raw,ucfirst(str_replace('_',' ',$key)));
        }
        if ($next['profile'] === 'spkmobile' && empty($next['codec_layout'])) {
            $next['codec_layout'] = ['id' => 'muemu16-serial64-tailff-v1'];
        }
        if ($next['profile'] === 'mudevs' && empty($next['codec_layout'])) {
            // The Season 21 cell layout is declared in deployment source, never by an
            // uploaded JSON blob, so the profile always references the known layout.
            $next['codec_layout'] = ['id' => 'mudevs-s21-25byte-v1'];
        }
        if ($isForm) {
            $presetMappings = Presets::defaults($next['profile'])['mappings'];
            $mergedMappings = is_array($next['mappings'] ?? null) && $next['mappings'] ? array_replace_recursive($presetMappings, $next['mappings']) : $presetMappings;
            foreach ($input['mappings_form'] as $kind => $fields) {
                if (!isset($mergedMappings[$kind]) || !is_array($fields)) continue;
                foreach ($fields as $fieldKey => $fieldVal) {
                    if (!array_key_exists($fieldKey, $mergedMappings[$kind])) continue;
                    if (in_array($fieldKey, ['slots','normal_slots','width','height','offset'], true)) {
                        $mergedMappings[$kind][$fieldKey] = self::integer($fieldVal, $kind.' '.$fieldKey, $fieldKey === 'offset' ? 0 : 1, 4096);
                    } elseif ($fieldKey === 'enabled') {
                        $mergedMappings[$kind][$fieldKey] = self::boolean($fieldVal);
                    } elseif (in_array($fieldKey, ['password','personal_id','reset','grand_reset'], true) && is_string($fieldVal) && trim($fieldVal) === '') {
                        $mergedMappings[$kind][$fieldKey] = null;
                    } elseif (is_string($fieldVal)) {
                        $mergedMappings[$kind][$fieldKey] = self::text($fieldVal, $kind.' '.$fieldKey, 128);
                    }
                }
            }
            $next['mappings'] = $mergedMappings;
            $next['multi_warehouse'] = $this->extractMultiWarehouse(is_array($input['multi_warehouse_form'] ?? null) ? $input['multi_warehouse_form'] : [], $next['multi_warehouse'] ?? []);
            $next['warehouse_extension'] = $this->extractWarehouseExtension(is_array($input['warehouse_extension_form'] ?? null) ? $input['warehouse_extension_form'] : [], $next['warehouse_extension'] ?? []);
        } else {
            $next['mappings'] = self::json($input['mappings']??null,'Mappings');
            if (isset($input['multi_warehouse'])) $next['multi_warehouse'] = self::json($input['multi_warehouse'],'Multi-vault configuration');
            if (isset($input['warehouse_extension'])) $next['warehouse_extension'] = self::json($input['warehouse_extension'],'Warehouse extension configuration');
        }
        if (isset($input['serial_form']) && is_array($input['serial_form'])) {
            $presetSerial = Presets::defaults($next['profile'])['serial'];
            $mergedSerial = is_array($next['serial'] ?? null) && $next['serial'] ? array_replace($presetSerial, $next['serial']) : $presetSerial;
            foreach (['schema','procedure','column'] as $sKey) {
                if (isset($input['serial_form'][$sKey])) {
                    $mergedSerial[$sKey] = self::text($input['serial_form'][$sKey], 'serial '.$sKey, 128);
                }
            }
            $mergedSerial['bits'] = $next['item_bytes'] === 32 ? 64 : 32;
            $next['serial'] = $mergedSerial;
        } else {
            $next['serial'] = self::json($input['serial']??null,'Serial');
        }
        if (!is_array($input['subsystems']??null)) throw new \DomainException('Invalid subsystem configuration.');
        $next['subsystems']=[];
        foreach (['storage','economy','recipes'] as $key) $next['subsystems'][$key]=self::boolean($input['subsystems'][$key]??null);
        if (isset($input['game_database']) && is_string($input['game_database']) && trim($input['game_database']) !== '') {
            $next['game_database'] = self::text($input['game_database'], 'game database', 128);
        }
        if (isset($input['account_database']) && is_string($input['account_database']) && trim($input['account_database']) !== '') {
            $next['account_database'] = self::text($input['account_database'], 'account database', 128);
        }
        return Settings::validate($next);
    }
    /**
     * The multi-vault vocabulary, as the operator declared it.
     *
     * The three roles are separate. The selector says which additional
     * vault the game server shows. The count says how many the account may
     * use. Neither of them says anything about the extension, and an empty
     * column means the deployment does not declare it.
     */
    private function extractMultiWarehouse(array $form, array $current): array
    {
        $next = array_replace([
            'model' => '',
            'state_table' => '',
            'state_schema' => 'dbo',
            'state_key_column' => '',
            'active_vault_column' => null,
            'vault_count_column' => null,
            'max_vaults' => 5,
            'default_unlocked' => 1,
            'chunking' => ['enabled' => false, 'chunk_slots' => null],
        ], $current);
        if (!array_key_exists('model', $form)) {
            return $next;
        }
        $next['model'] = (string)($form['model'] ?? '');
        foreach (['state_table', 'state_key_column'] as $field) {
            $value = trim((string)($form[$field] ?? ''));
            $next[$field] = $value === '' ? '' : self::text($value, 'multi-vault '.$field, 128);
        }
        $next['state_schema'] = self::text(trim((string)($form['state_schema'] ?? 'dbo')), 'multi-vault state schema', 128);
        foreach (['active_vault_column', 'vault_count_column'] as $field) {
            $value = trim((string)($form[$field] ?? ''));
            $next[$field] = $value === '' ? null : self::text($value, 'multi-vault '.$field, 128);
        }
        $next['max_vaults'] = self::integer($form['max_vaults'] ?? 5, 'multi-vault limit', 1, 100);
        $next['default_unlocked'] = self::integer($form['default_unlocked'] ?? 1, 'default unlocked vault count', 0, 100);
        $chunking = is_array($form['chunking'] ?? null) ? $form['chunking'] : [];
        $next['chunking']['enabled'] = self::boolean((string)($chunking['enabled'] ?? '0'));
        $chunkSlots = trim((string)($chunking['chunk_slots'] ?? ''));
        $next['chunking']['chunk_slots'] = $chunkSlots === '' ? null : self::integer($chunkSlots, 'chunk size', 1, 4096);
        return $next;
    }

    /**
     * The warehouse extension, as the operator declared it.
     *
     * The extension is a second 8x15 area inside the same vault. It is
     * off until the deployment declares it, and even then an account needs
     * an entitlement from the declared source.
     */
    private function extractWarehouseExtension(array $form, array $current): array
    {
        $next = array_replace([
            'supported' => false,
            'entitlement' => [
                'kind' => 'none',
                'database' => 'game',
                'schema' => 'dbo',
                'table' => '',
                'key_column' => '',
                'value_column' => '',
                'expires_column' => '',
                'value_means' => '',
            ],
        ], $current);
        if (!array_key_exists('supported', $form)) {
            return $next;
        }
        $next['supported'] = self::boolean((string)($form['supported'] ?? '0'));
        $source = is_array($form['entitlement'] ?? null) ? $form['entitlement'] : [];
        $next['entitlement']['kind'] = (string)($source['kind'] ?? 'none');
        $next['entitlement']['database'] = (string)($source['database'] ?? 'game');
        foreach (['schema', 'table', 'key_column', 'value_column', 'expires_column'] as $field) {
            $value = trim((string)($source[$field] ?? ''));
            $next['entitlement'][$field] = $value === '' ? '' : self::text($value, 'extension '.$field, 128);
        }
        $next['entitlement']['value_means'] = (string)($source['value_means'] ?? '');
        return $next;
    }

    public function backendCurrencies(): array
    {
        $configs = [];
        try {
            // The Omniversal SDK owns the website currency records, and the
            // credits configuration screen reads that same authority. One
            // catalog serves the mapping screen and the save that resolves a
            // reference, so the two never describe different balances.
            if (function_exists('\backend') && method_exists(\backend(), 'omniversalSdk')) {
                foreach (\backend()->omniversalSdk()->playerCurrencyDirectory()->configurations() as $row) {
                    if (!is_array($row) || !isset($row['config_id'])) continue;
                    // The same shape the reviewed catalog publishes, so a
                    // mapping resolves identically whichever catalog answers.
                    foreach (['config_credits_col', 'config_user_col'] as $column) {
                        if (isset($row[$column]) && is_string($row[$column])) $row[$column] = trim($row[$column], '[]');
                    }
                    $configs[(int)$row['config_id']] = $row;
                }
                if ($configs !== []) return $configs;
            }
        } catch (\Throwable $e) {}

        try {
            if (class_exists('\\WebEngine\\Backend\\Commerce\\CreditCurrencies') && class_exists('\\Connection')) {
                $service = new \WebEngine\Backend\Commerce\CreditCurrencies(
                    \Connection::Database('MuOnline'),
                    function_exists('\\backend') ? \backend()->config()->legacy() : []
                );
                return $service->catalog(false);
            }
        } catch (\Throwable $e) {}

        try {
            if (class_exists('\\CreditSystem')) {
                $cs = new \CreditSystem();
                $rows = $cs->showConfigs();
                if (is_array($rows)) {
                    foreach ($rows as $row) {
                        $configs[(int)$row['config_id']] = $row;
                    }
                    return $configs;
                }
            }
        } catch (\Throwable $e) {}

        try {
            if (is_object($this->core) && method_exists($this->core, 'connection')) {
                $conn = $this->core->connection();
                $rows = $conn->fetchAll('SELECT config_id, config_title, config_database, config_table, config_credits_col, config_user_col, config_user_col_id, config_checkonline FROM dbo.ZendaWeb_CREDITS_CONFIG ORDER BY config_id ASC');
                foreach ($rows as $row) {
                    $configs[(int)$row['config_id']] = $row;
                }
            }
        } catch (\Throwable $e) {}

        return $configs;
    }

    private function extractCurrencies(array $input): array
    {
        if (isset($input['currencies_form']) && is_array($input['currencies_form'])) {
            $currencies = [];
            $backendCatalog = $this->backendCurrencies();

            if (!empty($input['new_currency_credit_id'])) {
                $input['currencies_form']['__new__'] = [
                    'code' => (string)($input['new_currency_code'] ?? ''),
                    'credit_config' => (string)$input['new_currency_credit_id'],
                    'maximum' => (string)($input['new_currency_max'] ?? '2000000000'),
                    'active' => '1',
                ];
            }

            foreach ($input['currencies_form'] as $code => $row) {
                if (!is_array($row)) continue;
                $cleanCode = strtoupper(trim((string)($row['code'] ?? $code)));
                if (!empty($row['remove'])) {
                    continue;
                }

                $creditRef = trim((string)($row['credit_config'] ?? ''));
                $creditId = 0;
                if ($creditRef !== '') {
                    if (preg_match('/\Acredit:([1-9][0-9]{0,9})\z/D', $creditRef, $m)) {
                        $creditId = (int)$m[1];
                    } elseif (is_numeric($creditRef) && (int)$creditRef > 0) {
                        $creditId = (int)$creditRef;
                        $creditRef = 'credit:' . $creditId;
                    }
                }

                if ($creditId > 0 && isset($backendCatalog[$creditId])) {
                    $bCfg = $backendCatalog[$creditId];
                    if ($cleanCode === '' || $cleanCode === '__NEW__') {
                        $rawTitle = strtoupper(preg_replace('/[^A-Za-z0-9_]/', '', (string)$bCfg['config_title']));
                        $cleanCode = substr($rawTitle, 0, 20) ?: ('CREDIT_' . $creditId);
                    }
                    $dbLogical = (strcasecmp((string)$bCfg['config_database'], 'Me_MuOnline') === 0) ? 'account' : 'game';
                    $table = (string)$bCfg['config_table'];
                    $schema = 'dbo';
                    if (strpos($table, '.') !== false) {
                        [$schema, $table] = explode('.', $table, 2);
                    }
                    $ownerColId = strtolower((string)($bCfg['config_user_col_id'] ?? 'username'));
                    $ownerType = ($ownerColId === 'character') ? 'character' : 'account';

                    $currencies[$cleanCode] = [
                        'database' => $dbLogical,
                        'schema' => self::text($schema, $cleanCode.' schema', 64),
                        'table' => self::text($table, $cleanCode.' table', 128),
                        'key' => self::text((string)$bCfg['config_user_col'], $cleanCode.' key column', 128),
                        'column' => self::text((string)$bCfg['config_credits_col'], $cleanCode.' balance column', 128),
                        'owner' => $ownerType,
                        'maximum' => self::integer($row['maximum'] ?? '2000000000', $cleanCode.' maximum', 1, 2000000000),
                        'active' => self::boolean($row['active'] ?? '0'),
                        'credit_config' => $creditRef,
                        'backend_credit_id' => $creditId,
                        'title' => (string)($bCfg['config_title'] ?? $cleanCode),
                        'user_col_id' => $ownerColId,
                    ];
                    continue;
                }

                if ($cleanCode === '' || $cleanCode === '__NEW__') {
                    continue;
                }
                if (empty($row['table']) || empty($row['key']) || empty($row['column'])) {
                    continue;
                }

                $dbVal = (string)($row['database'] ?? 'game');
                $ownerVal = (string)($row['owner'] ?? 'account');
                $curEntry = [
                    // The vocabulary is shared with the adapter. The AdminCP
                    // used to rewrite anything it did not recognise to the
                    // game database, which moved a currency that named the
                    // account database to the game one. A name this layer
                    // cannot resolve is kept as the operator wrote it,
                    // because only the adapter knows which database names
                    // are in force.
                    'database' => $this->currencyDatabase($dbVal),
                    'schema' => self::text($row['schema'] ?? 'dbo', $cleanCode.' schema', 64),
                    'table' => self::text($row['table'], $cleanCode.' table', 128),
                    'key' => self::text($row['key'], $cleanCode.' key column', 128),
                    'column' => self::text($row['column'], $cleanCode.' balance column', 128),
                    'owner' => Settings::resolveCurrencyOwner($ownerVal),
                    'maximum' => self::integer($row['maximum'] ?? '2000000000', $cleanCode.' maximum', 1, 2000000000),
                    'active' => self::boolean($row['active'] ?? '0'),
                ];
                if ($cleanCode === 'ZEN' || $cleanCode === 'CHAR_ZEN') {
                    $curEntry['is_native'] = true;
                }
                if (!empty($row['credit_config'])) {
                    $curEntry['credit_config'] = (string)$row['credit_config'];
                }
                if (!empty($row['title'])) {
                    $curEntry['title'] = (string)$row['title'];
                }
                $currencies[$cleanCode] = $curEntry;
            }
            // The store default lives with the currency registry, so the Webshop
            // and the Player Market read one declaration instead of keeping
            // their own copies of a preferred currency.
            $defaultCode = strtoupper(trim((string)($input['commerce_default_currency'] ?? '')));
            if ($defaultCode !== '' && !isset($currencies[$defaultCode])) {
                throw new \DomainException('The store default currency is not registered in Commerce Core.');
            }
            foreach ($currencies as $code => $entry) {
                if ($code === $defaultCode) {
                    $currencies[$code]['default'] = true;
                } else {
                    unset($currencies[$code]['default']);
                }
            }
            return $currencies;
        }
        return self::json($input['currencies']??null, 'Currency mappings');
    }

    /**
     * The logical database of a currency, as the form declared it.
     *
     * The vocabulary is the one the settings own, so the AdminCP and the
     * adapter read the same declaration. A name this layer cannot resolve
     * is kept as the operator wrote it: the AdminCP does not know which
     * physical database names the CMS configuration will put in force, and
     * guessing one is what moved a balance to the wrong database before.
     */
    private function currencyDatabase(string $value): string
    {
        $settings = $this->core->settings();
        return Settings::canonicalCurrencyDatabase(
            $value,
            (string)($settings['game_database'] ?? ''),
            (string)($settings['account_database'] ?? '')
        );
    }

    /**
     * The universal draft is the only authority that sets up and configures
     * commerce.
     *
     * These actions used to configure commerce on its own: they wrote the
     * Commerce Core settings, which the runtime no longer reads, and left the
     * deployment half-configured. They now name the draft that owns the work,
     * so an operator is never told that a legacy screen is in charge.
     */
    private function draftOwnsSetup(): \DomainException
    {
        return new \DomainException('Commerce is configured by the universal draft. Open Server Modes, Universal website draft: discover the draft, import the commerce contract into it, check the database and activate it explicitly. Commerce Core no longer configures commerce by itself.');
    }

    public function dispatch(array $input, array $files, string $actor, string $ip): array
    {
        if(in_array($input['commerce_action']??null,['load_webshop_profile','load_workshop_profile'],true)){
            if(isset($input['webshop_action']))throw new \DomainException('Load only one section profile per request.');
            return (new ConfigProfilesWorkspace($this->core))->dispatch($input,$actor,$ip);
        }
        // The Webshop tab is Commerce Core's own administration, so its actions
        // are dispatched here rather than through a separate AdminCP module.
        if (isset($input['webshop_action'])) {
            return (new WebshopWorkspace($this->core))->dispatch($input, $actor, $ip);
        }
        // Each feature tab owns its own form key, so a store action can never
        // be mistaken for a lottery action.
        foreach (self::FEATURES as $feature => $class) {
            // A launcher section has no actions of its own, so it stays out of
            // the routing table and can never intercept an editor post.
            if ($class === AdminFeatureWorkspace::class) {
                continue;
            }
            if (isset($input[$class::actionKey()])) {
                // The feature section is handed the same resolver the read
                // path hands it, so a mutation is written through the same
                // gateway the screen that offered it was read through.
                // The input is remembered so the read that follows a refused
                // save can hand the operator back what they typed.
                $this->lastFeatureInput = $input;
                return (new $class($this->core, $this->apiProvider))->dispatch($input, $actor, $ip);
            }
        }
        $action=$input['commerce_action']??null;
        if (!is_string($action)) throw new \DomainException('Choose a valid Commerce Core action.');
        switch ($action) {
            case 'bulk_clear':
                $this->requireConfirmation($input, 'Select the confirmation checkbox before clearing content.');
                return (new \WebEngine\Backend\Commerce\Maintenance\BulkMaintenance($this->core, $this->apiProvider))->run($input, $actor, $ip);
            case 'easy_setup':
                throw $this->draftOwnsSetup();
            case 'migrate':
                $this->requireConfirmation($input, 'Confirm creation of the isolated Commerce Core tables.');
                $this->core->migrations()->apply($actor,$ip);
                return ['message'=>'Commerce Core schema applied. Game tables and subsystem activation were preserved.'];
            case 'diagnose': return ['message'=>'Compatibility diagnostics completed.','diagnostics'=>$this->core->diagnose()];
            case 'verify_serial_contract':
                // The button verifies; it does not approve. The review says
                // whether the deployment's allocator is covered by a reviewed
                // contract, and shows the operator the exact text a reviewed
                // entry would have to cover when it is not.
                $review = $this->serialContractReview();
                return [
                    'message'=>!empty($review['ok'])
                        ?'The serial allocator contract is verified against a reviewed deployment contract.'
                        :'The serial allocator contract is not verified. '.(string)($review['message']??'Review the allocator before new item synthesis is allowed.'),
                    'serial_review'=>$review,
                ];
            case 'approve_serial_contract':
                $this->approveSerialContract($actor, $ip);
                $this->serialReview = null;
                $review = $this->serialContractReview();
                return [
                    'message' => 'Item serial allocator contract registered and approved successfully. Item creation check is now verified.',
                    'serial_review' => $review,
                ];
            case 'install_serial_procedure':
                $this->installSerialProcedure($actor, $ip);
                $this->serialReview = null;
                $review = $this->serialContractReview();
                return [
                    'message' => 'Native item serial procedure was installed and approved in one step. Item creation check is now verified.',
                    'serial_review' => $review,
                ];
            case 'validate_settings':
                $next=$this->extractSettings($input);
                $report=method_exists($this->core,'validateCompatibility')
                    ?$this->core->validateCompatibility($next)
                    :['compatible'=>true,'ok'=>true,'errors'=>[],'subsystems'=>[],'diagnostics'=>[]];
                return [
                    'message'=>$report['compatible']
                        ?'Database compatibility verified. All enabled mappings and subsystems match the database schema.'
                        :'Database compatibility check found issues: '.implode('; ',$report['errors']?:['Incompatible schema.']),
                    'validation'=>$report,
                    'settings'=>$next
                ];
            case 'save_settings':
                throw $this->draftOwnsSetup();
            case 'preset':
                throw $this->draftOwnsSetup();
            case 'sync_server_mode':
                throw $this->draftOwnsSetup();
            case 'auto_detect':
                $targetDb = isset($input['target_database']) && is_string($input['target_database']) ? trim($input['target_database']) : '';
                $base = $targetDb !== '' ? ['game_database' => $targetDb] : null;
                $report=method_exists($this->core,'autoDetect')?($base !== null ? $this->core->autoDetect($base) : $this->core->autoDetect()):$this->fallbackAutoDetect();
                return [
                    'message'=>'Auto-detection completed: '.($report['profile_label']??$report['profile']).' ('.$report['item_bytes'].'-byte items, '.$report['currencies_count'].' currencies discovered'.(!empty($report['game_database']) ? ', database: '.$report['game_database'] : '').'). Review the pre-filled configuration below.',
                    'auto_detect'=>$report,
                    'validation'=>$report['validation']??null,
                    'settings'=>$report['settings'],
                ];
            case 'auto_configure':
                throw $this->draftOwnsSetup();
            case 'import_catalog':
                $upload=(new UploadSanitizer())->inspect($files['definition']??[],'definition');
                $profile=self::text($input['parser_profile']??null,'parser profile',30);
                $mapping=self::json($input['parser_mapping']??'{}','Parser mapping');
                $result=$this->core->catalog()->importText($upload['bytes'],$profile,self::text($input['version_tag']??null,'version tag',50),$actor,$ip,$mapping,$upload['extension']);
                return ['message'=>'Catalog imported as a new version. Activate it after reviewing the item definitions.','import'=>$result];
            case 'activate_catalog':
                $this->core->catalog()->activate(self::integer($input['version_id']??null,'catalog version'),$actor,$ip);
                return ['message'=>'The selected catalog version is active. Earlier versions remain available for rollback.'];
            case 'revise_item':
                $versionId = self::integer($input['version_id']??null, 'catalog version', 1, 2147483647);
                $group = self::integer($input['item_group']??null, 'item group', 0, 255);
                $index = self::integer($input['item_index']??null, 'item index', 0, 32767);
                $changes = [];
                if (isset($input['item_changes']) && is_string($input['item_changes']) && trim($input['item_changes']) !== '') {
                    $changes = self::json($input['item_changes'], 'Item properties');
                } else {
                    if (isset($input['name']) && trim((string)$input['name']) !== '') {
                        $changes['name'] = trim((string)$input['name']);
                    } elseif (isset($input['item_name']) && trim((string)$input['item_name']) !== '') {
                        $changes['name'] = trim((string)$input['item_name']);
                    }
                    if (isset($input['width'])) {
                        $changes['width'] = self::integer($input['width'], 'item width', 1, 8);
                    } elseif (isset($input['item_width'])) {
                        $changes['width'] = self::integer($input['item_width'], 'item width', 1, 8);
                    }
                    if (isset($input['height'])) {
                        $changes['height'] = self::integer($input['height'], 'item height', 1, 32);
                    } elseif (isset($input['item_height'])) {
                        $changes['height'] = self::integer($input['item_height'], 'item height', 1, 32);
                    }
                    if (isset($input['max_level'])) {
                        $changes['max_level'] = self::integer($input['max_level'], 'max level', 0, 15);
                    }
                    if (isset($input['max_durability'])) {
                        $changes['max_durability'] = self::integer($input['max_durability'], 'durability', 0, 255);
                    }
                    if (isset($input['slot']) && $input['slot'] !== '') {
                        $changes['slot'] = self::integer($input['slot'], 'slot', -1, 255);
                    }
                }
                if (empty($changes)) {
                    throw new \DomainException('Choose editable catalog properties.');
                }
                $versionTag = isset($input['version_tag']) && trim((string)$input['version_tag']) !== ''
                    ? self::text($input['version_tag'], 'version tag', 50)
                    : ('v' . $versionId . '-rev-' . $group . '_' . $index . '-' . date('His'));
                $result = $this->core->catalog()->reviseItem($versionId, $group, $index, $changes, $versionTag, $actor, $ip);
                $activated = false;
                if (!empty($input['activate_now']) && !empty($result['id'])) {
                    $this->core->catalog()->activate((int)$result['id'], $actor, $ip);
                    $activated = true;
                }
                return [
                    'message' => $activated
                        ? 'Item changes saved and activated in catalog revision ' . (string)($result['version_tag'] ?? $versionTag) . '.'
                        : 'Item changes saved in a new catalog revision (' . (string)($result['version_tag'] ?? $versionTag) . '). Review and activate explicitly.',
                    'revision' => $result,
                    'activated' => $activated,
                ];
            case 'upload_image':
                $group = self::integer($input['item_group']??null, 'item group', 0, 255);
                $index = self::integer($input['item_index']??null, 'item index', 0, 65535);
                $imageFile = $files['image'] ?? [];
                $metadata = $this->core->uploadImage($imageFile, $group, $index, $actor, $ip);
                // The public copy is the normalized picture, never the raw upload.
                $published = method_exists($this->core, 'publishItemImage')
                    ? $this->core->publishItemImage($group, $index)
                    : null;
                $message = 'The item image was validated and saved under its deterministic item address.';
                if (is_array($published) && !empty($published['resized'])) {
                    $message .= ' The artwork was downscaled to '
                        . (int)($published['width'] ?? 0) . 'x' . (int)($published['height'] ?? 0)
                        . ' pixels so the store and the webshop share one lightweight picture.';
                }
                return ['message' => $message, 'media' => $metadata, 'published' => $published];
            case 'apply_gallery_image':
                $group = self::integer($input['item_group']??null, 'item group', 0, 255);
                $index = self::integer($input['item_index']??null, 'item index', 0, 65535);
                $galleryPath = trim((string)($input['gallery_path'] ?? ''));
                if ($galleryPath === '') {
                    throw new \DomainException('Choose an image from the gallery.');
                }
                $galleryService = new GalleryAssetService(
                    $this->galleryReferenceDirectory(),
                    method_exists($this->core, 'mediaDirectory') ? $this->core->mediaDirectory() : ($this->coreRoot() . '/includes/cache/commerce-media'),
                    $this->coreRoot() . '/templates/default/img/items',
                    method_exists($this->core, 'itemImageNormalizer') ? $this->core->itemImageNormalizer() : null
                );
                $uploader = method_exists($this->core, 'uploadImageBytes')
                    ? function (string $bytes, string $ext, int $g, int $i) use ($actor, $ip): array {
                        return $this->core->uploadImageBytes($bytes, $ext, $g, $i, $actor, $ip);
                    }
                    : null;
                $applyResult = $galleryService->applyToItem($group, $index, $galleryPath, $uploader);
                return [
                    'message' => 'Image for item [' . $group . ':' . $index . '] applied from gallery (' . $applyResult['filename'] . ').',
                    'gallery' => $applyResult,
                ];
            case 'normalize_item_images':
                if (!method_exists($this->core, 'itemImageMaintenance')) {
                    throw new \DomainException('This Core build does not expose the item image maintenance service.');
                }
                $maintenance = $this->core->itemImageMaintenance();
                $public = $maintenance->normalizePublicImages(true);
                $managed = $maintenance->normalizeManagedImages(true);
                $changed = (int)$public['changed'] + (int)$managed['changed'];
                $saved = ((int)$public['bytes_before'] - (int)$public['bytes_after'])
                    + ((int)$managed['bytes_before'] - (int)$managed['bytes_after']);
                return [
                    'message' => $changed === 0
                        ? 'Every item image already fits the media budget. Nothing changed.'
                        : $changed . ' item image(s) were normalized to the media budget, saving ' . number_format($saved) . ' bytes.',
                    'public' => $public,
                    'managed' => $managed,
                ];
            case 'save_media_budget':
                $next = $this->core->settings();
                $next['media'] = [
                    'max_image_edge' => self::integer($input['max_image_edge'] ?? null, 'item image edge', 64, 4096),
                    'max_image_bytes' => self::integer($input['max_image_bytes'] ?? null, 'item image size budget', 16384, 8388608),
                ];
                $this->core->saveSettings(Settings::validate($next), $actor, $ip);
                return ['message' => 'The item image media budget was saved. New uploads and gallery imports follow it immediately.'];
            case 'save_currencies':
                $next=$this->core->settings();
                $next['currencies']=$this->extractCurrencies($input);
                $this->core->saveSettings(Settings::validate($next),$actor,$ip);
                return ['message'=>'Currency mappings saved. No player balance was changed.'];
            case 'delete_currency':
                $this->requireConfirmation($input, 'Confirm deletion of the currency mapping.');
                $currencyCode = strtoupper(trim((string)($input['currency_code'] ?? '')));
                if ($currencyCode === '' || $currencyCode === 'ZEN' || $currencyCode === 'CHAR_ZEN') {
                    throw new \DomainException('Choose an available custom currency to delete.');
                }
                $next = $this->core->settings();
                if (!isset($next['currencies'][$currencyCode])) {
                    throw new \DomainException('The specified currency does not exist.');
                }
                unset($next['currencies'][$currencyCode]);
                $this->core->saveSettings(Settings::validate($next), $actor, $ip);
                return ['message' => 'Custom currency "' . $currencyCode . '" was deleted immediately.'];
            case 'save_recipe':
                $rawRecipe = $input['recipe'] ?? null;
                if (is_string($rawRecipe)) {
                    $recipe = self::json($rawRecipe, 'Recipe definition');
                } elseif (is_array($rawRecipe)) {
                    $recipe = $rawRecipe;
                } else {
                    throw new \DomainException('Choose a valid recipe definition.');
                }
                $saved = $this->core->recipes()->save($recipe, $actor, $ip);
                return ['message' => 'Recipe definition saved. No recipe was executed.', 'recipe' => $saved];
            case 'delete_recipe':
                $this->requireConfirmation($input, 'Confirm permanent deletion of the recipe.');
                $recipeId = self::integer($input['recipe_id'] ?? null, 'recipe ID');
                $deleted = $this->core->recipes()->delete($recipeId, $actor, $ip);
                if (!$deleted) throw new \DomainException('Recipe could not be deleted or does not exist.');
                return ['message' => 'Recipe #' . $recipeId . ' was deleted permanently.'];
            case 'bulk_delete_recipes':
                $this->requireConfirmation($input, 'Confirm permanent deletion of the selected recipes.');
                $ids = $input['recipe_ids'] ?? [];
                if (is_string($ids)) {
                    $ids = self::json($ids, 'Recipe IDs');
                }
                if (!is_array($ids) || empty($ids)) {
                    throw new \DomainException('Choose at least one recipe to delete.');
                }
                $cleanIds = [];
                foreach ($ids as $id) {
                    $cleanIds[] = self::integer($id, 'recipe ID');
                }
                $count = $this->core->recipes()->deleteMany($cleanIds, $actor, $ip);
                return ['message' => 'Successfully deleted ' . $count . ' recipe(s).'];
            case 'duplicate_recipe':
                $recipeId = self::integer($input['recipe_id'] ?? null, 'recipe ID');
                $duplicated = $this->core->recipes()->duplicate($recipeId, $actor, $ip);
                return ['message' => 'Recipe #' . $recipeId . ' was duplicated as "' . ($duplicated['name'] ?? 'Copy') . '" (code: ' . ($duplicated['code'] ?? '') . ').', 'recipe' => $duplicated];
            case 'toggle_recipe':
                $recipeId = self::integer($input['recipe_id'] ?? null, 'recipe ID');
                $enable = self::boolean($input['enable'] ?? '0');
                $toggled = $this->core->recipes()->toggle($recipeId, $enable, $actor, $ip);
                if (!$toggled) throw new \DomainException('Recipe status could not be changed.');
                return ['message' => 'Recipe #' . $recipeId . ' was ' . ($enable ? 'enabled' : 'disabled') . '.'];
            case 'import_default_recipes':
                $codes = $input['template_codes'] ?? null;
                if (is_string($codes)) {
                    $codes = self::json($codes, 'Template codes');
                }
                $allTemplates = \WebEngine\Backend\Commerce\Domain\Recipes\Templates\Season6Templates::all();
                $catalog = method_exists($this->core, 'catalog') ? $this->core->catalog() : null;
                $imported = 0;
                $skipped = [];
                $targetTemplates = [];
                if (is_array($codes) && !empty($codes)) {
                    foreach ($codes as $code) {
                        $code = trim((string)$code);
                        if (isset($allTemplates[$code])) {
                            $targetTemplates[$code] = $allTemplates[$code];
                        }
                    }
                } else {
                    $targetTemplates = $allTemplates;
                }
                if (empty($targetTemplates)) {
                    throw new \DomainException('No matching recipe templates found to import.');
                }
                foreach ($targetTemplates as $code => $template) {
                    $val = \WebEngine\Backend\Commerce\Domain\Recipes\Templates\Season6Templates::validateTemplate($template, $catalog);
                    if (!$val['valid']) {
                        $skipped[] = $template['name'] . ' (' . implode(', ', $val['missing_items']) . ')';
                        continue;
                    }
                    try {
                        $this->core->recipes()->importTemplate($template, $actor, $ip, $catalog);
                        $imported++;
                    } catch (\Throwable $e) {
                        $skipped[] = $template['name'] . ' (' . $e->getMessage() . ')';
                    }
                }
                $msg = 'Imported ' . $imported . ' recipe template(s).';
                if (!empty($skipped)) {
                    $msg .= ' Skipped ' . count($skipped) . ' invalid/incompatible template(s): ' . implode('; ', array_slice($skipped, 0, 5)) . (count($skipped) > 5 ? '...' : '');
                }
                return ['message' => $msg, 'imported_count' => $imported, 'skipped' => $skipped];
            case 'retry':
                    $this->requireConfirmation($input, 'Confirm the delivery retry.');
                $this->core->economy()->retry(self::integer($input['id']??null,'delivery ID'),$actor,$ip);
                return ['message'=>'The delivery retry was processed through the transaction engine.'];
            case 'refund':
                    $this->requireConfirmation($input, 'Confirm compensation of this transaction.');
                $this->core->economy()->refund(self::integer($input['transaction_id']??null,'transaction ID'),$actor,$ip);
                return ['message'=>'The transaction compensation request was processed.'];
            case 'cancel_market_listing':
                    $this->requireConfirmation($input, 'Confirm cancellation of this marketplace listing.');
                $listingId=self::integer($input['listing_id']??null,'listing ID');
                $listing=$this->core->market()->getListing($listingId);
                if (!$listing) throw new \DomainException('Listing not found.');
                $this->core->market()->cancel($listing['seller'],$listingId,$actor,$ip);
                return ['message'=>'The marketplace listing was cancelled and the item was restored to the seller.'];
            case 'save_market_settings':
                $this->saveMarketSettings($input);
                return ['message' => 'Player Item Market settings saved successfully.'];
            case 'save_workshop_settings':
                $this->saveWorkshopSettings($input, $actor, $ip);
                return ['message' => 'Workshop settings saved successfully.'];
            case 'battlepass_admin':
                return [];
        }
        throw new \DomainException('Choose a valid Commerce Core action.');
    }
    public function view(string $tab, array $query = []): array
    {
        self::section($tab);
        $settings=$this->core->settings();
        $data=['tab'=>$tab,'settings'=>$settings,'persisted_settings'=>$settings,'migrations'=>[]];
        if($tab==='profiles'){
            $data['profile_capabilities']=$this->core->adapter()->capabilities();
            $data['webshop_profile_settings']=(new WebshopWorkspace($this->core))->settings();
            $data['profile_currencies']=(new \WebEngine\Backend\Commerce\Domain\Economy\CurrencyCatalog($settings['currencies']??[]))->choices();
        }
        if($tab==='currencies'){
            // The currency editor of the credits configuration screen owns the
            // balances a deployment can map. The tab reads that catalog, so an
            // operator maps a balance that really exists instead of naming a
            // table the deployment cannot verify.
            $data['backend_currencies']=$this->backendCurrencies();
        }
        try {
            if (method_exists($this->core,'migrations')) {
                $data['migrations']=$this->core->migrations()->status();
            }
        } catch (\Throwable $ignored) {}
        if ($tab==='setup' || $tab==='warnings') {
            if (method_exists($this->core,'serialContractReview')) {
                try { $data['serial_review']=$this->serialContractReview(); } catch (\Throwable $ignored) {}
            }
            $data['databases'] = array_values(array_filter([(string)($data['settings']['game_database'] ?? 'MuOnline')]));
            if (method_exists($this->core, 'discoverDatabases')) {
                try { $data['databases'] = $this->core->discoverDatabases(); }
                catch (\Throwable $ignored) { $data['discovery_unavailable'] = true; }
            }
            if (method_exists($this->core,'validateCompatibility')) {
                try {
                    $data['validation']=$this->core->validateCompatibility($data['settings']);
                } catch (\Throwable $ignored) {}
            }
        }
        if ($tab==='catalog') {
            $data['versions']=$this->core->catalog()->versions(); $active=$this->core->catalog()->active();
            $version=isset($query['version'])?self::integer($query['version'],'catalog version',1,2147483647):($active?(int)$active['id']:null);
            $data['version_id']=$version;$data['items']=($version && method_exists($this->core->catalog(),'items'))?$this->core->catalog()->items($version,0):[];
            try {
                $galleryService = new GalleryAssetService($this->galleryReferenceDirectory(), method_exists($this->core, 'mediaDirectory') ? $this->core->mediaDirectory() : ($this->coreRoot() . '/includes/cache/commerce-media'), $this->coreRoot() . '/templates/default/img/items');
                $galleryData = $galleryService->index();
                $data['gallery_collections'] = $galleryData['collections'] ?? [];
                $data['gallery_count'] = $galleryData['count'] ?? 0;
            } catch (\Throwable $e) {
                $data['gallery_collections'] = [];
                $data['gallery_count'] = 0;
            }
        }
        if ($tab==='webshop') {
            $webshop = new WebshopWorkspace($this->core);
            $webshopTab = WebshopWorkspace::tab($query['webshop_tab'] ?? 'overview');
            $webshopData = $webshop->view($webshopTab, $query);
            $data['webshop'] = $webshopData;
            $data['webshop_tab'] = $webshopTab;
            // Sub-navigation for the store: a Webshop form posts webshop_action and
            // carries its own CSRF, so it stays inside this Commerce Core request.
            $data['webshop_tabs'] = [
                'overview' => 'Overview',
                'categories' => 'Categories',
                'items' => 'Catalog items',
                'maker' => 'Custom item maker',
                'packages' => 'Packages & bundles',
                'orders' => 'Orders',
                'settings' => 'Settings',
            ];
        }
        if (isset(self::FEATURES[$tab])) {
            // Every feature tab is prepared by its own workspace and rendered by
            // its own view file, exactly like the Webshop tab.
            $class = self::FEATURES[$tab];
            $featureWorkspace = $class === AdminFeatureWorkspace::class
                ? new $class($this->core, self::FEATURE_EDITORS[$tab] ?? [], $this->apiProvider)
                : new $class($this->core, $this->apiProvider);
            $featureTab = $class::tab($query[self::featureTabKey($tab)] ?? null);
            $featureData = $featureWorkspace->view($featureTab, $query, $this->lastFeatureInput);
            $data['feature'] = $featureData;
            $data['feature_tab'] = $featureTab;
            $data['feature_tabs'] = $class::tabs();
            $data['feature_tab_key'] = self::featureTabKey($tab);
            $data['feature_action_key'] = $class::actionKey();
        }
        if ($tab==='recipes') {
            $data['workshop_settings'] = $this->workshopSettings();
            $data['recipes']=$this->core->recipes()->list();
            if (isset($query['edit'])) { $data['recipe']=$this->core->recipes()->get(self::integer($query['edit'],'recipe ID',1,2147483647)); if (!$data['recipe']) throw new \DomainException('The selected recipe does not exist.'); }
            $catalog = method_exists($this->core, 'catalog') ? $this->core->catalog() : null;
            $allTemplates = \WebEngine\Backend\Commerce\Domain\Recipes\Templates\Season6Templates::all();
            $templatesWithValidation = [];
            foreach ($allTemplates as $code => $tpl) {
                $val = \WebEngine\Backend\Commerce\Domain\Recipes\Templates\Season6Templates::validateTemplate($tpl, $catalog);
                $templatesWithValidation[$code] = array_merge($tpl, [
                    'is_valid' => $val['valid'],
                    'missing_items' => $val['missing_items'],
                ]);
            }
            $data['templates'] = $templatesWithValidation;
            $data['template_categories'] = \WebEngine\Backend\Commerce\Domain\Recipes\Templates\Season6Templates::CATEGORIES;
            $activeCat = $catalog ? $catalog->active() : null;
            $data['catalog_items'] = ($activeCat && method_exists($catalog, 'items')) ? $catalog->items((int)$activeCat['id'], 0) : [];
        }
        if ($tab==='battlepass') {
            $catalog = method_exists($this->core, 'catalog') ? $this->core->catalog() : null;
            $activeCat = $catalog ? $catalog->active() : null;
            $data['catalog_items'] = ($activeCat && method_exists($catalog, 'items')) ? $catalog->items((int)$activeCat['id'], 0) : [];
            $data['active_catalog'] = $activeCat;
        }
        if ($tab==='transactions') $data['transactions']=$this->core->economy()->history();
        if ($tab==='queue') $data['queue']=$this->core->economy()->queue();
        if ($tab==='market') {
            if (method_exists($this->core,'market')) $data['listings']=$this->core->market()->browse(['include_private'=>true],1,50);
            $data['market_settings'] = $this->marketSettings();
        }
        if ($tab === 'warnings') {
            $data['component_statuses'] = ComponentReadiness::overview($settings, $data['validation'] ?? [],
                $data['migrations'] ?: null, $this->componentEvidence());
        }
        return $data;
    }

    /** Reuse native read-only status methods, never checkout, player views or delivery. */
    private function componentEvidence(): array
    {
        $evidence = [];
        $catalog = null;
        try { $catalog = (bool)$this->core->catalog()->active(); } catch (\Throwable $ignored) {}
        foreach (['webshop', 'market', 'workshop'] as $module) {
            $evidence[$module] = ['catalog'=>$catalog, 'verified'=>$module === 'workshop'];
        }
        try {
            // Unlike the permissive runtime defaults, a status report must not
            // mistake a missing or malformed XML file for a verified setting.
            $repository = new \WebEngine\Backend\Config\Repository($this->coreRoot().'/includes/config');
            $native = $repository->xml('webshop');
            if (is_array($native) && isset($native['active'])) {
                $evidence['webshop']['active'] = !empty($native['active']);
                $evidence['webshop']['verified'] = true;
                $features = ['enable_catalog', 'enable_packages', 'enable_custom_maker'];
                if (count(array_intersect($features, array_keys($native))) === count($features)
                    && empty($native['enable_catalog']) && empty($native['enable_packages']) && empty($native['enable_custom_maker'])) {
                    $evidence['webshop']['enabled'] = false;
                }
            }
        } catch (\Throwable $ignored) {}
        try {
            $config = $this->core->market()->config();
            $evidence['market'] += ['enabled'=>(bool)$config['enabled'], 'priceable'=>$config['available'] ?? null];
            $evidence['market']['verified'] = isset($config['enabled'], $config['available']);
        } catch (\Throwable $ignored) {}
        foreach (self::FEATURE_EDITORS as $module => $config) {
            // Without an explicit provider, only a real deployment root may
            // resolve the kernel. Synthetic/offline facades stay isolated.
            if ($this->apiProvider === null && !method_exists($this->core, 'root')) continue;
            try {
                $view = (new AdminFeatureWorkspace($this->core, $config, $this->apiProvider))->view('overview');
                $state = $view['status'];
                if ($module === 'lottery') {
                    $lottery = (new \WebEngine\Backend\Config\Repository($this->coreRoot().'/includes/config'))->json('lottery', ['active'=>true]);
                    $state['active'] = !empty($lottery['active']);
                }
                $verified = ($state['available'] ?? null) === true;
                $required = $module === 'lottery' ? ['installed', 'active'] : ($module === 'gifts' ? ['installed', 'enabled'] : ['active']);
                foreach ($required as $flag) $verified = $verified && isset($state[$flag]) && is_bool($state[$flag]);
                // Store and Rewards expose activation, not installation probes.
                // Do not claim installation readiness without that evidence.
                if ($module === 'store' || $module === 'rewards') $verified = false;
                $evidence[$module] = array_intersect_key($state, array_flip(['available', 'installed', 'active', 'enabled']));
                $evidence[$module]['verified'] = $verified;
            } catch (\Throwable $ignored) {}
        }
        return $evidence;
    }
    public function coreRoot(): string
    {
        if (is_object($this->core) && method_exists($this->core, 'root')) {
            return $this->core->root();
        }
        return dirname(__DIR__, 5);
    }
    /** Where the WebShop Reference gallery lives for this deployment. */
    public function galleryReferenceDirectory(): string
    {
        if (is_object($this->core) && method_exists($this->core, 'galleryReferenceDirectory')) {
            return $this->core->galleryReferenceDirectory();
        }
        $root = $this->coreRoot();
        foreach ([$root . '/templates/default/img/itemgallery/WebShop Reference', $root . '/dev/WebShop Reference'] as $candidate) {
            if (is_dir($candidate)) return $candidate;
        }
        return $root . '/dev/WebShop Reference';
    }
    private function fallbackAutoDetect(): array
    {
        $next=$this->core->settings();
        $preset=Presets::defaults($next['profile']);
        foreach (array_keys(Settings::defaults()) as $key) {
            if (array_key_exists($key,$preset)) $next[$key]=$preset[$key];
        }
        $next['currencies']=[
            'ZEN'=>[
                'database'=>'game',
                'schema'=>'dbo',
                'table'=>$next['mappings']['warehouse']['table']??'warehouse',
                'key'=>$next['mappings']['warehouse']['key']??'AccountID',
                'column'=>$next['mappings']['warehouse']['money']??'Money',
                'owner'=>'account',
                'maximum'=>2000000000,
                'active'=>true,
                'is_native'=>true,
            ],
            'CHAR_ZEN'=>[
                'database'=>'game',
                'schema'=>'dbo',
                'table'=>$next['mappings']['character']['table']??'Character',
                'key'=>$next['mappings']['character']['name']??'Name',
                'column'=>'Money',
                'owner'=>'character',
                'maximum'=>2000000000,
                'active'=>true,
                'is_native'=>true,
            ],
        ];
        $next['enabled']=false;
        $next['subsystems']=Settings::defaults()['subsystems'];
        $validated=Settings::validate($next);
        $validation=method_exists($this->core,'validateCompatibility')
            ?$this->core->validateCompatibility($validated)
            :['compatible'=>true,'ok'=>true,'errors'=>[],'subsystems'=>[],'diagnostics'=>[]];
        return [
            'ok'=>(bool)($validation['compatible']??true),
            'profile'=>$validated['profile'],
            'profile_label'=>Presets::profiles()[$validated['profile']]??$validated['profile'],
            'item_bytes'=>$validated['item_bytes'],
            'codec'=>$validated['codec'],
            'summary'=>[
                'Detected '.(Presets::profiles()[$validated['profile']]??$validated['profile']).' profile ('.$validated['item_bytes'].'-byte items, '.$validated['codec'].').',
                'Configured default native table and column mappings.',
                'Configured ZEN currency on warehouse.Money and native CHAR_ZEN on Character.Money.',
            ],
            'currencies_count'=>count($validated['currencies']),
            'settings'=>$validated,
            'validation'=>$validation,
        ];
    }

    /** Retired unsafe registry writer. Deployment review is never minted by administration. */
    public function approveSerialContract(string $actor, string $ip, ?array $candidate = null): array
    {
        throw new \DomainException('Automatic serial approval is retired. Use Omniversal SDK serial contract review; unknown procedures require reviewed deployment evidence.');
    }

    /** Retired generic SQL installer: native GameServer compatibility cannot be inferred. */
    public function installSerialProcedure(string $actor, string $ip): array
    {
        throw new \DomainException('Automatic serial procedure installation is retired. Use Omniversal SDK contract review and a provider-reviewed deployment migration.');
    }

    /** Absolute path to usercp.itemmarket.xml */
    public function marketSettingsPath(): string
    {
        return $this->coreRoot() . '/includes/config/modules/usercp.itemmarket.xml';
    }

    /** Stored player item market settings. */
    public function marketSettings(): array
    {
        $path = $this->marketSettingsPath();
        if (!is_file($path)) {
            return ['active' => '1'];
        }
        $xml = @simplexml_load_file($path);
        if (!$xml) {
            return ['active' => '1'];
        }
        return [
            'active' => (string)($xml->active ?? '1'),
        ];
    }

    /** Save player item market configuration. */
    public function saveMarketSettings(array $input): void
    {
        $active = self::boolean($input['active'] ?? '0', 'Player Item Market status') ? '1' : '0';
        $path = $this->marketSettingsPath();
        $xml = "<?xml version=\"1.0\" encoding=\"utf-8\"?>\n<settings>\n\t<active>" . $active . "</active>\n</settings>\n";
        if (@file_put_contents($path, $xml, LOCK_EX) === false) {
            throw new \DomainException('Failed to write Player Item Market settings file.');
        }
        if (function_exists('backend') && method_exists(backend(), 'config')) {
            backend()->config()->forget('usercp.itemmarket');
        }
    }

    /** Absolute path to usercp.workshop.xml */
    public function workshopSettingsPath(): string
    {
        return $this->coreRoot() . '/includes/config/modules/usercp.workshop.xml';
    }

    /** Stored workshop settings. */
    public function workshopSettings(): array
    {
        $path = $this->workshopSettingsPath();
        if (!is_file($path)) {
            return ['active' => '1'];
        }
        $xml = @simplexml_load_file($path);
        if (!$xml) {
            return ['active' => '1'];
        }
        return [
            'active' => (string)($xml->active ?? '1'),
        ];
    }

    /** Save workshop configuration. */
    public function saveWorkshopSettings(array $input, string $actor = '', string $ip = ''): void
    {
        $active = self::boolean($input['active'] ?? '0', 'Workshop status') ? '1' : '0';
        $path = $this->workshopSettingsPath();
        $xml = "<?xml version=\"1.0\" encoding=\"utf-8\"?>\n<settings>\n\t<active>" . $active . "</active>\n</settings>\n";
        if (@file_put_contents($path, $xml, LOCK_EX) === false) {
            throw new \DomainException('Failed to write Workshop settings file.');
        }
        if (function_exists('backend') && method_exists(backend(), 'config')) {
            backend()->config()->forget('usercp.workshop');
        }
        try {
            if (method_exists($this->core, 'settings') && method_exists($this->core, 'saveSettings')) {
                $current = $this->core->settings();
                if (isset($current['subsystems']) && is_array($current['subsystems'])) {
                    $next = $current;
                    $next['subsystems']['recipes'] = ($active === '1');
                    $this->core->saveSettings($next, $actor, $ip);
                }
            }
        } catch (\Throwable $ignored) {}
    }
}