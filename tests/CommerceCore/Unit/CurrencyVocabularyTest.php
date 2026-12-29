<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Adapters\MappingValidator;
use ZendaMod\CommerceCore\Adapters\Presets;
use ZendaMod\CommerceCore\Config\Settings;

/**
 * What a currency's database and owner mean.
 *
 * The owner decides which row a balance belongs to, and the database decides
 * which database it lives in. A value that is quietly turned into a default
 * therefore moves money: an unknown database used to become the game
 * database, and an unknown owner used to become the account owner. These
 * checks pin the vocabulary, the compatibility aliases, the refusal, and
 * the one place where the settings file and the adapter are allowed to
 * differ.
 *
 * Nothing here opens a database.
 */
return static function (callable $check, callable $throws): void {
    $root = dirname(__DIR__, 3);

    /** A deployment with one currency, described by the given fields. */
    $deployment = static function (array $fields, array $overrides = []): array {
        $entry = array_replace([
            'database' => 'game', 'schema' => 'dbo', 'table' => 'CashShopData',
            'key' => 'AccountID', 'column' => 'Balance', 'owner' => 'account',
            'maximum' => 2000000000, 'active' => true,
        ], $fields);
        foreach (array_keys($fields) as $field) {
            if ($fields[$field] === null) unset($entry[$field]);
        }
        return array_replace(Presets::defaults('kayito97k'), $overrides, ['currencies' => ['TEST' => $entry]]);
    };
    /** The same deployment, as the settings file describes it. */
    $settingsPayload = static function (array $fields, array $overrides = []) use ($deployment): array {
        return array_intersect_key($deployment($fields, $overrides), Settings::defaults());
    };

    // --------------------------------------------------------------
    // The canonical words are the vocabulary.
    // --------------------------------------------------------------

    $mapped = MappingValidator::validate($deployment([]));
    $check($mapped['currencies']['TEST']['database'] === 'game',
        'A currency in the game database stays in the game database.');
    $check($mapped['currencies']['TEST']['owner'] === 'account',
        'An account-owned currency stays account-owned.');

    $character = MappingValidator::validate($deployment(['database' => 'account', 'owner' => 'character']));
    $check($character['currencies']['TEST']['database'] === 'account',
        'A currency in the account database stays in the account database.');
    $check($character['currencies']['TEST']['owner'] === 'character',
        'A character-owned currency stays character-owned.');

    // --------------------------------------------------------------
    // The words are matched without regard to case.
    // --------------------------------------------------------------

    $cased = MappingValidator::validate($deployment(['database' => 'GAME', 'owner' => 'Character']));
    $check($cased['currencies']['TEST']['database'] === 'game',
        'The game database word is matched without regard to case.');
    $check($cased['currencies']['TEST']['owner'] === 'character',
        'The character owner word is matched without regard to case.');

    // --------------------------------------------------------------
    // A deployment may name the physical database instead.
    // --------------------------------------------------------------

    $named = MappingValidator::validate($deployment(['database' => 'Accounts'], ['account_database' => 'Accounts']));
    $check($named['currencies']['TEST']['database'] === 'account',
        'The configured account database name resolves to the account database.');

    $namedGame = MappingValidator::validate($deployment(['database' => 'GameDb'], ['game_database' => 'GameDb']));
    $check($namedGame['currencies']['TEST']['database'] === 'game',
        'The configured game database name resolves to the game database.');

    // A deployment that uses one database for both answers to both names.
    // The account side wins, because it is the narrower of the two.
    $shared = MappingValidator::validate($deployment(['database' => 'OneDatabase'], [
        'game_database' => 'OneDatabase', 'account_database' => 'OneDatabase',
    ]));
    $check($shared['currencies']['TEST']['database'] === 'account',
        'A deployment that uses one database for both resolves the name to the account side.');

    // --------------------------------------------------------------
    // An unknown value is refused, not turned into a default.
    // --------------------------------------------------------------

    $throws(static function () use ($deployment): void {
        MappingValidator::validate($deployment(['database' => 'NoSuchDatabase']));
    }, 'A currency in an unknown database is refused', \DomainException::class);

    $throws(static function () use ($deployment): void {
        MappingValidator::validate($deployment(['owner' => 'char']));
    }, 'A currency with an unknown owner is refused', \DomainException::class);

    $throws(static function () use ($deployment): void {
        MappingValidator::validate($deployment(['database' => '']));
    }, 'A currency without a database is refused', \DomainException::class);

    $throws(static function () use ($deployment): void {
        MappingValidator::validate($deployment(['owner' => '']));
    }, 'A currency without an owner is refused', \DomainException::class);

    // The refused values used to become the game database and the account
    // owner, which is the whole reason the refusal exists.
    $becameGame = false;
    $becameAccount = false;
    try {
        $refused = MappingValidator::validate($deployment(['database' => 'NoSuchDatabase']));
        $becameGame = $refused['currencies']['TEST']['database'] === 'game';
    } catch (\DomainException $error) {
        $becameGame = false;
    }
    try {
        $refused = MappingValidator::validate($deployment(['owner' => 'char']));
        $becameAccount = $refused['currencies']['TEST']['owner'] === 'account';
    } catch (\DomainException $error) {
        $becameAccount = false;
    }
    $check(!$becameGame, 'An unknown database never becomes the game database.');
    $check(!$becameAccount, 'An unknown owner never becomes the account owner.');

    // --------------------------------------------------------------
    // The compatibility alias keeps the meaning it always had.
    // --------------------------------------------------------------

    $legacy = null;
    try {
        $legacy = MappingValidator::validate($deployment(['database' => 'Me_MuOnline'], ['account_database' => 'Accounts']));
    } catch (\DomainException $error) {
        $legacy = null;
    }
    $check($legacy !== null && $legacy['currencies']['TEST']['database'] === 'account',
        'The legacy account database name still resolves to the account database.');
    $check(Settings::canonicalCurrencyDatabase('Me_MuOnline', 'GameDb', 'Accounts') === 'account',
        'The AdminCP and the adapter resolve the legacy name the same way.');

    // --------------------------------------------------------------
    // A currency that declares neither takes the documented default.
    // --------------------------------------------------------------

    $bare = MappingValidator::validate($deployment(['database' => null, 'owner' => null]));
    $check($bare['currencies']['TEST']['database'] === 'game',
        'A currency that declares no database takes the game database.');
    $check($bare['currencies']['TEST']['owner'] === 'account',
        'A currency that declares no owner takes the account owner.');

    // --------------------------------------------------------------
    // The settings file is checked too, and it is checked differently.
    // --------------------------------------------------------------

    $settings = Settings::validate($settingsPayload(['owner' => 'CHARACTER', 'database' => 'Accounts'], ['account_database' => 'Accounts']));
    $check($settings['currencies']['TEST']['owner'] === 'character',
        'The settings file canonicalises the owner, so the saved configuration is explicit.');
    $check($settings['currencies']['TEST']['database'] === 'account',
        'The settings file canonicalises a database name it can prove.');

    $throws(static function () use ($settingsPayload): void {
        Settings::validate($settingsPayload(['owner' => 'char']));
    }, 'The settings file refuses an unknown owner', \DomainException::class);

    // The settings file does not know which physical database name the CMS
    // configuration will put in force, so it keeps a name it cannot prove
    // instead of refusing it or guessing one. The adapter is the authority.
    $unproven = Settings::validate($settingsPayload(['database' => 'CmsOwnedDatabase'], ['game_database' => 'GameDb', 'account_database' => 'Accounts']));
    $check($unproven['currencies']['TEST']['database'] === 'CmsOwnedDatabase',
        'The settings file keeps a database name it cannot resolve, and does not guess one.');
    $check(Settings::canonicalCurrencyDatabase('CmsOwnedDatabase', 'GameDb', 'Accounts') === 'CmsOwnedDatabase',
        'The shared resolver keeps a name it cannot prove in the same way.');

    // --------------------------------------------------------------
    // The deployment's own configuration still validates.
    // --------------------------------------------------------------

    $installed = $root . '/includes/config/commerce-core.json';
    if (is_file($installed)) {
        $raw = json_decode((string)file_get_contents($installed), true);
        if (is_array($raw) && !empty($raw['currencies'])) {
            $deployed = Settings::validate(array_replace(Settings::defaults(), $raw));
            $check(count($deployed['currencies']) > 0,
                'The deployed configuration still declares its currencies.');
            $canonical = true;
            foreach ($deployed['currencies'] as $code => $entry) {
                if (!in_array((string)($entry['owner'] ?? ''), Settings::CURRENCY_OWNERS, true)) $canonical = false;
                if (!in_array((string)($entry['database'] ?? ''), Settings::CURRENCY_DATABASES, true)) $canonical = false;
            }
            $check($canonical,
                'Every deployed currency already uses the canonical database and owner vocabulary.');
            $adapted = MappingValidator::validate($deployed);
            $unchanged = true;
            foreach ($deployed['currencies'] as $code => $entry) {
                $other = $adapted['currencies'][$code] ?? [];
                foreach (['database', 'owner', 'schema', 'table', 'key', 'column', 'maximum', 'active'] as $field) {
                    if (($entry[$field] ?? null) !== ($other[$field] ?? null)) $unchanged = false;
                }
            }
            $check($unchanged,
                'Every deployed currency keeps its meaning through the adapter validation.');
        }
    }
};
