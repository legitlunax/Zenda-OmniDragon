<?php
declare(strict_types=1);
namespace WebEngine\Backend\Game;

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Omniversal\Items\ItemCodecCatalog;

// The published authority has one reader. This file is also copied into the
// isolated installer package, so the reader travels with it instead of being
// resolved through the autoloader.
require_once __DIR__.'/PublishedAuthority.php';

/** Self-contained configuration data. No vendor registry, executable mapping or schema cache required. */
final class AutoDraftRuntime
{
    private const READ_PROJECTION_VERSION = 1;
    private const READ_PROJECTION_SCOPE = 'core_reads_only';
    /**
     * The storage containers a draft may name, their roles and their prefixes.
     *
     * The role names are the discovery's shared vocabulary, so a role names
     * one decision in both authorities. The required roles are the ones a
     * container cannot work without; the optional roles exist only when the
     * draft names them, so a container never mixes a reviewed column with an
     * inferred one. The catalog keys are the draft's own and are derived from
     * the container and the role, so one role list never drifts from one key
     * list.
     */
    private const STORAGE_CONTAINERS = [
        'warehouse' => ['prefix'=>'WH', 'required'=>['account_id','items'], 'optional'=>['money','password']],
        'ext_warehouse' => ['prefix'=>'EXWH', 'required'=>['account_id','items','vault_number'], 'optional'=>['money']],
    ];
    private Repository $config;
    public function __construct(Repository $config) { $this->config = $config; }
    public static function target(array $settings): string
    {
        $identity = [];
        foreach (['SQL_DB_HOST','SQL_DB_PORT','SQL_DB_NAME','SQL_DB_2_NAME','SQL_USE_2_DB','SQL_PASSWORD_ENCRYPTION','SQL_ENABLE_MD5','username_max_len','password_max_len'] as $key) $identity[$key] = $settings[$key] ?? null;
        $identity['salt_hash'] = hash('sha256', (string)($settings['SQL_SHA256_SALT'] ?? ''));
        return Repository::revisionOf($identity);
    }
    public function revision(): string
    {
        $this->config->forget('webengine');
        return Repository::revisionOf($this->config->json('webengine'));
    }
    /**
     * The authority a cached discovery envelope must belong to.
     *
     * An activated draft is the sole compatibility authority, so evidence
     * that was produced for another contract is not served for this one. A
     * legacy profile has no contract, so its evidence carries an empty
     * authority. The revision of the whole contract is used, because that is
     * the identity every other draft reader already compares.
     */
    public static function cacheAuthority(Repository $config): string
    {
        $active = $config->json('webengine', [])['game_autodraft']['active'] ?? null;
        if (!is_array($active) || $active === []) return '';
        return Repository::revisionOf($active);
    }
    /** A present but invalid active contract must fail validation, never select legacy fallback. */
    public function enabled(): bool
    {
        $draft = $this->config->json('webengine')['game_autodraft'] ?? [];
        if (!is_array($draft)) throw new \DomainException('Invalid autodraft configuration.');
        return array_key_exists('active', $draft);
    }
    public function metadataFetcher(\WebEngine\Backend\Database\ConnectionProvider $connections): callable
    {
        return static function(string $connection) use ($connections): array {
            $connections->reset();
            return ServerModes::readMetadata($connections->get($connection));
        };
    }
    public static function validate(array $contract): array
    {
        if (($contract['version'] ?? null) !== 1 || !is_string($contract['target'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $contract['target'])) throw new \DomainException('Invalid autodraft contract version or target.');
        foreach (['mappings','catalog','adapter','content','capabilities','limits'] as $key) if (!is_array($contract[$key] ?? null)) throw new \DomainException('Invalid autodraft '.$key.'.');
        if (!$contract['catalog'] || !$contract['mappings'] || count($contract['mappings']) > 1024) throw new \DomainException('Autodraft requires a complete mapping catalog.');
        foreach ($contract['mappings'] as $key=>$value) {
            if (!preg_match('/^_(?:TBL|CLMN)_[A-Z0-9_]+_$/D', (string)$key) || !is_string($value) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $value)) throw new \DomainException('Invalid autodraft SQL identifier.');
        }
        $seen = [];
        foreach ($contract['catalog'] as $group) {
            if (!is_array($group) || !is_string($group['label'] ?? null) || !in_array($group['connection'] ?? null, ['MuOnline','Me_MuOnline'], true) || !is_array($group['columns'] ?? null)) throw new \DomainException('Invalid autodraft catalog group.');
            $table = $group['table']['key'] ?? '';
            if (!is_string($table) || strpos($table, '_TBL_') !== 0 || !isset($contract['mappings'][$table]) || isset($seen[$table])) throw new \DomainException('Invalid autodraft table group.');
            $seen[$table] = true; $columns = [];
            foreach ($group['columns'] as $key=>$column) {
                if (!is_string($key) || strpos($key, '_CLMN_') !== 0 || !isset($contract['mappings'][$key]) || isset($seen[$key]) || !is_array($column) || !is_string($column['label'] ?? null)) throw new \DomainException('Invalid autodraft column group.');
                $name = strtolower($contract['mappings'][$key]);
                if (isset($columns[$name])) throw new \DomainException('Autodraft columns must be distinct within a table.');
                $columns[$name] = true; $seen[$key] = true;
            }
        }
        foreach (['_TBL_MI_','_CLMN_USERNM_','_CLMN_PASSWD_','_CLMN_MEMBID_','_TBL_MS_','_CLMN_CONNSTAT_','_TBL_CHR_','_CLMN_CHR_NAME_'] as $key) if (!isset($seen[$key])) throw new \DomainException('Autodraft is missing a required account or character mapping.');
        if (array_diff_key($contract['mappings'], $seen)) throw new \DomainException('Every autodraft mapping must belong to a validated catalog group.');
        foreach ($contract['capabilities'] as $value) if (!is_bool($value)) throw new \DomainException('Autodraft capability values must be booleans.');
        // The account control code is one schema fact with two expressions: the
        // capability and the mapped column. A draft that grants the capability
        // must map the column the account write would use, so the write can
        // never reference a column the draft did not declare.
        if (($contract['capabilities']['account_control_code'] ?? false) === true && !isset($contract['mappings']['_CLMN_CTLCODE_'])) {
            throw new \DomainException('Invalid autodraft account control code capability.');
        }
        foreach ($contract['limits'] as $value) if (!is_int($value) || $value < 1) throw new \DomainException('Invalid autodraft runtime limit.');
        if (!in_array($contract['gens_rank_mode'] ?? null, ['ordinal','spk'], true)) throw new \DomainException('Invalid autodraft Gens ranking semantics.');
        if (isset($contract['adapter']['file'])) throw new \DomainException('Autodraft runtime must not reference executable mapping files.');
        if (!is_string($contract['adapter']['name'] ?? null) || !is_string($contract['adapter']['commerce_family'] ?? null)) throw new \DomainException('Autodraft requires explicit behavior and commerce compatibility metadata.');
        if (($contract['adapter']['capabilities'] ?? []) !== $contract['capabilities']) throw new \DomainException('Autodraft capability contracts must agree.');
        self::validateCodecSection($contract);
        self::validateItemFormatSection($contract);
        if (array_key_exists('gens_read', $contract)) self::resolveGensReadContract($contract);
        if (array_key_exists('storage', $contract)) self::resolveStorageContract($contract);
        // The commerce mode is a policy of the draft. It is validated here so
        // an unknown mode can never be stored, and so it can never be read as
        // the unsafe behaviour by accident.
        if (array_key_exists(\WebEngine\Backend\Omniversal\Commerce\CommerceMode::DRAFT_KEY, $contract)) {
            $mode = $contract[\WebEngine\Backend\Omniversal\Commerce\CommerceMode::DRAFT_KEY];
            if (!is_array($mode) || !array_key_exists('mode', $mode)
                || !in_array($mode['mode'], [\WebEngine\Backend\Omniversal\Commerce\CommerceMode::SAFE, \WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE], true)
                || !is_string($mode['evidence'] ?? '')) {
                throw new \DomainException('Invalid autodraft commerce mode.');
            }
        }
        // Enforce JSON-only data, including content and extension metadata.
        $json = json_encode($contract, JSON_THROW_ON_ERROR);
        if (strlen($json) > 2000000 || json_decode($json, true, 64, JSON_THROW_ON_ERROR) !== $contract) throw new \DomainException('Autodraft must contain bounded JSON data only.');
        return $contract;
    }
    /**
     * Codec behavior is optional and self-contained, and never carries a secret.
     *
     * The password format vocabulary matches the game password codec. The salt
     * stays deployment secret material; only the reviewed mode is recorded. A
     * contract without this section keeps the legacy deployment behavior.
     */
    private static function validateCodecSection(array $contract): void
    {
        if (!array_key_exists('codec', $contract)) return;
        $codec = $contract['codec'];
        if (!is_array($codec) || array_diff_key($codec, ['password' => true]) !== []) {
            throw new \DomainException('Invalid autodraft codec contract.');
        }
        $password = $codec['password'] ?? null;
        if (!is_array($password) || array_diff_key($password, ['mode' => true, 'case_sensitive' => true]) !== []) {
            throw new \DomainException('Invalid autodraft password codec contract.');
        }
        if (!isset($password['mode']) || !is_string($password['mode'])
            || !in_array($password['mode'], ['none', 'wzmd5', 'phpmd5', 'sha256'], true)) {
            throw new \DomainException('Invalid autodraft password codec mode.');
        }
        if (!array_key_exists('case_sensitive', $password) || !is_bool($password['case_sensitive'])) {
            throw new \DomainException('Invalid autodraft password codec comparison.');
        }
        // The codec and the capability vocabulary describe one comparison
        // decision. A contract that states both differently is ambiguous
        // evidence and fails closed instead of letting one silently win.
        if (array_key_exists('case_sensitive_password', $contract['capabilities'])
            && $contract['capabilities']['case_sensitive_password'] !== $password['case_sensitive']) {
            throw new \DomainException('Invalid autodraft password comparison contract.');
        }
    }
    /**
     * The declared codec behavior of a contract.
     *
     * A contract that declares nothing reports `declared` false and leaves every
     * decision to the legacy deployment configuration. No secret material is
     * ever read from, or written to, the contract.
     *
     * @return array{declared:bool,mode:?string,case_sensitive:?bool}
     */
    public static function codecContract(array $contract): array
    {
        return self::extractCodec(self::validate($contract));
    }
    private static function extractCodec(array $contract): array
    {
        if (!array_key_exists('codec', $contract)) {
            return ['declared' => false, 'mode' => null, 'case_sensitive' => null];
        }
        return ['declared' => true, 'mode' => (string)$contract['codec']['password']['mode'],
            'case_sensitive' => (bool)$contract['codec']['password']['case_sensitive']];
    }
    /**
     * The item format a contract declares.
     *
     * The item codec and width belong to the reviewed commerce contract, so an
     * activated draft owns them. A contract without a commerce section declares
     * no item format and leaves every deployment decision unchanged. The
     * serial allocator and the salt stay Commerce Core and deployment
     * concerns; only the binary cell width and its codec are read here.
     *
     * The declared codec is reported in its canonical spelling, so every
     * consumer of the published format speaks one vocabulary.
     *
     * @return array{declared:bool,item_bytes:?int,codec:?string,layout_id:?string}
     */
    public static function itemFormatContract(array $contract): array
    {
        return self::extractItemFormat(self::validate($contract));
    }
    private static function extractItemFormat(array $contract): array
    {
        $commerce = $contract['commerce'] ?? null;
        if (!is_array($commerce) || !array_key_exists('item_bytes', $commerce) || !array_key_exists('codec', $commerce)) {
            return ['declared' => false, 'item_bytes' => null, 'codec' => null, 'layout_id' => null];
        }
        $bytes = $commerce['item_bytes'];
        $codec = $commerce['codec'];
        $layout = $commerce['codec_layout'] ?? null;
        $layoutId = is_array($layout) && is_string($layout['id'] ?? null) ? $layout['id'] : null;
        return ['declared' => true, 'item_bytes' => $bytes, 'codec' => ItemCodecCatalog::normalize($codec), 'layout_id' => $layoutId];
    }
    /**
     * A declared item format must describe one binary cell.
     *
     * The width and the codec are two expressions of one fact. A contract that
     * states them differently is ambiguous evidence and fails closed, and the
     * check runs during validation, so the contradiction is rejected before a
     * draft can be activated instead of breaking the runtime afterwards. The
     * cell width itself has one owner, the codec catalog of the CommerceCore
     * package, so a contract, a setting and a decoder cannot disagree about
     * the width of one codec.
     */
    private static function validateItemFormatSection(array $contract): void
    {
        $commerce = $contract['commerce'] ?? null;
        if (!is_array($commerce) || !array_key_exists('item_bytes', $commerce) || !array_key_exists('codec', $commerce)) return;
        $bytes = $commerce['item_bytes'];
        $codec = $commerce['codec'];
        if (!is_int($bytes) || $bytes < 1) throw new \DomainException('Invalid autodraft item format width.');
        if (!is_string($codec) || !preg_match('/^[a-z0-9_-]{1,50}$/D', strtolower(trim($codec)))) throw new \DomainException('Invalid autodraft item codec.');
        $canonical = ItemCodecCatalog::normalize($codec);
        if (!ItemCodecCatalog::isKnown($canonical)) throw new \DomainException('Unknown autodraft item codec.');
        if (ItemCodecCatalog::width($canonical) !== $bytes) throw new \DomainException('The autodraft item codec and width must agree.');
    }
    /**
     * The capabilities a validated contract publishes.
     *
     * A declared password codec owns the password comparison decision, so the
     * published capability follows the reviewed codec even when the
     * legacy-shaped capability name is absent. A contract that declares both
     * differently is rejected by validation, so this never invents a decision
     * the contract did not review.
     *
     * @return array<string,bool>
     */
    private static function publishedCapabilities(array $contract): array
    {
        $capabilities = $contract['capabilities'];
        if (array_key_exists('codec', $contract)) {
            $capabilities['case_sensitive_password'] = (bool)$contract['codec']['password']['case_sensitive'];
        }
        return $capabilities;
    }
    /**
     * The capabilities a contract actually publishes.
     *
     * @return array<string,bool>
     */
    public static function effectiveCapabilities(array $contract): array
    {
        return self::publishedCapabilities(self::validate($contract));
    }
    /**
     * The capability, limit and item format decisions an activation review
     * must show.
     *
     * An activated draft is the sole authority, so a capability or limit the
     * current runtime grants and the draft does not declare becomes unsupported
     * after activation. The review reports that difference instead of leaving it
     * implicit. A legacy decision that is not published is never invented: the
     * comparison uses the runtime constants actually in force, and an empty
     * comparison simply reports no difference.
     *
     * The binary cell width is a decision of its own, because it decides how
     * every stored item blob is read. The review states what the draft
     * declares and reports a difference when the published format would be
     * replaced or dropped.
     *
     * @return array<string,mixed>
     */
    public static function authorityReview(array $contract, ?array $legacyCapabilities = null, ?array $legacyLimits = null, ?array $legacyItemFormat = null): array
    {
        $contract = self::validate($contract);
        if ($legacyCapabilities === null) {
            $legacyCapabilities = PublishedAuthority::capabilities();
        }
        if ($legacyLimits === null) {
            $legacyLimits = PublishedAuthority::limits();
        }
        if ($legacyItemFormat === null) {
            $legacyItemFormat = PublishedAuthority::itemFormat() ?? [];
        }
        // The published decision is what activates, so the review compares the
        // capabilities the draft would publish, not its raw declaration.
        $draftCapabilities = self::publishedCapabilities($contract);
        $granted = [];
        foreach ($draftCapabilities as $name => $value) if ($value === true) $granted[] = (string)$name;
        $denied = [];
        $omitted = [];
        foreach ($legacyCapabilities as $name => $value) {
            if ($value !== true) continue;
            $name = (string)$name;
            if (!array_key_exists($name, $draftCapabilities)) { $omitted[] = $name; continue; }
            if ($draftCapabilities[$name] !== true) $denied[] = $name;
        }
        $added = [];
        foreach ($granted as $name) if (!array_key_exists($name, $legacyCapabilities)) $added[] = $name;
        $limitGranted = [];
        foreach ($contract['limits'] as $name => $value) $limitGranted[(string)$name] = (int)$value;
        $limitOmitted = [];
        $limitChanged = [];
        foreach ($legacyLimits as $name => $value) {
            if (!is_int($value) || $value < 1) continue;
            $name = (string)$name;
            if (!array_key_exists($name, $limitGranted)) { $limitOmitted[] = $name; continue; }
            if ($limitGranted[$name] !== $value) $limitChanged[] = $name;
        }
        $warnings = [];
        foreach ($omitted as $name) $warnings[] = 'The draft does not declare the capability "' . $name . '", which the current runtime grants. It will be unsupported after activation.';
        foreach ($denied as $name) $warnings[] = 'The draft disables the capability "' . $name . '", which the current runtime grants.';
        foreach ($limitOmitted as $name) $warnings[] = 'The draft does not declare the limit "' . $name . '", which the current runtime publishes. It will be unset after activation.';
        foreach ($limitChanged as $name) $warnings[] = 'The draft limit "' . $name . '" differs from the limit the current runtime publishes.';
        // The binary cell width decides how every stored item blob is read, so
        // the review states what the draft declares. A draft that declares no
        // format keeps the discovery inference in charge, and a draft that
        // declares another width changes how the stored blobs are read.
        $declaredFormat = self::extractItemFormat($contract);
        $currentBytes = (int)($legacyItemFormat['item_bytes'] ?? 0);
        $currentCodec = (string)($legacyItemFormat['codec_family'] ?? '');
        $formatOmitted = $currentBytes > 0 && !$declaredFormat['declared'];
        $formatChanged = $currentBytes > 0 && $declaredFormat['declared'] && $declaredFormat['item_bytes'] !== $currentBytes;
        if ($formatOmitted) {
            $warnings[] = 'The draft does not declare an item format, so the published item format (' . $currentBytes . ' byte cells) stops being published and the discovery inference decides the cell width again.';
        }
        if ($formatChanged) {
            $warnings[] = 'The draft declares a ' . $declaredFormat['item_bytes'] . ' byte item format, which differs from the published ' . $currentBytes . ' byte item format. Every stored item blob is read with the new cell width.';
        }
        return ['capabilities' => ['granted' => $granted, 'denied' => $denied, 'omitted' => $omitted, 'added' => $added],
            'limits' => ['granted' => $limitGranted, 'omitted' => $limitOmitted, 'changed' => $limitChanged],
            'item_format' => ['declared' => $declaredFormat['declared'], 'item_bytes' => $declaredFormat['item_bytes'],
                'codec' => $declaredFormat['codec'], 'current_item_bytes' => $currentBytes > 0 ? $currentBytes : null,
                'current_codec' => $currentCodec !== '' ? $currentCodec : null,
                'omitted' => $formatOmitted, 'changed' => $formatChanged],
            'warnings' => $warnings];
    }
    /** Pure login projection: explicit declarations only, no profile/configuration defaults. */
    public static function loginProjection(array $contract): array
    {
        $contract = self::validate($contract);
        $account = null;
        foreach ($contract['catalog'] as $group) if ($group['table']['key'] === '_TBL_MI_') $account = $group;
        if ($account === null || (array_key_exists('schema', $account) && $account['schema'] !== 'dbo')) {
            throw new \DomainException('Native login requires a reviewed dbo account table.');
        }
        $mapping = ['_TBL_MI_' => $contract['mappings']['_TBL_MI_']];
        foreach (['_CLMN_USERNM_', '_CLMN_MEMBID_', '_CLMN_PASSWD_'] as $key) {
            if (!isset($account['columns'][$key])) throw new \DomainException('Login columns must belong to the reviewed account table.');
            $mapping[$key] = $contract['mappings'][$key];
        }
        $codec = self::extractCodec($contract);
        if (!$codec['declared']) throw new \DomainException('Native login requires an explicit password codec.');
        if (!array_key_exists('website_account_identity', $contract['capabilities'])) {
            throw new \DomainException('Native login requires an explicit website account identity policy.');
        }
        $limits = [];
        foreach (['username_min_len','username_max_len','password_min_len','password_max_len'] as $key) {
            $value = $contract['limits'][$key] ?? null;
            if (!is_int($value) || $value < 1 || $value > 1024) throw new \DomainException('Native login requires reviewed credential length limits.');
            $limits[$key] = $value;
        }
        foreach (['username','password'] as $kind) if ($limits[$kind.'_min_len'] > $limits[$kind.'_max_len']) {
            throw new \DomainException('Invalid native credential length range.');
        }
        return ['version'=>1, 'scope'=>'credential_login', 'contract_revision'=>Repository::revisionOf($contract),
            'target'=>$contract['target'], 'connection'=>$account['connection'], 'mapping'=>$mapping,
            'codec'=>['mode'=>$codec['mode'], 'case_sensitive'=>$codec['case_sensitive']],
            'behavior'=>['case_sensitive_password'=>$codec['case_sensitive'],
                'website_account_identity'=>$contract['capabilities']['website_account_identity']], 'limits'=>$limits];
    }
    /** Recovery extends the existing credential projection; email must belong to that same account group. */
    public static function recoveryProjection(array $contract): array
    {
        $projection=self::loginProjection($contract);
        foreach ($contract['catalog'] as $group) {
            if ($group['table']['key']==='_TBL_MI_' && isset($group['columns']['_CLMN_EMAIL_'])) {
                $projection['mapping']['_CLMN_EMAIL_']=$contract['mappings']['_CLMN_EMAIL_'];
                $projection['scope']='credential_recovery';
                return $projection;
            }
        }
        throw new \DomainException('Native recovery requires an email column reviewed on the account table.');
    }
    public function active(): array
    {
        return $this->captureActive(false)['contract'];
    }
    /** Private-data snapshot for native credential composition; never return it from a public API. */
    public function loginSnapshot(): array
    {
        return $this->captureActive(true);
    }
    private function captureActive(bool $refresh): array
    {
        if ($refresh) $this->config->forget('webengine');
        $stored = $this->config->json('webengine');
        $settings = $this->config->legacy();
        $active = $stored['game_autodraft']['active'] ?? [];
        $contract = self::validate(is_array($active) ? $active : []);
        if (!hash_equals($contract['target'], self::target($settings))) {
            throw new \DomainException('Autodraft target changed. Check and activate a draft for the selected database and password configuration.');
        }
        return ['contract'=>$contract, 'settings'=>$settings];
    }
    /** Fresh active state for opt-in readers sharing this exact configuration owner. */
    public function activeForReads(\WebEngine\Backend\Database\ConnectionProvider $connections): array
    {
        return $this->readSnapshot($connections)['contract'];
    }
    /** Capture effective routing/credentials once, then validate the contract against it. */
    public function readSnapshot(\WebEngine\Backend\Database\ConnectionProvider $connections): array
    {
        if (!$connections->usesConfiguration($this->config)) {
            throw new \DomainException('Draft reader and connections must share one configuration repository.');
        }
        $snapshot = $this->captureActive(true);
        return ['contract'=>$snapshot['contract'], 'connections'=>$connections->withSettingsSnapshot($this->config, $snapshot['settings'])];
    }
    /** Pure explicit translation only; missing declarations never infer a legacy relationship. */
    public static function gensReadContract(array $contract): array
    {
        return self::resolveGensReadContract(self::validate($contract));
    }

