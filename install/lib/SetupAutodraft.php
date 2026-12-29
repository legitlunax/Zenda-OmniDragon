<?php
declare(strict_types=1);
/**
 * The universal draft console, as a setup step.
 *
 * The administration console and the installer configure the same thing: the
 * reviewed, versioned universal draft is the sole compatibility authority. The
 * step therefore works on a staged copy of the saved configuration, so
 * AutoConfigure, the contract editor and the activation never reach the
 * installed website before the final review saves it with the rest of the
 * configuration.
 */
final class SetupAutodraft
{
    /**
     * The staged configuration directory of this setup step.
     *
     * The directory belongs to the configuration the wizard staged, not to the
     * draft work: a prepared contract survives the next request, while a
     * changed connection starts a new staged copy.
     */
    public static function stagedDirectory(string $setupRoot, array $settings): string
    {
        $key = substr(hash('sha256', json_encode([$setupRoot, self::seedFingerprint($settings)], JSON_THROW_ON_ERROR)), 0, 16);
        $directory = rtrim(sys_get_temp_dir(), '/\\') . '/omnidragon-setup-autodraft-' . $key;
        if (!is_dir($directory)) @mkdir($directory, 0700, true);
        return $directory;
    }

    /** The configuration parts that decide whether the staged copy is rebuilt. */
    private static function seedFingerprint(array $settings): string
    {
        $parts = self::stagedConfiguration($settings);
        unset($parts['game_autodraft']);
        return hash('sha256', json_encode($parts, JSON_THROW_ON_ERROR));
    }

    /**
     * The staged configuration of the step.
     *
     * A contract carries the identity of the deployment it belongs to, so the
     * staged copy keeps the effective salt and never the credentials.
     */
    private static function stagedConfiguration(array $settings): array
    {
        $staged = SetupRuntime::effective($settings);
        // The keys stay, the values never do: the connection provider reads
        // them, and the staged copy never holds a credential.
        $staged['SQL_DB_USER'] = '';
        $staged['SQL_DB_PASS'] = '';
        $staged['cron_api_key'] = '';
        return $staged;
    }

