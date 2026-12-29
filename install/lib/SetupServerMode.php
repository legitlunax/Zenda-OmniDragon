<?php
declare(strict_types=1);
/**
 * The Server Mode workspace, as a setup step.
 *
 * The administration console and the installer configure the same thing, so
 * they use the same authority: the staged configuration is a copy of the saved
 * one, and every draft, check and activation is the ServerModes service. The
 * staged copy is written into the wizard state, and the final review saves it
 * with the rest of the configuration.
 */
final class SetupServerMode
{
    /**
     * The deployed adapters of this deployment, exactly as the console registers them.
     *
     * @param array<string,mixed> $compatibility The deployed adapter registry.
     * @param array<string,mixed> $settings The staged website configuration.
     * @return array<string,array<string,mixed>>
     */
    public static function registered(array $compatibility, array $settings): array
    {
        $registered = array();
        foreach ($compatibility as $id => $profile) {
            if (!is_array($profile) || !is_string($profile['name'] ?? null) || !is_string($profile['file'] ?? null)) continue;
            $registered[(string)$id] = $profile;
        }
        foreach ((array)($settings['game_profiles'] ?? array()) as $id => $profile) {
            if (!preg_match('/^[a-z][a-z0-9-]*$/D', (string)$id) || !is_array($profile) || !is_string($profile['name'] ?? null) || !is_string($profile['file'] ?? null)) throw new RuntimeException('Invalid game profile registration.');
            $registered[(string)$id] = $profile;
        }
        return $registered;
    }

    /**
     * The staged configuration directory of this setup step.
     *
     * The directory belongs to the configuration the wizard staged, not to the
     * server mode work: a saved draft survives the next request, while a
     * changed connection starts a new staged copy.
     */
    public static function stagedDirectory(string $setupRoot, array $settings): string
    {
        $key = substr(hash('sha256', json_encode([$setupRoot, self::seedFingerprint($settings)], JSON_THROW_ON_ERROR)), 0, 16);
        $directory = rtrim(sys_get_temp_dir(), '/\\') . '/omnidragon-setup-servermode-' . $key;
        if (!is_dir($directory)) @mkdir($directory, 0777, true);
        return $directory;
    }

    /** The configuration parts that decide whether the staged copy is rebuilt. */
    private static function seedFingerprint(array $settings): string
    {
        $parts = $settings;
        unset($parts['server_modes'], $parts['server_files']);
        return hash('sha256', json_encode($parts, JSON_THROW_ON_ERROR));
    }