    /**
     * The reviewed storage containers of an activated draft.
     *
     * The shared role vocabulary names the character container, because the
     * character table has a runtime constant. The warehouse containers have
     * none, so the draft names them explicitly: the table and the roles of
     * each container by catalog keys. A container the draft does not name
     * stays with the discovery, and a declaration never infers a legacy
     * relationship.
     *
     * @return array<string,mixed>
     */
    public static function storageContract(array $contract): array
    {
        return self::resolveStorageContract(self::validate($contract));
    }

    /**
     * The roles of one storage container.
     *
     * @return array{required: array<int,string>, optional: array<int,string>}
     */
    public static function storageContainerRoles(string $container): array
    {
        $spec = self::STORAGE_CONTAINERS[$container] ?? null;
        if ($spec === null) throw new \DomainException('Unknown draft storage container.');
        return ['required'=>$spec['required'], 'optional'=>$spec['optional']];
    }

    /**
     * The catalog key of one storage container role.
     *
     * The key is the draft's own name for the role, because the shared
     * vocabulary has no runtime constant for these containers.
     */
    public static function storageCatalogKey(string $container, string $role): string
    {
        $spec = self::STORAGE_CONTAINERS[$container] ?? null;
        if ($spec === null) throw new \DomainException('Unknown draft storage container.');
        if ($role === 'table') return '_TBL_'.$spec['prefix'].'_';
        if (!in_array($role, array_merge($spec['required'], $spec['optional']), true)) {
            throw new \DomainException('Unknown draft storage container role.');
        }
        return '_CLMN_'.$spec['prefix'].'_'.strtoupper($role).'_';
    }

