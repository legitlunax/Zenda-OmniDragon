<?php
/** Setup uses supplied configuration and connections; it never boots website tasks. */
final class SetupRuntime
{
    const ENV_KEYS = array('SQL_DB_HOST','SQL_DB_PORT','SQL_DB_NAME','SQL_DB_2_NAME','SQL_DB_3_NAME','SQL_DB_WEB_NAME','SQL_DB_USER','SQL_DB_PASS','SQL_PDO_DRIVER','SQL_SHA256_SALT','SQL_USE_2_DB','SQL_USE_3_DB','SQL_USE_WEB_DB');
    public static function effective(array $settings)
    {
        // Deployment secrets live apart from the shared configuration file.
        if (class_exists('\\WebEngine\\Backend\\Config\\Repository')) {
            $stored = \WebEngine\Backend\Config\Repository::mergeSecrets(array(), dirname(__DIR__, 2).'/includes/config');
            foreach ($stored as $key=>$value) if (!isset($settings[$key]) || $settings[$key] === '') $settings[$key] = $value;
        }
        // Explicit staged values override saved secrets; deployment environment wins last.
        foreach (self::ENV_KEYS as $key) { $value = getenv('WEBENGINE_'.$key); if ($value !== false) $settings[$key] = $value; }
        return $settings;
    }
    public static function connections(array $settings)
    {
        $settings = self::effective($settings);
        $game = new dB($settings['SQL_DB_HOST'], $settings['SQL_DB_PORT'], $settings['SQL_DB_NAME'], $settings['SQL_DB_USER'], $settings['SQL_DB_PASS'], $settings['SQL_PDO_DRIVER']);
        if ($game->dead) throw new RuntimeException('Cannot connect to the game database. Check the server, driver and credentials.');
        $account = !empty($settings['SQL_USE_2_DB']) && $settings['SQL_DB_2_NAME'] !== $settings['SQL_DB_NAME']
            ? new dB($settings['SQL_DB_HOST'], $settings['SQL_DB_PORT'], $settings['SQL_DB_2_NAME'], $settings['SQL_DB_USER'], $settings['SQL_DB_PASS'], $settings['SQL_PDO_DRIVER']) : $game;
        if ($account->dead) throw new RuntimeException('Cannot connect to the account database. Check its name and credentials.');
        $use3 = (!empty($settings['SQL_USE_3_DB']) || !empty($settings['SQL_USE_WEB_DB'])) && !empty($settings['SQL_DB_3_NAME'] ?? $settings['SQL_DB_WEB_NAME']);
        $zendaName = (string)($settings['SQL_DB_3_NAME'] ?? $settings['SQL_DB_WEB_NAME'] ?? '');
        $zendaweb = $use3 && $zendaName === $settings['SQL_DB_NAME'] ? $game : $account;
        if ($use3 && $zendaName !== '' && $zendaName !== $settings['SQL_DB_NAME'] && (empty($settings['SQL_USE_2_DB']) || $zendaName !== $settings['SQL_DB_2_NAME'])) {
            $zendaweb = new dB($settings['SQL_DB_HOST'], $settings['SQL_DB_PORT'], $zendaName, $settings['SQL_DB_USER'], $settings['SQL_DB_PASS'], $settings['SQL_PDO_DRIVER']);
            if ($zendaweb->dead) throw new RuntimeException('Cannot connect to the ZendaWeb database. Check its name and credentials.');
        }
        return array('MuOnline'=>$game, 'Me_MuOnline'=>$account, 'ZendaWeb'=>$zendaweb);
    }
    public static function connectionPatch(array $post, array $existing, array $profiles, bool $autoDetect = false)
    {
        // The stored configuration no longer carries the secrets, so the
        // effective values are the ones a blank field must retain.
        $existing = self::effective($existing);
        $patch = array();
        foreach (array('SQL_DB_HOST','SQL_DB_PORT','SQL_DB_NAME','SQL_DB_2_NAME','SQL_DB_3_NAME','SQL_DB_WEB_NAME','SQL_DB_USER','SQL_PDO_DRIVER','SQL_PASSWORD_ENCRYPTION') as $key) $patch[$key] = trim(setupScalar($post, $key, $existing[$key] ?? ''));
        if ($patch['SQL_DB_3_NAME'] !== '' && empty($patch['SQL_DB_WEB_NAME'])) $patch['SQL_DB_WEB_NAME'] = $patch['SQL_DB_3_NAME'];
        if ($patch['SQL_DB_WEB_NAME'] !== '' && empty($patch['SQL_DB_3_NAME'])) $patch['SQL_DB_3_NAME'] = $patch['SQL_DB_WEB_NAME'];
        $patch['SQL_DB_PASS'] = setupScalar($post, 'SQL_DB_PASS');
        if ($patch['SQL_DB_PASS'] === '') $patch['SQL_DB_PASS'] = (string)($existing['SQL_DB_PASS'] ?? '');
        $patch['SQL_SHA256_SALT'] = setupScalar($post, 'SQL_SHA256_SALT');
        if ($patch['SQL_SHA256_SALT'] === '') $patch['SQL_SHA256_SALT'] = (string)($existing['SQL_SHA256_SALT'] ?? '');
        $patch['SQL_USE_2_DB'] = isset($post['SQL_USE_2_DB']);
        $patch['SQL_USE_3_DB'] = isset($post['SQL_USE_3_DB']) || isset($post['SQL_USE_WEB_DB']);
        $patch['SQL_USE_WEB_DB'] = $patch['SQL_USE_3_DB'];
        foreach (self::ENV_KEYS as $key) if (getenv('WEBENGINE_'.$key) !== false) unset($patch[$key]);
        $effective = self::effective(array_replace($existing, $patch));
        foreach (array('SQL_DB_HOST','SQL_DB_NAME','SQL_DB_USER') as $key) if (!is_string($effective[$key] ?? null) || $effective[$key] === '' || strlen($effective[$key]) > 128 || preg_match('/[;{}\x00-\x1f\x7f]/', $effective[$key])) throw new InvalidArgumentException('Enter a valid database host, name and username without DSN separators.');
        if (!ctype_digit((string)($effective['SQL_DB_PORT'] ?? '')) || (int)$effective['SQL_DB_PORT'] < 1 || (int)$effective['SQL_DB_PORT'] > 65535) throw new InvalidArgumentException('SQL port must be 1 to 65535.');
        if (!in_array((string)($effective['SQL_PDO_DRIVER'] ?? ''), array('1','2','3'), true)) throw new InvalidArgumentException('Choose a supported SQL PDO driver.');
        if (!empty($effective['SQL_USE_2_DB']) && (empty($effective['SQL_DB_2_NAME']) || strlen($effective['SQL_DB_2_NAME']) > 128 || preg_match('/[;{}\x00-\x1f\x7f]/', $effective['SQL_DB_2_NAME']))) throw new InvalidArgumentException('Enter a valid separate account database name.');
        if (!empty($effective['SQL_USE_3_DB']) && (empty($effective['SQL_DB_3_NAME']) || strlen($effective['SQL_DB_3_NAME']) > 128 || preg_match('/[;{}\x00-\x1f\x7f]/', $effective['SQL_DB_3_NAME']))) throw new InvalidArgumentException('Enter a valid separate ZendaWeb database name.');
        \WebEngine\Backend\Game\PasswordCodec::fromConfig($effective);
        $patch['SQL_ENABLE_MD5'] = ($effective['SQL_PASSWORD_ENCRYPTION'] ?? (!empty($effective['SQL_ENABLE_MD5']) ? 'wzmd5' : 'none')) === 'wzmd5';
        foreach (array('username','password') as $kind) {
            foreach (array('min','max') as $bound) {
                $key = $kind.'_'.$bound.'_len';
                $fallback = $bound === 'min' ? 4 : 10;
                $saved = $existing[$key] ?? '';
                $saved = is_scalar($saved) ? trim((string)$saved) : '';
                $default = ctype_digit($saved) && (int)$saved >= 1 && (int)$saved <= 128 ? $saved : (string)$fallback;
                $value = trim(setupScalar($post, $key, $default));
                if ($value === '') $value = $default;
                if (!ctype_digit($value) || (int)$value < 1 || (int)$value > 128) throw new InvalidArgumentException(ucfirst($kind).' '.$bound.'imum length must be between 1 and 128. Open Advanced compatibility & account options to correct it.');
                $patch[$key] = (int)$value;
            }
            if ($patch[$kind.'_min_len'] > $patch[$kind.'_max_len']) throw new InvalidArgumentException('Minimum account length must not exceed its maximum.');
        }
        if (!$autoDetect) {
            $profile = setupScalar($post, 'server_files');
            if (!isset($profiles[$profile])) throw new InvalidArgumentException('Choose a deployed server profile.');
            $patch['server_files'] = $profile;
        }
        return $patch;
    }
    public static function profiles(array $registered, array $settings)
    {
        $result = array(); foreach ($registered as $id=>$info) $result[$id] = $info['name'];
        foreach (($settings['server_modes']['profiles'] ?? array()) as $id=>$info) if (is_array($info) && !empty($info['activated']) && isset($registered[$info['base'] ?? ''])) $result[$id] = $info['name'].' (saved custom profile)';
        return $result;
    }
    public static function tableMappings()
    {
        $result = array(); foreach (get_defined_constants() as $key=>$value) if (strpos($key, 'WEBENGINE_') === 0 && is_string($value) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $value)) $result[$key] = $value;
        return $result;
    }
    public static function validateStandalone(array $connections, array $settings): void
    {
        if (!isset($settings['game_autodraft']['active'])) return;
        $report = \WebEngine\Backend\Game\AutoDraftRuntime::inspect($settings['game_autodraft']['active'], self::effective($settings),
            static function(string $logical) use ($connections): array { return \WebEngine\Backend\Game\ServerModes::readMetadata($connections[$logical]); });
        if (!$report['ok']) throw new DomainException('Standalone configuration validation failed: '.implode(' ', $report['errors']));
    }
}