    /** The staged copy the server mode work writes to. */
    private static function stage(string $setupRoot, array $settings): string
    {
        $directory = self::stagedDirectory($setupRoot, $settings);
        $path = $directory . '/webengine.json';
        if (!is_file($path)) file_put_contents($path, json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        return $directory;
    }

    /**
     * The ServerModes service over the staged configuration.
     *
     * @param array<string,array<string,mixed>> $registered The deployed adapters.
     */
    public static function modes(string $setupRoot, array $settings, array $registered): \WebEngine\Backend\Game\ServerModes
    {
        $directory = self::stage($setupRoot, $settings);
        $repository = new \WebEngine\Backend\Config\Repository($directory);
        return new \WebEngine\Backend\Game\ServerModes($setupRoot, $repository, $registered);
    }

    /** The staged configuration after the service wrote to it. */
    public static function stagedSettings(string $setupRoot, array $settings): array
    {
        $raw = @file_get_contents(self::stagedDirectory($setupRoot, $settings) . '/webengine.json');
        if (!is_string($raw) || $raw === '') return $settings;
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : $settings;
    }

    /**
     * The deployed adapters the step offers as a base.
     *
     * @param array<string,array<string,mixed>> $registered
     * @return array<string,string>
     */
    public static function bases(array $registered): array
    {
        $bases = array();
        foreach ($registered as $id => $profile) $bases[(string)$id] = (string)($profile['name'] ?? $id);
        return $bases;
    }

    /**
     * The step's own actions, staged into the wizard state.
     *
     * @param array<string,mixed> $post
     * @param array<string,mixed> $wizard
     * @param array<string,mixed> $compatibility The deployed adapter registry.
     * @param array<string,mixed> $connections
     * @return array<string,mixed> The wizard state after the action.
     */
    public static function submit(array $post, array $wizard, array $compatibility, string $setupRoot, array $connections): array
    {
        $settings = is_array($wizard['settings'] ?? null) ? $wizard['settings'] : array();
        $registered = self::registered($compatibility, $settings);
        $modes = self::modes($setupRoot, $settings, $registered);
        $directory = self::stagedDirectory($setupRoot, $settings);
        $action = (string)setupScalar($post, 'server_mode_action');
        $id = strtolower(trim((string)setupScalar($post, 'profile_id')));
        $revision = (string)setupScalar($post, 'revision');
        if ($id !== '' && !preg_match('/\A[a-z][a-z0-9-]{0,47}\z/D', $id)) throw new InvalidArgumentException('Profile ID must start with a letter and use up to 48 lowercase letters, numbers or hyphens.');
        $fetcher = $modes->metadataFetcher(self::connectionProvider($connections, $directory));
        if ($action === 'detect') {
            $base = trim((string)setupScalar($post, 'profile_base'));
            if ($base !== '' && !isset($registered[$base])) throw new InvalidArgumentException('Choose an available base adapter.');
            if ($id !== '' && isset($modes->profiles()[$id])) throw new InvalidArgumentException('This profile ID already exists. Choose a new ID for the detected draft.');
            $name = trim((string)setupScalar($post, 'profile_name'));
            $result = $modes->detectDraft($fetcher, $base, $revision);
            $result['candidate_id'] = $id;
            $result['candidate_name'] = $name;
            $wizard['server_mode_detection'] = $result;
            $wizard['server_mode_notice'] = 'Detection finished. Review the detected mapping, correct it if needed and save it as an inactive draft.';
            return $wizard;
        }
        if ($action === 'save') {
            $name = trim((string)setupScalar($post, 'profile_name'));
            $base = trim((string)setupScalar($post, 'profile_base'));
            $notes = trim((string)setupScalar($post, 'profile_notes'));
            $mappings = $_POST['mappings'] ?? array();
            if (!is_array($mappings)) throw new InvalidArgumentException('Submit a valid table and column mapping.');
            $modes->saveDraft($id, $name, $base, $notes, $mappings, $revision);
            unset($wizard['server_mode_detection']);
            $wizard['settings'] = self::stagedSettings($setupRoot, $settings);
            $wizard['patch'] = self::stagedPatch($wizard, $wizard['settings']);
            $wizard['server_mode_profile'] = $id;
            $wizard['server_mode_notice'] = 'Draft saved. Check the database before activating it. The active mapping has not changed.';
            return $wizard;
        }
        if ($action === 'check') {
            $wizard['server_mode_check'] = $modes->check($id, $fetcher);
            $wizard['server_mode_profile'] = $id;
            $wizard['server_mode_notice'] = 'Database check finished. Review the result before activating.';
            return $wizard;
        }
        if ($action === 'activate') {
            if (setupScalar($post, 'server_mode_confirm') !== '1') throw new RuntimeException('Confirm that this profile and its game services have been reviewed before activating it.');
            $modes->activate($id, $revision, $fetcher);
            $wizard['settings'] = self::stagedSettings($setupRoot, $settings);
            $wizard['patch'] = self::stagedPatch($wizard, $wizard['settings']);
            $wizard['server_mode_profile'] = $id;
            $wizard['server_mode_notice'] = 'Server Mode activated after a fresh database check. The website, API and payment callbacks use this mapping from the next request.';
            return $wizard;
        }
        if ($action === 'select_registered') {
            $modes->selectRegistered($id, $revision);
            $wizard['settings'] = self::stagedSettings($setupRoot, $settings);
            $wizard['patch'] = self::stagedPatch($wizard, $wizard['settings']);
            $wizard['server_mode_profile'] = $id;
            $wizard['server_mode_notice'] = 'Deployed adapter selected. Its mapping applies from the next request.';
            return $wizard;
        }
        throw new InvalidArgumentException('Choose a valid Server Mode action.');
    }

    /**
     * The staged server mode work, as a configuration patch.
     *
     * Only the server mode keys travel: the connection patch of the wizard
     * keeps its own place.
     *
     * @param array<string,mixed> $wizard
     * @param array<string,mixed> $staged
     * @return array<string,mixed>
     */
    private static function stagedPatch(array $wizard, array $staged): array
    {
        $patch = is_array($wizard['patch'] ?? null) ? $wizard['patch'] : array();
        $patch['server_files'] = (string)($staged['server_files'] ?? '');
        $patch['server_modes'] = is_array($staged['server_modes'] ?? null) ? $staged['server_modes'] : array();
        return $patch;
    }

    /**
     * The step's workspace.
     *
     * @param array<string,mixed> $wizard
     * @param array<string,mixed> $compatibility The deployed adapter registry.
     * @param array<string,mixed> $settings
     */
    public static function render(array $wizard, array $compatibility, array $settings, string $setupRoot): void
    {
        $registered = self::registered($compatibility, $settings);
        $modes = self::modes($setupRoot, $settings, $registered);
        $active = $modes->active();
        $revision = $modes->revision();
        $profiles = $modes->profiles();
        $bases = self::bases($registered);
        $detection = is_array($wizard['server_mode_detection'] ?? null) ? $wizard['server_mode_detection'] : null;
        $candidate = (string)($detection['candidate_id'] ?? '');
        $selected = (string)($wizard['server_mode_profile'] ?? ($_POST['profile_id'] ?? $active));
        if ($selected === '' || !isset($profiles[$selected])) $selected = $active;
        $profile = $selected !== '' && isset($profiles[$selected]) ? $profiles[$selected] : array();
        $draft = isset($profiles[$selected]) ? $modes->draft($selected) : array('name'=>'', 'base'=>'', 'notes'=>'', 'mappings'=>array());
        $editable = !empty($profile['editable']);

        if (!empty($wizard['server_mode_notice'])) echo '<div class="notice">'.setupEscape((string)$wizard['server_mode_notice']).'</div>';
        $check = is_array($wizard['server_mode_check'] ?? null) ? $wizard['server_mode_check'] : null;
        if ($check !== null) {
            echo '<div class="notice '.(!empty($check['ok']) ? 'success' : 'error').'">Database check: '.setupEscape(!empty($check['ok']) ? 'the mapping matches the database.' : 'the mapping does not match the database. Review the fields below.').'</div>';
            foreach ((array)($check['groups'] ?? array()) as $group) {
                echo '<details><summary>'.setupEscape((string)($group['label'] ?? $group['table'] ?? 'Group')).'</summary><pre>'.setupEscape((string)json_encode($group, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)).'</pre></details>';
            }
        }

        echo '<h2>Deployed adapters</h2><p class="muted">The active adapter defines the tables and columns the website reads and writes. A detected draft stays inactive until it is checked and activated.</p><ul class="setup-list">';
        foreach ($profiles as $id => $item) {
            echo '<li><code>'.setupEscape((string)$id).'</code> — '.setupEscape((string)($item['name'] ?? $id)).($id === $active ? ' <strong>(active)</strong>' : '').'</li>';
        }
        echo '</ul>';

        if ($detection) self::renderDetection($detection, $bases);

        echo '<h2>Detect a mapping</h2><p class="muted">Detection reads schema metadata from the connections you confirmed. It writes no website table and no configuration.</p>';
        setupForm('server_mode');
        echo '<input type="hidden" name="revision" value="'.setupEscape($revision).'">';
        setupInput('Profile ID','profile_id',$candidate,'text','Lowercase letters, numbers and hyphens.');
        setupInput('Profile name','profile_name',(string)($detection['candidate_name'] ?? ($draft['name'] ?? '')));
        $baseOptions = array('' => 'Detect without a base adapter');
        foreach ($bases as $id => $name) $baseOptions[$id] = $name;
        setupSelect('Base adapter','profile_base',$baseOptions,(string)($detection['base'] ?? ''));
        echo '<button name="server_mode_action" value="detect">Detect mapping</button></form>';

        if ($candidate !== '') {
            self::renderEditor('Detected draft '.$candidate, $candidate, (string)($detection['candidate_name'] ?? ''), (string)($detection['base'] ?? ''), 'Created from database metadata. Review the mappings and the adapter behavior before activation.', self::fields(array(), $detection), $revision, true);
        } elseif ($selected !== '' && $editable) {
            self::renderEditor((string)($profile['name'] ?? $selected), $selected, (string)($draft['name'] ?? ''), (string)($draft['base'] ?? ''), (string)($draft['notes'] ?? ''), self::fields($modes->catalog($selected)), $revision, false);
        } elseif ($selected !== '' && $profile) {
            echo '<h2>'.setupEscape((string)($profile['name'] ?? $selected)).'</h2><p class="muted">This trusted deployed adapter uses its own mapping and validation procedure. Add a mapping catalog to enable the editor.</p>';
            setupForm('server_mode');
            echo '<input type="hidden" name="revision" value="'.setupEscape($revision).'">';
            echo '<input type="hidden" name="profile_id" value="'.setupEscape($selected).'">';
            echo '<button name="server_mode_action" value="select_registered">Use deployed adapter</button></form>';
        }

        if ($selected !== '' && $editable) {
            echo '<h2>Activate</h2><p class="muted">Activation checks the mapping against the database first. The activated mapping is the compatibility authority for the website, the API and the payment callbacks.</p>';
            setupForm('server_mode');
            echo '<input type="hidden" name="revision" value="'.setupEscape($revision).'">';
            echo '<input type="hidden" name="profile_id" value="'.setupEscape($selected).'">';
            setupCheck('I reviewed this profile and its game services before activating it.', 'server_mode_confirm');
            echo '<button name="server_mode_action" value="activate">Activate this mapping</button></form>';
        }
        echo '<h2>Continue</h2><p class="muted">The staged mapping is saved with the rest of the configuration in the final review.</p>';
        setupForm('server_mode_continue');
        echo '<button>Continue to website currencies</button></form>';
    }

    /**
     * The detected draft, as a review.
     *
     * @param array<string,mixed> $detection
     * @param array<string,string> $bases
     */
    private static function renderDetection(array $detection, array $bases): void
    {
        $base = (string)($detection['base'] ?? '');
        $complete = !empty($detection['complete']);
        echo '<h2>Detected draft</h2><p>Base adapter: <strong>'.setupEscape($base !== '' ? ($bases[$base] ?? $base) : 'not identified').'</strong>. '.($complete ? 'Every required mapping was detected.' : 'Some mappings need review. Missing, ambiguous or incompatible entries keep the base mapping.').'</p>';
        if (!empty($detection['warnings'])) {
            echo '<ul class="muted">';
            foreach ((array)$detection['warnings'] as $warning) echo '<li>'.setupEscape((string)$warning).'</li>';
            echo '</ul>';
        }
        echo '<table><caption>Detected tables and columns</caption><thead><tr><th scope="col">Field</th><th scope="col">Detected value</th><th scope="col">Status</th></tr></thead><tbody>';
        foreach (self::fields(array(), $detection) as $field) {
            echo '<tr><th scope="row">'.setupEscape($field['label']).' <code>'.setupEscape($field['key']).'</code></th><td>'.setupEscape($field['value']).'</td><td>'.setupEscape(self::statusLabel($field['status'])).'</td></tr>';
        }
        echo '</tbody></table>';
    }

    /**
     * The mapping editor of one profile.
     *
     * @param array<int,array{key:string,label:string,default:string,value:string,status:string}> $fields
     */
    private static function renderEditor(string $title, string $id, string $name, string $base, string $notes, array $fields, string $revision, bool $detected): void
    {
        echo '<h2>'.setupEscape($title).'</h2>';
        echo '<p class="muted">Correct a table or column when the deployment names it differently. Saving keeps the draft inactive until it is checked and activated.</p>';
        setupForm('server_mode');
        echo '<input type="hidden" name="revision" value="'.setupEscape($revision).'">';
        echo '<input type="hidden" name="profile_id" value="'.setupEscape($id).'">';
        echo '<input type="hidden" name="profile_base" value="'.setupEscape($base).'">';
        setupInput('Profile name','profile_name',$name);
        setupInput('Profile notes','profile_notes',$notes);
        echo '<div class="grid">';
        foreach ($fields as $field) {
            echo '<label>'.setupEscape($field['label']).' <code>'.setupEscape($field['key']).'</code><input type="text" name="mappings['.setupEscape($field['key']).']" value="'.setupEscape($field['value']).'" maxlength="128"></label>';
        }
        echo '</div>';
        echo '<button name="server_mode_action" value="save">Save draft</button>';
        if (!$detected) echo ' <button name="server_mode_action" value="check">Check database</button>';
        echo '</form>';
    }

    /**
     * The editable mapping fields of a profile or of a detected draft.
     *
     * @param array<string,mixed> $catalog
     * @param array<string,mixed> $detection
     * @return array<int,array{key:string,label:string,default:string,value:string,status:string}>
     */
    private static function fields(array $catalog, array $detection = array()): array
    {
        $fields = array();
        if ($detection) {
            foreach ((array)($detection['groups'] ?? array()) as $group) {
                $fields[] = array('key'=>(string)($group['key'] ?? ''), 'label'=>'Table name', 'default'=>'', 'value'=>(string)($group['table'] ?? ''), 'status'=>(string)($group['status'] ?? ''));
                foreach ((array)($group['columns'] ?? array()) as $column) {
                    $fields[] = array('key'=>(string)($column['key'] ?? ''), 'label'=>(string)($column['label'] ?? ''), 'default'=>'', 'value'=>(string)($column['value'] ?? ''), 'status'=>(string)($column['status'] ?? ''));
                }
            }
            return $fields;
        }
        foreach ($catalog as $group) {
            $table = (array)($group['table'] ?? array());
            $fields[] = array('key'=>(string)($table['key'] ?? ''), 'label'=>'Table name', 'default'=>(string)($table['default'] ?? ''), 'value'=>(string)($table['value'] ?? ''), 'status'=>'');
            foreach ((array)($group['columns'] ?? array()) as $columnKey => $column) {
                $fields[] = array('key'=>(string)$columnKey, 'label'=>(string)($column['label'] ?? $columnKey), 'default'=>(string)($column['default'] ?? ''), 'value'=>(string)($column['value'] ?? ''), 'status'=>'');
            }
        }
        return $fields;
    }

    /** The review label of a detected field. */
    private static function statusLabel(string $status): string
    {
        $labels = array('matched'=>'Detected', 'missing'=>'Missing', 'ambiguous'=>'Ambiguous', 'incompatible'=>'Incompatible');
        return $labels[$status] ?? ($status !== '' ? $status : 'Reviewed');
    }

    /**
     * The connection provider the service reads the schema metadata with.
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