    private static function resolveStorageContract(array $contract): array
    {
        $storage = $contract['storage'] ?? null;
        if (!is_array($storage)) throw new \DomainException('Invalid draft storage declaration.');
        $fields = array_keys($storage); sort($fields);
        if ($fields !== ['containers', 'version']) throw new \DomainException('Incomplete or unsupported draft storage declaration.');
        if ($storage['version'] !== 1 || !is_array($storage['containers'])) {
            throw new \DomainException('Unsupported draft storage declaration.');
        }
        $groups = [];
        foreach ($contract['catalog'] as $group) $groups[$group['table']['key']] = $group;
        $containers = [];
        foreach ($storage['containers'] as $name => $declaration) {
            $roles = self::STORAGE_CONTAINERS[$name] ?? null;
            if ($roles === null) throw new \DomainException('Unknown draft storage container.');
            if (!is_array($declaration)) throw new \DomainException('Invalid draft storage container.');
            $allowed = array_merge(['table'], $roles['required'], $roles['optional']);
            foreach (array_keys($declaration) as $field) {
                if (!in_array($field, $allowed, true)) throw new \DomainException('Unknown draft storage container role.');
            }
            foreach ($roles['required'] as $role) {
                if (!array_key_exists($role, $declaration)) throw new \DomainException('Incomplete draft storage container.');
            }
            $table = $declaration['table'];
            if (!is_string($table) || !isset($groups[$table])) throw new \DomainException('Unknown draft storage table reference.');
            $group = $groups[$table];
            if (array_key_exists('schema', $group) && $group['schema'] !== 'dbo') throw new \DomainException('Draft storage inspection requires explicit evolution.');
            $columns = [];
            foreach ($allowed as $field) {
                if ($field === 'table' || !array_key_exists($field, $declaration)) continue;
                $key = $declaration[$field];
                if (!is_string($key) || !isset($group['columns'][$key])) throw new \DomainException('Draft storage column belongs to another catalog group or is missing.');
                $columns[$field] = $contract['mappings'][$key];
            }
            $containers[$name] = ['domain'=>$name, 'table'=>$contract['mappings'][$table],
                'connection'=>$group['connection'], 'columns'=>$columns];
        }
        return ['version'=>1, 'scope'=>'storage_containers', 'containers'=>$containers];
    }