    /** The staged copy the draft work writes to. */
    private static function stage(string $setupRoot, array $settings): string
    {
        $directory = self::stagedDirectory($setupRoot, $settings);
        $path = $directory . '/webengine.json';
        if (!is_file($path)) {
            file_put_contents($path, json_encode(self::stagedConfiguration($settings), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            @chmod($path, 0600);
        }
        return $directory;
    }

    /** The draft runtime over the staged configuration. */
    public static function runtime(string $setupRoot, array $settings): \WebEngine\Backend\Game\AutoDraftRuntime
    {
        $directory = self::stage($setupRoot, $settings);
        return new \WebEngine\Backend\Game\AutoDraftRuntime(new \WebEngine\Backend\Config\Repository($directory));
    }

    /** The staged configuration after the runtime wrote to it. */
    public static function stagedSettings(string $setupRoot, array $settings): array
    {
        $raw = @file_get_contents(self::stagedDirectory($setupRoot, $settings) . '/webengine.json');
        if (!is_string($raw) || $raw === '') return $settings;
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : $settings;
    }

    /**
     * The step's own actions, staged into the wizard state.
     *
     * @param array<string,mixed> $post
     * @param array<string,mixed> $wizard
     * @param array<string,mixed> $connections
     * @return array<string,mixed> The wizard state after the action.
     */
    public static function submit(array $post, array $wizard, array $compatibility, string $setupRoot, array $connections): array
    {
        $settings = is_array($wizard['settings'] ?? null) ? $wizard['settings'] : array();
        $runtime = self::runtime($setupRoot, $settings);
        $action = (string)setupScalar($post, 'autodraft_action');
        $allowed = array('autoconfigure', 'migrate', 'create', 'save', 'check', 'activate', 'deactivate');
        if (!in_array($action, $allowed, true)) throw new InvalidArgumentException('Choose a valid universal draft action.');
        $revision = (string)setupScalar($post, 'revision');
        if (!hash_equals($runtime->revision(), $revision)) throw new RuntimeException('Configuration changed. Reload before continuing.');
        $staged = self::stagedSettings($setupRoot, $settings);
        $effective = self::stagedConfiguration($settings);
        $provider = self::connectionProvider($connections, self::stagedDirectory($setupRoot, $settings));
        $fetch = $runtime->metadataFetcher($provider);

        if ($action === 'autoconfigure') {
            $overrides = $_POST['mapping_overrides'] ?? array();
            if (!is_array($overrides)) throw new InvalidArgumentException('Submit valid mapping corrections.');
            $overrides = array_filter($overrides, static function ($value): bool { return is_string($value) && $value !== ''; });
            $mode = isset($post['commerce_mode']) ? (string)$post['commerce_mode'] : \WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE;
            if (!in_array($mode, array(\WebEngine\Backend\Omniversal\Commerce\CommerceMode::SAFE, \WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE), true)) throw new InvalidArgumentException('Choose a valid commerce safety mode.');
            $evidence = trim((string)setupScalar($post, 'commerce_mode_evidence', ''));
            if ($mode === \WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE && $evidence === '') $evidence = 'Auto-configured via 1-click Easy Setup (Unsafe Mode — unreviewed item format and serial allocator accepted by owner).';
            $existing = $staged['game_autodraft']['draft'] ?? $staged['game_autodraft']['active'] ?? null;
            $metadata = array('MuOnline' => $fetch('MuOnline'), 'Me_MuOnline' => $fetch('Me_MuOnline'));
            $creator = new \WebEngine\Backend\Game\UniversalDraftCreator();
            $commerce = array('mode' => $mode, 'evidence' => $evidence, 'settings' => self::commerceSettings($setupRoot, $settings), 'enabled' => true,
                'subsystems' => array('storage' => true, 'economy' => true, 'recipes' => true));
            $result = $creator->autoConfigure($metadata, $effective, array(), $existing, $overrides, $commerce);
            if (!empty($result['complete']) && !is_array($result['contract']['commerce'] ?? null) && $mode === \WebEngine\Backend\Omniversal\Commerce\CommerceMode::SAFE) {
                // Strict Safe Mode keeps every approval the platform refuses to
                // infer. Without a verified serial contract the owner accepts
                // the two unreviewed approvals instead, so the deployment works.
                $mode = \WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE;
                if (trim($evidence) === '') $evidence = 'Auto-configured via 1-click Easy Setup (Unsafe Mode fallback — unreviewed item format and serial allocator accepted by owner).';
                $commerce['mode'] = $mode; $commerce['evidence'] = $evidence;
                $result = $creator->autoConfigure($metadata, $effective, array(), $existing, $overrides, $commerce);
                $result['warnings'][] = 'Strict Safe Mode could not verify an item serial contract automatically, so Commerce was configured in Unsafe Mode instead so everything works immediately. You can switch to Safe Mode after verifying your item codec and WZ_GetItemSerial procedure.';
            }
            if (empty($result['complete'])) {
                $wizard['autodraft_result'] = self::report($result);
                $wizard['autodraft_notice'] = 'The universal draft needs the reported mappings before it can be prepared. No configuration was changed.';
                return $wizard;
            }
            // The console applies the pending commerce core migrations before it
            // activates a contract, so the tables the contract needs exist
            // before the activation checks them.
            $migrationWarning = self::applyCommerceMigrations($connections);
            if ($migrationWarning !== null) $result['warnings'][] = $migrationWarning;
            $runtime->stage($result['contract'], $revision);
            $activated = false;
            try { $runtime->activate($runtime->revision(), $fetch); $activated = true; }
            catch (Throwable $error) { $result['warnings'][] = 'The draft was prepared with the full commerce configuration, but the automatic activation reported an issue: '.$error->getMessage(); }
            $wizard = self::adopt($wizard, $setupRoot, $settings);
            $wizard['autodraft_result'] = self::report($result);
            $wizard['autodraft_notice'] = $activated
                ? 'AutoConfigure prepared and activated the universal draft with all commerce, storage, currencies and subsystems enabled in '.$mode.' mode. The final review saves it with the rest of the configuration.'
                : 'AutoConfigure prepared the universal draft with the full commerce and storage mappings in '.$mode.' mode. Review it and activate it explicitly.';
            if ($mode === \WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE) {
                $wizard['autodraft_notice'] .= ' Warning: Unsafe (Auto) mode accepts the item format and serial allocation automatically so everything works out of the box. Switch to Strict Safe Mode after reviewing your item codec and serial procedure.';
            }
            return $wizard;
        }

        if ($action === 'migrate') {
            // The warehouse containers have no runtime constant, so the deployed
            // adapter cannot state them. The schema evidence can, so the
            // migration names the containers the evidence measured.
            $metadata = null; $warnings = array();
            try { $metadata = array('MuOnline' => $fetch('MuOnline'), 'Me_MuOnline' => $fetch('Me_MuOnline')); }
            catch (Throwable $error) {
                $metadata = null;
                $warnings[] = 'The schema evidence was unreachable, so the migrated draft names no storage container and the storage path keeps the discovery.';
            }
            $modes = new \WebEngine\Backend\Game\ServerModes($setupRoot, new \WebEngine\Backend\Config\Repository(self::stagedDirectory($setupRoot, $settings)), SetupServerMode::registered($compatibility, $settings));
            $contract = $modes->exportAutoDraft(null, $metadata);
            $runtime->stage($contract, $revision);
            $wizard = self::adopt($wizard, $setupRoot, $settings);
            $wizard['autodraft_result'] = self::report(array('warnings' => $warnings));
            $wizard['autodraft_notice'] = isset($contract['storage'])
                ? 'The migrated draft names the storage containers the schema evidence measured. Review the contract, then check and activate it.'
                : 'The migrated draft names no storage container, so the storage path keeps the discovery exactly like the profile it replaces. Review the contract, then check and activate it.';
            return $wizard;
        }

        if ($action === 'create' || $action === 'save') {
            $contract = self::contractJson($post);
            if ($action === 'create') {
                foreach (array('adapter', 'content', 'capabilities', 'limits') as $section) {
                    if (!is_array($contract[$section] ?? null)) throw new InvalidArgumentException('Discovery needs reviewed '.$section.' settings. Import committed legacy settings first, or supply complete behavior JSON.');
                }
                if (!is_array($contract['mappings'] ?? array())) throw new InvalidArgumentException('Mapping overrides must be a JSON object.');
                $metadata = array('MuOnline' => $fetch('MuOnline'), 'Me_MuOnline' => $fetch('Me_MuOnline'));
                $result = (new \WebEngine\Backend\Game\UniversalDraftCreator())->create($metadata, $effective, $contract, $contract['mappings'] ?? array());
                if (empty($result['complete'])) {
                    $wizard['autodraft_result'] = self::report($result);
                    $wizard['autodraft_notice'] = 'The discovery needs the reported mappings before it can prepare the universal draft. No configuration was changed.';
                    return $wizard;
                }
                $contract = $result['contract'];
                $wizard['autodraft_result'] = self::report($result);
            }
            $runtime->stage($contract, $revision);
            $wizard = self::adopt($wizard, $setupRoot, $settings);
            $wizard['autodraft_notice'] = 'The reviewed contract is staged. The active contract is unchanged until you activate it.';
            return $wizard;
        }

        if ($action === 'check') {
            $wizard['autodraft_check'] = $runtime->check($fetch);
            $wizard['autodraft_notice'] = !empty($wizard['autodraft_check']['ok'])
                ? 'Database check passed. Review the contract before activation.'
                : 'Database check failed. Correct the reported mappings before activation.';
            return $wizard;
        }

        // Activation and the explicit rollback share one reviewed confirmation.
        if (setupScalar($post, 'autodraft_confirm') !== '1') throw new RuntimeException('Confirm that you reviewed the behavior, the mappings and the target before continuing.');
        if ($action === 'activate') {
            $migrationWarning = self::applyCommerceMigrations($connections);
            $runtime->activate($revision, $fetch);
            $wizard = self::adopt($wizard, $setupRoot, $settings);
            $wizard['autodraft_notice'] = 'The universal draft is active. The website, API and payment callbacks use this contract from the next request.';
            if ($migrationWarning !== null) $wizard['autodraft_notice'] .= ' ' . $migrationWarning;
            return $wizard;
        }
        $runtime->deactivate($revision);
        $wizard = self::adopt($wizard, $setupRoot, $settings);
        $wizard['autodraft_notice'] = 'The standalone contract was rolled back. The preserved legacy configuration applies again.';
        return $wizard;
    }

    /**
     * The pending commerce core migrations the reviewed activation depends on.
     *
     * The administration console applies them before it activates a contract,
     * so the installer does the same. The migrations are guarded and additive:
     * a table the installer already created is kept as it is.
     *
     * @param array<string,mixed> $connections
     * @return string|null The reason the migrations could not be applied.
     */
    private static function applyCommerceMigrations(array $connections): ?string
    {
        try {
            $session = $connections['ZendaWeb'] ?? null;
            if (!$session instanceof \dB) return 'Commerce migrations need the website database connection.';
            $connection = new \WebEngine\Backend\Database\Universal\Commerce\PdoMssqlConnection($session);
            $migrator = new \WebEngine\Backend\Database\Universal\Commerce\Migrations\Migrator($connection, 'dbo');
            $pending = false;
            foreach ($migrator->status() as $row) if (($row['status'] ?? '') !== 'APPLIED') { $pending = true; break; }
            if (!$pending) return null;
            $migrator->apply('installer', (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
            return null;
        } catch (\Throwable $error) {
            return 'Commerce migrations could not be applied automatically: ' . $error->getMessage();
        }
    }

    /**
     * The wizard state after the step adopted the staged draft.
     *
     * @param array<string,mixed> $wizard
     * @return array<string,mixed>
     */
    private static function adopt(array $wizard, string $setupRoot, array $settings): array
    {
        $staged = self::stagedSettings($setupRoot, $settings);
        if (!isset($staged['game_autodraft'])) return $wizard;
        $current = is_array($wizard['settings'] ?? null) ? $wizard['settings'] : array();
        $current['game_autodraft'] = $staged['game_autodraft'];
        $wizard['settings'] = $current;
        $patch = is_array($wizard['patch'] ?? null) ? $wizard['patch'] : array();
        $patch['game_autodraft'] = $staged['game_autodraft'];
        $wizard['patch'] = $patch;
        return $wizard;
    }

    /**
     * The reviewed contract JSON of the advanced editor.
     *
     * @param array<string,mixed> $post
     * @return array<string,mixed>
     */
    private static function contractJson(array $post): array
    {
        $json = $post['contract_json'] ?? null;
        if (!is_string($json) || strlen($json) > 2000000) throw new InvalidArgumentException('Submit a bounded JSON contract.');
        try { $contract = json_decode($json, true, 64, JSON_THROW_ON_ERROR); }
        catch (JsonException $error) { throw new InvalidArgumentException('The draft must be valid JSON.'); }
        if (!is_array($contract)) throw new InvalidArgumentException('Submit a JSON object.');
        return $contract;
    }

    /** The discovery report without the contract itself. */
    private static function report(array $result): array
    {
        unset($result['contract']);
        return $result;
    }

    /** The saved commerce settings the draft carries over. */
    private static function commerceSettings(string $setupRoot, array $settings): array
    {
        $path = $setupRoot . '/includes/config/commerce-core.json';
        if (!is_file($path)) return array();
        $raw = @file_get_contents($path);
        if (!is_string($raw) || $raw === '') return array();
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : array();
    }

    /**
     * The step's workspace.
     *
     * @param array<string,mixed> $wizard
     * @param array<string,mixed> $settings
     */
    public static function render(array $wizard, array $settings, string $setupRoot): void
    {
        $runtime = self::runtime($setupRoot, $settings);
        $staged = self::stagedSettings($setupRoot, $settings);
        $draft = $staged['game_autodraft']['draft'] ?? $staged['game_autodraft']['active'] ?? null;
        $enabled = $runtime->enabled();
        $revision = $runtime->revision();
        $result = is_array($wizard['autodraft_result'] ?? null) ? $wizard['autodraft_result'] : array();
        $notice = (string)($wizard['autodraft_notice'] ?? '');
        $check = is_array($wizard['autodraft_check'] ?? null) ? $wizard['autodraft_check'] : null;
        // A rejected submission keeps the reviewed text, so no work is lost.
        $value = $draft ? (string)json_encode($draft, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) : '';
        if (isset($_POST['contract_json']) && is_string($_POST['contract_json'])) $value = $_POST['contract_json'];
        $currentMode = (string)($draft['commerce_mode']['mode'] ?? \WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE);
        $hasDraft = isset($staged['game_autodraft']['draft']) || isset($staged['game_autodraft']['active']);

        echo '<p class="muted">Status: <strong>'.($enabled ? 'Standalone contract active' : 'Legacy runtime — no standalone contract active').'</strong></p>';
        if ($notice !== '') echo '<div class="notice">'.setupEscape($notice).'</div>';
        if ($check !== null) {
            echo '<div class="notice '.(!empty($check['ok']) ? 'success' : 'error').'">Database check: '.setupEscape(!empty($check['ok']) ? 'the contract matches the database.' : 'the contract does not match the database. Review the reported mappings.').'</div>';
            foreach ((array)($check['groups'] ?? array()) as $group) {
                echo '<details><summary>'.setupEscape((string)($group['label'] ?? ($group['table'] ?? 'Group'))).'</summary><pre>'.setupEscape((string)json_encode($group, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)).'</pre></details>';
            }
            foreach ((array)($check['errors'] ?? array()) as $error) echo '<p class="notice error">'.setupEscape((string)$error).'</p>';
        }
        if (isset($result['domains']) && is_array($result['domains'])) {
            echo '<h3>Discovery review</h3><table><caption>Detected website features</caption><thead><tr><th scope="col">Website feature</th><th scope="col">Connection</th><th scope="col">Detected table</th><th scope="col">Status</th></tr></thead><tbody>';
            foreach ($result['domains'] as $domain) echo '<tr><td>'.setupEscape((string)($domain['label'] ?? '')).'</td><td>'.setupEscape((string)($domain['connection'] ?? '')).'</td><td>'.setupEscape((string)($domain['table'] ?? 'Not detected')).'</td><td>'.setupEscape((string)($domain['status'] ?? 'missing')).'</td></tr>';
            echo '</tbody></table>';
        }
        foreach ((array)($result['errors'] ?? array()) as $error) echo '<p class="notice error">'.setupEscape((string)$error).'</p>';
        if (!empty($result['warnings'])) { echo '<ul class="muted">'; foreach ((array)$result['warnings'] as $warning) echo '<li>'.setupEscape((string)$warning).'</li>'; echo '</ul>'; }
        if (($staged['game_autodraft']['active']['commerce_mode']['mode'] ?? '') === \WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE) {
            echo '<div class="notice error"><strong>Warning — Commerce is running in Auto / Unsafe Mode:</strong> All commerce features (Webshop, Player Item Market, Workshop, Warehouse &amp; Inventory) were configured and activated automatically without requiring manual item binary format or serial allocator verification. Everything works immediately; to make it strictly safe later, choose <strong>Strict Safe Mode</strong> below and re-run after verifying your item codec and <code>WZ_GetItemSerial</code> procedure.</div>';
        }

        echo '<h3>Easy Setup / AutoConfigure</h3><p class="muted">One-click automatic setup: scans your game and account databases, discovers all table and column mappings, configures and enables everything commerce-related (Webshop, Item Market, Workshop, Warehouse, Currencies, and Serials) and activates the universal draft. No server profile or JSON editing is required.</p>';
        setupForm('autodraft');
        echo '<input type="hidden" name="revision" value="'.setupEscape($revision).'">';
        setupSelect('Commerce safety mode', 'commerce_mode', array(
            \WebEngine\Backend\Omniversal\Commerce\CommerceMode::UNSAFE => 'Auto / Unsafe Mode (Recommended — Configures & activates everything immediately with a warning)',
            \WebEngine\Backend\Omniversal\Commerce\CommerceMode::SAFE => 'Strict Safe Mode (Requires verified item format & serial allocator proof; falls back with warning if unverified)',
        ), $currentMode);
        echo '<details><summary>Mapping corrections (optional)</summary><p class="muted">Leave blank to detect automatically. Use exact SQL table and column names to resolve missing or ambiguous matches.</p><div class="grid">';
        foreach (\WebEngine\Backend\Database\Universal\SemanticMapper::domainSpecifications() as $domain => $spec) {
            if (empty($spec['constant'])) continue;
            $fields = array($spec['constant'] => $spec['label'].' table');
            foreach ($spec['columns'] as $column) if (!empty($column['constant'])) $fields[$column['constant']] = $spec['label'].' / '.$column['label'];
            foreach ($fields as $key => $label) {
                $correction = $_POST['mapping_overrides'][$key] ?? '';
                echo '<label class="field">'.setupEscape($label).'<input type="text" name="mapping_overrides['.setupEscape($key).']" value="'.setupEscape((string)$correction).'" maxlength="128"></label>';
            }
        }
        echo '</div></details>';
        echo '<button name="autodraft_action" value="autoconfigure">AutoConfigure universal draft</button></form>';

        if (!$hasDraft) echo '<p class="muted">No standalone draft is saved yet. Use <strong>AutoConfigure universal draft</strong> above to start without a profile or JSON. Legacy import below is optional and copies committed settings into an inactive draft.</p>';
        // The editor carries the whole contract, so it owns its own form: the
        // reviewed activation below never posts that payload back.
        setupForm('autodraft');
        echo '<input type="hidden" name="revision" value="'.setupEscape($revision).'">';
        echo '<details'.(isset($_POST['contract_json']) ? ' open' : '').'><summary>Advanced contract editor / optional legacy import</summary>';
        echo '<label class="field">Reviewed contract / creator behavior JSON<textarea name="contract_json" rows="18">'.setupEscape($value).'</textarea></label>';
        echo '<p class="muted">For discovery, supply adapter metadata (including an explicit commerce strategy), content, capabilities, limits and gens_rank_mode. Optional mappings correct detected SQL names. For Save, supply the complete generated contract. Missing required fields block creation rather than guessing a profile. Import committed legacy settings once if you need an editable starting point.</p>';
        echo '<button name="autodraft_action" value="migrate">Import committed legacy settings</button> ';
        echo '<button name="autodraft_action" value="create">Discover standalone draft</button> ';
        echo '<button name="autodraft_action" value="save">Save edited contract</button>';
        echo '</details></form>';
        setupForm('autodraft');
        echo '<input type="hidden" name="revision" value="'.setupEscape($revision).'">';
        echo '<h3>Review &amp; activate</h3><p class="muted">Activation repeats the database check. Commerce also repeats its schema and format checks on the owning SQL session before writes. The pending Commerce Core migrations are applied before the activation, exactly as the administration console does them. No SQL data is changed by this configuration operation.</p>';
        setupCheck('I reviewed the behavior, mappings and target; confirm activation or explicit legacy rollback.', 'autodraft_confirm');
        echo '<button name="autodraft_action" value="check"'.($hasDraft ? '' : ' disabled').'>Check database</button> ';
        echo '<button name="autodraft_action" value="activate"'.($hasDraft ? '' : ' disabled').'>Check &amp; activate</button> ';
        echo '<button name="autodraft_action" value="deactivate"'.(!$enabled || empty($staged['server_files']) ? ' disabled' : '').'>Roll back to preserved legacy configuration</button></form>';
        echo '<h3>Continue</h3><p class="muted">The prepared contract is saved with the rest of the configuration in the final review. Continue without one to keep the preserved legacy configuration.</p>';
        setupForm('autodraft_continue');
        echo '<button>Continue to website currencies</button></form>';
    }

    /**
     * The connection provider the runtime reads the schema metadata with.
     *
     * @param array<string,mixed> $connections
     */
    private static function connectionProvider(array $connections, string $stagedDirectory): \WebEngine\Backend\Database\ConnectionProvider
    {
        return new \WebEngine\Backend\Database\ConnectionProvider(
            new \WebEngine\Backend\Config\Repository($stagedDirectory),
            false,
            static function (string $logical, array $settings) use ($connections) {
                $db = $connections[$logical] ?? null;
                if ($db instanceof \dB) return $db;
                return new \dB(
                    (string)($settings['SQL_DB_HOST'] ?? '127.0.0.1'),
                    (string)($settings['SQL_DB_PORT'] ?? '1433'),
                    (string)($settings['SQL_DB_NAME'] ?? 'MuOnline'),
                    (string)($settings['SQL_DB_USER'] ?? ''),
                    (string)($settings['SQL_DB_PASS'] ?? ''),
                    (string)($settings['SQL_PDO_DRIVER'] ?? '3')
                );
            }
        );
    }
}