    private static function resolveGensReadContract(array $contract): array
    {
        $shape = static function($value, array $keys): array {
            if (!is_array($value)) throw new \DomainException('Invalid draft Gens declaration.');
            $actual = array_keys($value); sort($actual); sort($keys);
            if ($actual !== $keys) throw new \DomainException('Incomplete or unsupported draft Gens declaration.');
            return $value;
        };
        $read = $shape($contract['gens_read'] ?? null, ['version','layout','source','character','rank']);
        $source = $shape($read['source'], ['table','lookup_key','family','contribution']);
        $groups = [];
        foreach ($contract['catalog'] as $group) $groups[$group['table']['key']] = $group;
        $table = static function($key) use ($groups): array {
            if (!is_string($key) || !isset($groups[$key])) throw new \DomainException('Unknown draft Gens table reference.');
            $group = $groups[$key];
            if (array_key_exists('schema', $group) && $group['schema'] !== 'dbo') throw new \DomainException('Draft Gens schema inspection requires explicit evolution.');
            return $group;
        };
        $column = static function($key, array $group) use ($contract): string {
            if (!is_string($key) || !isset($group['columns'][$key])) throw new \DomainException('Draft Gens column belongs to another catalog group or is missing.');
            return $contract['mappings'][$key];
        };
        $group = $table($source['table']);
        $resolved = ['version'=>$read['version'],'scope'=>'gens_read_only','connection'=>$group['connection'],
            'layout'=>$read['layout'],'source'=>['schema'=>'dbo','table'=>$contract['mappings'][$source['table']],
                'lookup_key'=>$column($source['lookup_key'],$group),'family'=>$column($source['family'],$group),
                'contribution'=>$column($source['contribution'],$group)],'character'=>null,'rank'=>[]];
        if ($read['layout'] === 'joined') {
            $character = $shape($read['character'], ['table','lookup_key','name']);
            $characterGroup = $table($character['table']);
            if ($characterGroup['connection'] !== $group['connection']) throw new \DomainException('Draft Gens joins require one logical connection.');
            $resolved['character'] = ['schema'=>'dbo','table'=>$contract['mappings'][$character['table']],
                'lookup_key'=>$column($character['lookup_key'],$characterGroup),'name'=>$column($character['name'],$characterGroup)];
        } elseif ($read['character'] !== null) {
            throw new \DomainException('Inline draft Gens cannot declare a join.');
        }
        $rank = $read['rank'];
        if (!is_array($rank)) throw new \DomainException('Invalid draft Gens rank declaration.');
        if (($rank['mode'] ?? null) === 'stored') {
            $shape($rank, ['mode','column']);
            $rank['column'] = $column($rank['column'],$group);
        } elseif (($rank['mode'] ?? null) === 'ordinal') {
            $shape($rank, ['mode','tie_breakers']);
            if (!is_array($rank['tie_breakers'])) throw new \DomainException('Invalid draft Gens tie-breakers.');
            foreach ($rank['tie_breakers'] as &$key) $key = $column($key,$group);
            unset($key);
        }
        $resolved['rank'] = $rank;
        Schema::gensReadPlan($resolved); // Reuse the sole strict SQL semantics validator.
        return $resolved;
    }

    /**
     * Pure evidence request, not evidence or approval. Consumers must not treat this
     * as an inspection result or cache it as a discovered compatibility mapping.
     */
    public static function gensReadEvidenceRequirements(array $contract, array $metadata): array
    {
        $storage = self::inspectGensReadMetadata($contract, $metadata);
        if (!$storage['ok']) throw new \DomainException('Gens evidence requirements need valid column-storage evidence.');
        $read = self::gensReadContract($contract);
        $rows = $metadata[$read['connection']];
        $isText = static function(array $table, string $column) use ($rows): bool {
            foreach ($rows as $row) {
                if (is_array($row) && ($row['table_name'] ?? null) === $table['table']
                    && ($row['column_name'] ?? null) === $column
                    && (!array_key_exists('schema_name',$row) || $row['schema_name'] === 'dbo')) {
                    return in_array(strtolower($row['data_type']),['char','varchar','nchar','nvarchar'],true);
                }
            }
            return false; // Selected columns were required by the storage inspection above.
        };
        $reference = static function(array $table, string $column): array {
            return ['schema'=>$table['schema'],'table'=>$table['table'],'column'=>$column];
        };
        $unique = [];
        $requireUnique = static function(string $purpose, array $table, array $columns) use (&$unique): void {
            $unique[] = ['purpose'=>$purpose,'schema'=>$table['schema'],'table'=>$table['table'],
                'columns'=>array_values(array_unique($columns))];
        };
        $source = $read['source'];
        $requireUnique('source_lookup',$source,[$source['lookup_key']]);
        $comparisons = [];
        if ($read['layout'] === 'joined') {
            $character = $read['character'];
            $requireUnique('character_lookup',$character,[$character['lookup_key']]);
            $requireUnique('character_name',$character,[$character['name']]);
            if ($isText($source,$source['lookup_key'])) {
                $comparisons[] = ['purpose'=>'join_equality','columns'=>[
                    $reference($source,$source['lookup_key']),$reference($character,$character['lookup_key'])]];
            }
            $comparisons[] = ['purpose'=>'character_parameter_equality','columns'=>[$reference($character,$character['name'])]];
        } else {
            $comparisons[] = ['purpose'=>'character_parameter_equality','columns'=>[$reference($source,$source['lookup_key'])]];
        }
        if ($read['rank']['mode'] === 'ordinal') {
            // ROW_NUMBER needs a unique tuple within each family partition; the
            // declared contribution and ordered tie-breakers alone may contain ties.
            $requireUnique('ordinal_order',$source,array_merge([$source['family'],$source['contribution']],$read['rank']['tie_breakers']));
            foreach ($read['rank']['tie_breakers'] as $column) if ($isText($source,$column)) {
                $comparisons[] = ['purpose'=>'ordinal_order','columns'=>[$reference($source,$column)]];
            }
        }
        return ['version'=>1,'scope'=>'gens_read_evidence_requirements','contract_revision'=>$storage['contract_revision'],
            'target'=>$contract['target'],'connection'=>$read['connection'],
            'unique_keys'=>$unique,'text_comparisons'=>$comparisons,
            'unverified'=>['relationship_uniqueness','referential_integrity','collation','sql_server_execution'],
            'limitations'=>['requirements_not_evidence','no_collector_or_verifier','no_freshness_or_authorization']];
    }

    /** Diagnostic policy only: neither identity hashes nor passing verification confer trust. */
    public static function gensReadCollectionPolicy(string $purpose = 'diagnostic'): array
    {
        if ($purpose !== 'diagnostic') throw new \DomainException('Gens evidence collection supports diagnostics only, not read, activation or reuse approval.');
        return ['version'=>1,'scope'=>'gens_read_collection_policy','purpose'=>'diagnostic',
            'atomicity'=>'unverified','freshness'=>'unverified','collector_authenticity'=>'unverified',
            'reuse'=>'not_approved','read_approval'=>false,'activation_approval'=>false,
            'caller_authorization'=>'external_required'];
    }

    /**
     * Explicit metadata-only collection. Caller authorization is external. No saved
     * evidence or runtime gate; separate statements are not an atomic DDL snapshot.
     */
    public function collectGensReadEvidence(\WebEngine\Backend\Database\ConnectionProvider $connections, string $purpose = 'diagnostic'): array
    {
        $policy = self::gensReadCollectionPolicy($purpose); // Reject approval requests before snapshots or connections.
        $snapshot = $this->readSnapshot($connections);
        $contract = $snapshot['contract'];
        $read = self::gensReadContract($contract); // Preflight before connection resolution.
        $revision = Repository::revisionOf($contract);
        $db = $snapshot['connections']->get($read['connection']);
        $tables = [$read['source']['table']];
        if ($read['character'] !== null) $tables[] = $read['character']['table'];
        $tables = array_values(array_unique($tables));
        foreach ($tables as $table) {
            $permission = $db->fetchOneOrFail("SELECT HAS_PERMS_BY_NAME(?, 'OBJECT', 'VIEW DEFINITION') AS can_view", ['[dbo].['.$table.']']);
            if (!is_array($permission) || !in_array($permission['can_view'] ?? null,[1,'1',true],true)) {
                throw new \DomainException('Gens metadata collection requires explicit object metadata visibility.');
            }
        }
        // Reuse the existing dbo-scoped metadata owner; no profile selection is performed.
        $metadata = [$read['connection']=>ServerModes::readMetadata($db)];
        self::gensReadEvidenceRequirements($contract,$metadata);
        $keys = []; $collations = [];
        $bit = static function($value): bool {
            if (!in_array($value,[0,1,'0','1',false,true],true)) throw new \DomainException('Invalid collected Gens index flag.');
            return in_array($value,[1,'1',true],true);
        };
        $positive = static function($value): int {
            if ((!is_int($value) && !(is_string($value) && preg_match('/^[1-9][0-9]{0,3}$/D',$value)))
                || (int)$value < 1 || (int)$value > 1024) throw new \DomainException('Invalid collected Gens key ordinal/count.');
            return (int)$value;
        };
        foreach ($tables as $table) {
            $rows = $db->fetchAllOrFail("SELECT s.name AS schema_name,t.name AS table_name,i.name AS index_name,i.is_unique,i.is_disabled,i.has_filter,ic.key_ordinal,c.name AS column_name,(SELECT COUNT(*) FROM sys.index_columns k WHERE k.object_id=i.object_id AND k.index_id=i.index_id AND k.key_ordinal>0 AND k.is_included_column=0) AS key_count FROM sys.tables t JOIN sys.schemas s ON s.schema_id=t.schema_id JOIN sys.indexes i ON i.object_id=t.object_id JOIN sys.index_columns ic ON ic.object_id=i.object_id AND ic.index_id=i.index_id AND ic.key_ordinal>0 AND ic.is_included_column=0 JOIN sys.columns c ON c.object_id=ic.object_id AND c.column_id=ic.column_id WHERE s.name=? AND t.name=? AND i.type IN (1,2) AND i.is_hypothetical=0 ORDER BY i.index_id,ic.key_ordinal", ['dbo',$table]);
            $indexes = [];
            foreach ($rows as $row) {
                if (!is_array($row) || ($row['schema_name'] ?? null) !== 'dbo' || ($row['table_name'] ?? null) !== $table
                    || !is_string($row['index_name'] ?? null) || !is_string($row['column_name'] ?? null)) {
                    throw new \DomainException('Invalid collected Gens index identity.');
                }
                $name = $row['index_name'];
                $ordinal = $positive($row['key_ordinal'] ?? null); $count = $positive($row['key_count'] ?? null);
                $flags = [$bit($row['is_unique'] ?? null),$bit($row['is_disabled'] ?? null),$bit($row['has_filter'] ?? null)];
                if (!isset($indexes[$name])) $indexes[$name] = ['count'=>$count,'flags'=>$flags,'columns'=>[]];
                $index = &$indexes[$name];
                if ($index['count'] !== $count || $index['flags'] !== $flags || isset($index['columns'][$ordinal])) {
                    throw new \DomainException('Conflicting or duplicate Gens index rows.');
                }
                $index['columns'][$ordinal] = $row['column_name']; unset($index);
            }
            foreach ($indexes as $name=>$index) {
                ksort($index['columns']);
                if (array_keys($index['columns']) !== range(1,$index['count'])) throw new \DomainException('Incomplete Gens index key evidence.');
                $keys[] = ['schema'=>'dbo','table'=>$table,'name'=>$name,'columns'=>array_values($index['columns']),
                    'is_unique'=>$index['flags'][0],'is_disabled'=>$index['flags'][1],'has_filter'=>$index['flags'][2],'complete'=>true];
            }
            $rows = $db->fetchAllOrFail("SELECT s.name AS schema_name,t.name AS table_name,c.name AS column_name,c.collation_name FROM sys.tables t JOIN sys.schemas s ON s.schema_id=t.schema_id JOIN sys.columns c ON c.object_id=t.object_id WHERE s.name=? AND t.name=? AND c.collation_name IS NOT NULL ORDER BY c.column_id", ['dbo',$table]);
            foreach ($rows as $row) {
                if (!is_array($row) || ($row['schema_name'] ?? null) !== 'dbo' || ($row['table_name'] ?? null) !== $table) {
                    throw new \DomainException('Invalid collected Gens collation identity.');
                }
                $collations[] = ['schema'=>'dbo','table'=>$table,'column'=>$row['column_name'] ?? null,'collation'=>$row['collation_name'] ?? null];
            }
        }
        $current = $this->readSnapshot($connections);
        if (!hash_equals($revision,Repository::revisionOf($current['contract']))) throw new \DomainException('Active draft changed during Gens evidence collection.');
        $evidence = ['version'=>1,'scope'=>'gens_read_supplied_evidence','contract_revision'=>$revision,
            'target'=>$contract['target'],'connection'=>$read['connection'],'metadata_revision'=>Repository::revisionOf($metadata),
            'unique_keys'=>$keys,'collations'=>$collations];
        return ['metadata'=>$metadata,'evidence'=>$evidence,'verification'=>self::verifyGensReadEvidence($contract,$metadata,$evidence),'policy'=>$policy,
            'limitations'=>['non_atomic_catalog_reads','no_persisted_freshness','no_activation_or_authorization']];
    }

    /** Pure verification of supplied records; does not authenticate a collector or establish freshness. */
    public static function verifyGensReadEvidence(array $contract, array $metadata, array $evidence): array
    {
        $required = self::gensReadEvidenceRequirements($contract, $metadata);
        $shape = static function($value, array $keys): void {
            if (!is_array($value)) throw new \DomainException('Invalid Gens evidence record.');
            $actual = array_keys($value); sort($actual); sort($keys);
            if ($actual !== $keys) throw new \DomainException('Incomplete or unsupported Gens evidence fields.');
        };
        $list = static function($value): bool {
            return is_array($value) && ($value === [] || array_keys($value) === range(0,count($value)-1));
        };
        $identifier = static function($value): bool {
            return is_string($value) && preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D',$value) === 1;
        };
        $shape($evidence,['version','scope','contract_revision','target','connection','metadata_revision','unique_keys','collations']);
        if ($evidence['version'] !== 1 || $evidence['scope'] !== 'gens_read_supplied_evidence'
            || $evidence['contract_revision'] !== $required['contract_revision'] || $evidence['target'] !== $required['target']
            || $evidence['connection'] !== $required['connection'] || $evidence['metadata_revision'] !== Repository::revisionOf($metadata)
            || !$list($evidence['unique_keys']) || !$list($evidence['collations'])) {
            throw new \DomainException('Gens evidence identity or format mismatch.');
        }
        $keys = []; $seen = [];
        foreach ($evidence['unique_keys'] as $key) {
            $shape($key,['schema','table','name','columns','is_unique','is_disabled','has_filter','complete']);
            foreach (['schema','table','name'] as $field) if (!$identifier($key[$field])) throw new \DomainException('Invalid Gens unique-key identifier.');
            if (!$list($key['columns']) || !$key['columns']) throw new \DomainException('Gens key requires complete key columns.');
            foreach ($key['columns'] as $column) if (!$identifier($column)) throw new \DomainException('Invalid Gens key column.');
            if (count(array_unique($key['columns'])) !== count($key['columns'])) throw new \DomainException('Duplicate Gens key columns.');
            foreach (['is_unique','is_disabled','has_filter','complete'] as $field) if (!is_bool($key[$field])) throw new \DomainException('Gens key flags must be booleans.');
            $identity = $key['schema'].'.'.$key['table'].'.'.$key['name'];
            if (isset($seen[$identity])) throw new \DomainException('Duplicate Gens unique-key evidence.');
            $seen[$identity] = true;
            if ($key['is_unique'] && !$key['is_disabled'] && !$key['has_filter'] && $key['complete']) $keys[] = $key;
        }
        $collations = [];
        foreach ($evidence['collations'] as $record) {
            $shape($record,['schema','table','column','collation']);
            foreach (['schema','table','column','collation'] as $field) if (!$identifier($record[$field])) throw new \DomainException('Invalid Gens collation evidence.');
            $identity = $record['schema'].'.'.$record['table'].'.'.$record['column'];
            if (isset($collations[$identity])) throw new \DomainException('Duplicate Gens collation evidence.');
            $collations[$identity] = $record['collation'];
        }
        $errors = [];
        foreach ($required['unique_keys'] as $request) {
            $matched = false;
            foreach ($keys as $key) if ($key['schema'] === $request['schema'] && $key['table'] === $request['table']
                && !array_diff($key['columns'],$request['columns'])) { $matched = true; break; }
            if (!$matched) $errors[] = 'Gens uniqueness evidence missing: '.$request['purpose'].'.';
        }
        foreach ($required['text_comparisons'] as $request) {
            $names = [];
            foreach ($request['columns'] as $column) {
                $identity = $column['schema'].'.'.$column['table'].'.'.$column['column'];
                if (!isset($collations[$identity])) $errors[] = 'Gens collation evidence missing: '.$identity.'.';
                else $names[] = $collations[$identity];
            }
            if ($request['purpose'] === 'join_equality' && count(array_unique($names)) > 1) {
                $errors[] = 'Gens joined text keys require identical supplied collations.';
            }
        }
        return ['version'=>1,'scope'=>'gens_supplied_key_and_collation_evidence','ok'=>!$errors,
            'errors'=>array_values(array_unique($errors)), 'contract_revision'=>$required['contract_revision'],
            'target'=>$required['target'],'connection'=>$required['connection'],'metadata_revision'=>$evidence['metadata_revision'],
            'evidence_revision'=>Repository::revisionOf($evidence),
            'unverified'=>['collector_authenticity','freshness','referential_integrity','parameter_collation',
                'collation_suitability','sql_server_execution','caller_authorization']];
    }

    /** Bounded column-storage evidence only; never a relationship uniqueness certificate. */
    public static function inspectGensReadMetadata(array $contract, array $metadata): array
    {
        $read = self::gensReadContract($contract);
        $errors = [];
        $rows = $metadata[$read['connection']] ?? [];
        if (!is_array($rows)) throw new \DomainException('Invalid Gens column metadata.');
        $column = static function(array $table, string $name) use ($rows, &$errors): ?array {
            $matches = [];
            foreach ($rows as $row) {
                if (!is_array($row) || ($row['table_name'] ?? null) !== $table['table']
                    || ($row['column_name'] ?? null) !== $name) continue;
                // Default metadataFetcher is dbo-scoped; explicitly supplied schema must agree.
                if (array_key_exists('schema_name', $row) && $row['schema_name'] !== 'dbo') continue;
                $matches[] = $row;
            }
            if (count($matches) !== 1) {
                $errors[] = 'Gens read requires one exact metadata row for '.$table['table'].'.'.$name.'.';
                return null;
            }
            return $matches[0];
        };
        $integerTypes = ['tinyint','smallint','int','bigint'];
        $textTypes = ['char','varchar','nchar','nvarchar'];
        $type = static function(?array $row): string {
            return is_string($row['data_type'] ?? null) ? strtolower($row['data_type']) : '';
        };
        $text = static function(?array $row) use ($type,$textTypes): bool {
            $length = $row['max_length'] ?? null;
            return in_array($type($row),$textTypes,true)
                && (is_int($length) || (is_string($length) && preg_match('/^-?[0-9]+$/D',$length)))
                && ((int)$length === -1 || (int)$length > 0);
        };
        $source = $read['source'];
        foreach (['family','contribution'] as $role) {
            $row = $column($source,$source[$role]);
            if ($row !== null && !in_array($type($row),$integerTypes,true)) $errors[] = 'Gens '.$role.' requires supported integer storage.';
        }
        if ($read['rank']['mode'] === 'stored') {
            $row = $column($source,$read['rank']['column']);
            if ($row !== null && !in_array($type($row),$integerTypes,true)) $errors[] = 'Gens stored rank requires supported integer storage.';
        }
        if ($read['rank']['mode'] === 'ordinal') foreach ($read['rank']['tie_breakers'] as $name) {
            $row = $column($source,$name);
            if ($row !== null && !in_array($type($row),$integerTypes,true) && !$text($row)) $errors[] = 'Gens tie-breaker requires supported text or integer storage.';
        }
        $sourceKey = $column($source,$source['lookup_key']);
        if ($read['layout'] === 'inline') {
            if ($sourceKey !== null && !$text($sourceKey)) $errors[] = 'Inline Gens character lookup requires text storage with known length.';
        } else {
            $character = $read['character'];
            $name = $column($character,$character['name']);
            if ($name !== null && !$text($name)) $errors[] = 'Gens character name requires text storage with known length.';
            $characterKey = $column($character,$character['lookup_key']);
            if ($sourceKey !== null && $characterKey !== null) {
                $sameInteger = in_array($type($sourceKey),$integerTypes,true) && $type($sourceKey) === $type($characterKey);
                $sameText = $text($sourceKey) && $text($characterKey) && $type($sourceKey) === $type($characterKey)
                    && (int)$sourceKey['max_length'] === (int)$characterKey['max_length'];
                if (!$sameInteger && !$sameText) $errors[] = 'Gens join keys require matching supported SQL type and text length.';
            }
        }
        return ['ok'=>!$errors,'errors'=>array_values(array_unique($errors)),
            'scope'=>'gens_column_storage_only','contract_revision'=>Repository::revisionOf($contract),
            'unverified'=>['relationship_uniqueness','referential_integrity','collation','sql_server_execution']];
    }

    /** Pure, versioned read projection. Not a mutation contract or a runtime/cache cutover. */
    public static function readProjection(array $contract): array
    {
        $contract = self::validate($contract);
        $specs = \WebEngine\Backend\Database\Universal\SemanticMapper::domainSpecifications();
        $groups = [];
        foreach ($contract['catalog'] as $group) $groups[$group['table']['key']] = $group;
        $domains = []; $represented = [];
        foreach (['account','online_status','account_character','character'] as $domain) {
            $spec = $specs[$domain]; $tableKey = $spec['constant'];
            $group = $groups[$tableKey] ?? null;
            $columns = [];
            foreach ($spec['columns'] as $role=>$column) {
                $key = $column['constant'] ?? null;
                $present = $key !== null && isset($group['columns'][$key]);
                // A familiar key in another table is not evidence of column ownership.
                if (!$present && $key !== null && isset($contract['mappings'][$key])) {
                    throw new \DomainException('Draft read column belongs to another catalog group.');
                }
                $columns[$role] = ['status'=>$present ? 'matched' : 'missing',
                    'column'=>$present ? $contract['mappings'][$key] : null];
                if ($present) $represented[$key] = true;
            }
            if ($group !== null) {
                // Draft v1 has no reviewed schema field. Do not silently discard extensions.
                if (array_key_exists('schema', $group) && $group['schema'] !== 'dbo') {
                    throw new \DomainException('Draft v1 read projection requires explicit schema evolution.');
                }
                $represented[$tableKey] = true;
            }
            $domains[$domain] = ['status'=>$group !== null ? 'matched' : 'missing',
                'connection'=>$group['connection'] ?? null, 'schema'=>'dbo',
                'table'=>$group !== null ? $contract['mappings'][$tableKey] : null,
                'columns'=>$columns];
        }
        $revision = Repository::revisionOf($contract);
        $identity = ['namespace'=>'omnidragon.draft.read-projection',
            'projection_version'=>self::READ_PROJECTION_VERSION,
            'scope'=>self::READ_PROJECTION_SCOPE, 'contract_revision'=>$revision];
        // Identity only: never a schema fingerprint, credential key or authorization grant.
        $identity['key'] = Repository::revisionOf($identity);
        return ['version'=>self::READ_PROJECTION_VERSION, 'scope'=>self::READ_PROJECTION_SCOPE,
            'contract_revision'=>$revision, 'cache_identity'=>$identity,
            'mapping'=>['domains'=>$domains],
            'unprojected_keys'=>array_keys(array_diff_key($contract['mappings'], $represented))];
    }
    public function stage(array $contract, string $revision): void
    {
        $contract = self::validate($contract);
        $this->config->update('webengine', function(array $stored) use ($contract,$revision): array {
            Repository::assertRevision($stored, $revision);
            if (!hash_equals($contract['target'], self::target($this->config->legacy()))) throw new \DomainException('Autodraft belongs to another database configuration.');
            // A replacement draft must never silently lose a reviewed commerce
            // contract. The extension is carried when the replacement still
            // accepts it, and a replacement that cannot keep it is refused with
            // the reason, because every commerce surface depends on it.
            $contract = \WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory::carryExtension(
                $contract,
                [$stored['game_autodraft']['draft'] ?? null, $stored['game_autodraft']['active'] ?? null],
                $this->config->legacy()
            );
            $stored['game_autodraft']['draft'] = $contract;
            return $stored;
        });
    }
    /**
     * Records the commerce mode of the draft and of the active contract.
     *
     * The draft is the only authority that configures commerce, so the mode is
     * recorded there and nowhere else. The active contract carries it too, so
     * the change is in force immediately and survives the next activation
     * instead of being lost by it.
     *
     * The write is revision-guarded and every contract it touches is validated
     * before it is stored, so a mode that cannot be honoured is refused rather
     * than written.
     *
     * @param string $mode safe or unsafe.
     * @param string $evidence The owner's own statement of the decision.
     */
    public function setCommerceMode(string $mode, string $evidence, string $revision): void
    {
        $mode = \WebEngine\Backend\Omniversal\Commerce\CommerceMode::normalize($mode);
        $evidence = trim($evidence);
        if (strlen($evidence) > 2000) throw new \DomainException('The commerce mode statement is too long.');
        $this->config->update('webengine', function (array $stored) use ($mode, $evidence, $revision): array {
            Repository::assertRevision($stored, $revision);
            $changed = false;
            foreach (['draft', 'active'] as $slot) {
                $contract = $stored['game_autodraft'][$slot] ?? null;
                if (!is_array($contract)) continue;
                $contract[\WebEngine\Backend\Omniversal\Commerce\CommerceMode::DRAFT_KEY] = ['mode' => $mode, 'evidence' => $evidence];
                $stored['game_autodraft'][$slot] = self::validate($contract);
                $changed = true;
            }
            if (!$changed) throw new \DomainException('There is no universal draft to carry the commerce mode. Create a draft first.');
            return $stored;
        });
    }

    /**
     * The commerce enablement of the activated and the staged contract.
     *
     * The switches belong to the draft, because the draft is the only
     * authority that configures commerce and the only place the owner can
     * reach. A toggle that lives in a store nobody can write is a toggle that
     * closes the Webshop, the Item Market and the Workshop forever.
     *
     * @param array<string,bool> $subsystems The subsystem switches.
     */
    public function setCommerceToggles(bool $enabled, array $subsystems, string $revision): void
    {
        $this->config->update('webengine', function (array $stored) use ($enabled, $subsystems, $revision): array {
            Repository::assertRevision($stored, $revision);
            $changed = false;
            foreach (['draft', 'active'] as $slot) {
                $contract = $stored['game_autodraft'][$slot] ?? null;
                if (!is_array($contract)) continue;
                if (!is_array($contract['commerce'] ?? null)) {
                    try {
                        $template = \WebEngine\Backend\Database\Universal\Commerce\CommerceCandidate::template($contract, []);
                        $contract['commerce'] = \WebEngine\Backend\Database\Universal\Commerce\CommerceCandidate::fromDraft($contract, $template, $this->config->legacy(), false);
                    } catch (\Throwable $e) {
                        $contract['commerce'] = ['enabled' => $enabled, 'subsystems' => $subsystems];
                    }
                }
                $contract['commerce']['enabled'] = $enabled;
                $contract['commerce']['subsystems'] = array_replace(
                    ['storage' => false, 'economy' => false, 'recipes' => false],
                    array_filter($subsystems, static function ($value): bool { return $value === true; })
                );
                $stored['game_autodraft'][$slot] = $contract;
                $changed = true;
            }
            if (!$changed) throw new \DomainException('There is no universal draft to configure. Create a draft first.');
            return $stored;
        });
    }

    /**
     * The commerce mode of the staged draft and of the active contract.
     *
     * @return array{draft:?string,active:?string}
     */
    public function commerceModes(): array
    {
        $stored = $this->config->json('webengine')['game_autodraft'] ?? [];
        $mode = static function ($contract): ?string {
            if (!is_array($contract)) return null;
            return \WebEngine\Backend\Omniversal\Commerce\CommerceMode::resolve($contract);
        };
        return ['draft' => $mode($stored['draft'] ?? null), 'active' => $mode($stored['active'] ?? null)];
    }

    public function check(callable $fetch, ?array $contract = null): array
    {
        $this->config->forget('webengine');
        $contract = self::validate($contract ?? ($this->config->json('webengine')['game_autodraft']['draft'] ?? []));
        $result = self::inspect($contract, $this->config->legacy(), $fetch);
        if (!is_array($contract['commerce'] ?? null)) {
            // A draft without a commerce contract cannot serve the Webshop, the
            // Item Market, the Workshop or the warehouse and inventory
            // surfaces. The check must say so before the draft becomes the
            // runtime authority, not after every surface starts refusing.
            $notice = 'This draft has no commerce contract. Import the commerce contract into the draft and check again before activating: the Webshop, the Player Item Market, the Workshop and the warehouse and inventory surfaces cannot resolve a commerce contract without it.';
            if ($this->commerceExpected()) {
                $result['ok'] = false;
                $result['errors'][] = $notice;
            } else {
                $result['warnings'][] = $notice.' Commerce is not switched on for this deployment, so this does not block activation.';
            }
        }
        return $result;
    }
    /**
     * Whether this deployment still expects the commerce surfaces to work.
     *
     * Only an explicit switch says so. A deployment that never enabled
     * commerce must still be able to activate its draft, so the gap is
     * reported as a warning there rather than as a refusal.
     */
    private function commerceExpected(): bool
    {
        $webengine = $this->config->json('webengine', []);
        if (isset($webengine['game_autodraft']['active']['commerce']['enabled'])) {
            return (bool)$webengine['game_autodraft']['active']['commerce']['enabled'];
        }
        if (isset($webengine['game_autodraft']['draft']['commerce']['enabled'])) {
            return (bool)$webengine['game_autodraft']['draft']['commerce']['enabled'];
        }
        $commerce = $this->config->json('commerce-core', []);
        return is_array($commerce)
            && array_key_exists('enabled', $commerce)
            && (bool)$commerce['enabled'];
    }
    /** Validate staged setup settings without reading or writing installed configuration. */
    public static function inspect(array $contract, array $settings, callable $fetch): array
    {
        $contract = self::validate($contract);
        if (!hash_equals($contract['target'], self::target($settings))) throw new \DomainException('Autodraft belongs to another database configuration.');
        if (($contract['capabilities']['website_account_identity'] ?? false) && !empty($settings['SQL_USE_2_DB']) && $settings['SQL_DB_NAME'] !== $settings['SQL_DB_2_NAME']) throw new \DomainException('Website account identities require account and game tables in the same database.');
        $metadata = []; $groups = []; $errors = [];
        foreach ($contract['catalog'] as $group) {
            $connection = $group['connection'];
            if (!array_key_exists($connection, $metadata)) {
                try { $metadata[$connection] = $fetch($connection); }
                catch (\Throwable $error) { throw new \DomainException('Autodraft check failed. Verify database connectivity and metadata permissions.', 0, $error); }
                if (!is_array($metadata[$connection])) throw new \DomainException('Invalid autodraft database metadata.');
            }
            $tableKey = $group['table']['key'];
            $group['table']['default'] = $group['table']['value'] = $contract['mappings'][$tableKey];
            foreach ($group['columns'] as $key=>&$column) $column['default'] = $column['value'] = $contract['mappings'][$key];
            unset($column);
            $groups[$tableKey] = $group;
        }
        $report = (new DraftCreator())->detect(['contract'=>['name'=>'Autodraft', 'groups'=>$groups]], $metadata, 'contract');
        foreach ($report['mappings'] as $key=>$value) if ($value !== $contract['mappings'][$key]) $errors[] = 'Exact saved mapping is no longer available: '.$key;
        if (!$report['complete']) $errors[] = 'Required mappings are missing, ambiguous or use incompatible SQL storage.';
        if (array_key_exists('gens_read', $contract)) {
            $gens = self::inspectGensReadMetadata($contract, $metadata);
            $errors = array_merge($errors, $gens['errors']);
        }
        if (!empty($contract['adapter']['validate_password_storage'])) {
            $account = $groups['_TBL_MI_']; $rows = [];
            foreach ($metadata[$account['connection']] as $row) if (($row['table_name'] ?? null) === $account['table']['value']) $rows[$row['column_name']] = $row;
            try {
                $codec = PasswordCodec::fromConfig($settings);
                $password = $rows[$contract['mappings']['_CLMN_PASSWD_']] ?? [];
                $codec->assertStorage(['DATA_TYPE'=>$password['data_type'] ?? '', 'CHARACTER_MAXIMUM_LENGTH'=>$password['max_length'] ?? null], (int)($settings['password_max_len'] ?? 10));
                $username = $rows[$contract['mappings']['_CLMN_USERNM_']] ?? [];
                if (!in_array(strtolower((string)($username['data_type'] ?? '')), ['char','varchar','nchar','nvarchar'], true) || !is_numeric($username['max_length'] ?? null) || ((int)$username['max_length'] !== -1 && (int)$username['max_length'] < (int)($settings['username_max_len'] ?? 10))) throw new \DomainException('Autodraft username storage is incompatible.');
                if ($codec->mode() === 'wzmd5' && empty($password['has_wzmd5'])) throw new \DomainException('The configured WZ MD5 function is missing.');
            } catch (\DomainException $error) { $errors[] = $error->getMessage(); }
        }
        if (isset($contract['commerce'])) {
            try {
                $commerce=\WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory::inspect($contract,$settings,$fetch);
                $errors=array_merge($errors,$commerce['errors']);
            } catch (\DomainException $error) { $errors[]=$error->getMessage(); }
        }
        // The review must show what activating this draft decides, so the
        // operator sees the capability and limit difference before it applies.
        $authority = self::authorityReview($contract);
        if (array_key_exists('codec', $contract)) {
            $declared = self::codecContract($contract);
            $effective = null;
            try { $effective = PasswordCodec::fromConfig($settings)->mode(); } catch (\DomainException $error) { $effective = null; }
            $authority['codec'] = ['mode'=>$declared['mode'], 'case_sensitive'=>$declared['case_sensitive'], 'deployment_mode'=>$effective];
            if ($effective !== null && $effective !== $declared['mode']) {
                $errors[] = 'The draft password codec (' . $declared['mode'] . ') does not match the deployment password format (' . $effective . ').';
            }
        }
        $result = ['ok'=>!$errors, 'errors'=>$errors, 'groups'=>$report['groups'], 'authority'=>$authority, 'warnings'=>$authority['warnings']];
        if (isset($gens)) $result['gens_read'] = $gens;
        return $result;
    }
    public function activate(string $revision, callable $fetch): void
    {
        $this->config->update('webengine', function(array $stored) use ($revision,$fetch): array {
            Repository::assertRevision($stored, $revision);
            $contract = self::validate($stored['game_autodraft']['draft'] ?? []);
            if (!$this->check($fetch, $contract)['ok']) throw new \DomainException('Autodraft validation failed. Active configuration was not changed.');
            $stored['game_autodraft']['active'] = $contract;
            return $stored;
        });
    }
    /** Explicit rollback only; a broken active contract never silently falls back. */
    public function deactivate(string $revision): void
    {
        $this->config->update('webengine', static function(array $stored) use ($revision): array {
            Repository::assertRevision($stored, $revision);
            if (empty($stored['server_files'])) throw new \DomainException('Restore a legacy configuration before rolling back autodraft runtime.');
            unset($stored['game_autodraft']['active']);
            return $stored;
        });
    }
    public function load(): array
    {
        $contract = $this->active();
        // The marker tells the runtime that these capabilities and limits are the
        // sole authority, so a consumer never inherits a discovery default or a
        // legacy profile value for a capability the draft does not declare.
        $constants = $contract['mappings'] + ['_GENS_RANK_MODE_'=>$contract['gens_rank_mode'], 'WEBENGINE_GAME_CAPABILITIES'=>self::publishedCapabilities($contract), 'WEBENGINE_GAME_LIMITS'=>$contract['limits'], 'WEBENGINE_GAME_AUTHORITY'=>'draft'];
        // The draft owns the logical connection of every table it maps, so a
        // reader never resolves a connection from the discovery mapping.
        $constants['WEBENGINE_GAME_CONNECTIONS'] = self::publishedConnections($contract);
        // Publish exact contract membership; ambient constants are never reviewed evidence.
        $constants['WEBENGINE_GAME_MAPPINGS'] = $contract['mappings'];
        // The reviewed commerce contract owns the item codec and width, so every
        // storage consumer resolves the same binary cell instead of the
        // discovery inference. A contract without a commerce section publishes
        // nothing and keeps every deployment decision.
        $itemFormat = self::extractItemFormat($contract);
        if ($itemFormat['declared']) {
            $constants['WEBENGINE_GAME_ITEM_FORMAT'] = ['item_bytes'=>$itemFormat['item_bytes'],
                'codec_family'=>$itemFormat['codec'], 'layout_id'=>$itemFormat['layout_id']];
        }
        // The reviewed Gens relationship owns the Gens read when the draft
        // declares it. A draft that declares nothing about Gens publishes
        // nothing, so the Gens read keeps the behavior it always had.
        $revision = null;
        $gensRead = self::publishedGensRead($contract, $revision);
        if ($gensRead !== null) $constants['WEBENGINE_GAME_GENS_READ'] = $gensRead;
        // The reviewed storage containers own the warehouse containers when
        // the draft names them. A draft that names no container publishes
        // nothing, so the storage path keeps the behavior it always had.
        $storage = self::publishedStorage($contract, $revision);
        if ($storage !== null) $constants['WEBENGINE_GAME_STORAGE'] = $storage;
        // Check every conflict before defining anything; PHP constants cannot be rolled back.
        foreach ($constants as $key=>$value) if (defined($key) && constant($key) !== $value) throw new \DomainException('Cannot switch autodraft runtime within a running request.');
        foreach ($constants as $key=>$value) if (!defined($key)) define($key, $value);
        return $contract['content'];
    }
    /**
     * The reviewed Gens read decision of an activated draft.
     *
     * The published authority carries the resolved read contract and the
     * identity the relationship evidence must belong to, so a reader never
     * resolves the Gens connection, the Gens identifiers, the relationship or
     * the rank semantics from several sources.
     *
     * @return array<string,mixed>|null The published authority, or null when the draft declares no Gens read.
     */
    private static function publishedGensRead(array $contract, ?string &$revision = null): ?array
    {
        if (!array_key_exists('gens_read', $contract)) return null;
        $read = self::resolveGensReadContract($contract);
        $revision = $revision ?? Repository::revisionOf($contract);
        return ['version'=>1, 'scope'=>'gens_read_authority',
            'contract_revision'=>$revision,
            'target'=>$contract['target'],
            'connection'=>$read['connection'],
            'capabilities'=>['gens'=>($contract['capabilities']['gens'] ?? false)===true,
                'gens_read'=>($contract['capabilities']['gens_read'] ?? false)===true],
            'plan'=>$read];
    }
    /**
     * The reviewed storage containers of an activated draft.
     *
     * The published authority carries the resolved containers and the identity
     * the draft they belong to, so a reader never resolves the table, the
     * columns or the connection of a container from several sources.
     *
     * @return array<string,mixed>|null The published authority, or null when the draft names no container.
     */
    private static function publishedStorage(array $contract, ?string &$revision = null): ?array
    {
        if (!array_key_exists('storage', $contract)) return null;
        $storage = self::resolveStorageContract($contract);
        $revision = $revision ?? Repository::revisionOf($contract);
        return ['version'=>1, 'scope'=>'storage_authority',
            'contract_revision'=>$revision,
            'target'=>$contract['target'],
            'containers'=>$storage['containers']];
    }
    /**
     * The logical connection of every table a contract maps.
     *
     * The table identifier and the connection it lives on are one reviewed
     * decision. Publishing them together keeps a reader from resolving the
     * table from the draft and the connection from the discovery mapping.
     *
     * @return array<string,string>
     */
    private static function publishedConnections(array $contract): array
    {
        $connections = [];
        foreach ($contract['catalog'] as $group) {
            $table = $group['table']['key'] ?? null;
            $connection = $group['connection'] ?? null;
            if (is_string($table) && $table !== '' && is_string($connection) && $connection !== '') {
                $connections[$table] = $connection;
            }
        }
        return $connections;
    }
}
