<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\Universal\Commerce\CommerceCandidate;
use WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory;
use WebEngine\Backend\Game\AutoDraftRuntime;

/**
 * Stages commerce settings inside a universal draft and hands back what the runtime serves.
 *
 * Commerce never works by itself: the activated universal draft is the only
 * authority that configures commerce. A fixture that proves a commerce
 * behaviour therefore has to prove it against that authority, not against the
 * profile preset it was written from.
 *
 * This helper does what the operator's import does: it binds the reviewed
 * settings to the draft's own identifiers, activates the draft, and takes the
 * configuration back from the runtime. It also proves the other half of the
 * rule - without an activated draft the runtime refuses.
 */
final class DraftCommerce
{
    /**
     * Activates a draft that carries these commerce settings.
     *
     * @param array<string,mixed> $settings The reviewed commerce settings.
     * @param array<string,mixed> $site The deployment the draft targets.
     * @param string|null $directory An owned directory for the configuration. A temporary one is used when omitted.
     * @return array{settings:array<string,mixed>,refusal:string,repository:Repository}
     */
    public static function activate(array $settings, array $site = [], ?string $directory = null): array
    {
        $site = $site !== [] ? $site : ['SQL_DB_NAME' => 'MuOnline', 'SQL_USE_2_DB' => false];
        $owned = $directory === null;
        if ($owned) {
            $directory = sys_get_temp_dir() . '/draft-commerce-' . bin2hex(random_bytes(8));
            mkdir($directory, 0700);
            register_shutdown_function(static function () use ($directory): void {
                foreach (scandir($directory) ?: [] as $entry) {
                    if ($entry !== '.' && $entry !== '..') @unlink($directory . '/' . $entry);
                }
                @rmdir($directory);
            });
        }
        $repository = new Repository($directory);
        $contract = self::contract($settings, $site);
        $contract['commerce'] = CommerceCandidate::fromDraft($contract, $settings, $site, false);
        $repository->save('webengine', array_merge($site, ['game_autodraft' => ['draft' => $contract, 'active' => $contract]]));

        // Without an activated draft the runtime refuses, and the refusal
        // names the universal draft, because commerce never works by itself.
        $refusal = '';
        $emptyDirectory = $directory . '-empty';
        if ($owned) {
            mkdir($emptyDirectory, 0700);
            register_shutdown_function(static function () use ($emptyDirectory): void {
                foreach (scandir($emptyDirectory) ?: [] as $entry) {
                    if ($entry !== '.' && $entry !== '..') @unlink($emptyDirectory . '/' . $entry);
                }
                @rmdir($emptyDirectory);
            });
            $emptyRepository = new Repository($emptyDirectory);
            $emptyRepository->save('webengine', $site);
            try {
                CommerceGatewayFactory::settings($emptyRepository, ['enabled' => true]);
            } catch (\DomainException $error) {
                $refusal = $error->getMessage();
            }
        }

        return [
            'settings' => CommerceGatewayFactory::settings($repository, ['enabled' => true]),
            'refusal' => $refusal,
            'repository' => $repository,
        ];
    }

    /**
     * A universal draft whose catalog names the tables the settings name.
     *
     * The contract is bound to the draft the same way the operator's import
     * binds it: the draft owns the identifiers, the settings own the review.
     *
     * @param array<string,mixed> $settings
     * @param array<string,mixed> $site
     * @return array<string,mixed>
     */
    public static function contract(array $settings, array $site): array
    {
        $contract = [
            'version' => 1,
            'target' => AutoDraftRuntime::target($site),
            'mappings' => [],
            'catalog' => [],
            'adapter' => ['name' => 'Synthetic universal', 'commerce_family' => 'unconfigured', 'capabilities' => []],
            'content' => [],
            'capabilities' => [],
            'limits' => ['character_slots' => 5],
            'gens_rank_mode' => 'ordinal',
        ];
        $bindings = [
            'account' => ['_TBL_MI_', 'Me_MuOnline', ['key' => '_CLMN_USERNM_', 'blocked' => '_CLMN_BLOCCODE_', 'personal_id' => '_CLMN_SNONUMBER_']],
            'status' => ['_TBL_MS_', 'Me_MuOnline', ['key' => '_CLMN_MS_MEMBID_', 'online' => '_CLMN_CONNSTAT_']],
            'character' => ['_TBL_CHR_', 'MuOnline', ['key' => '_CLMN_CHR_NAME_', 'owner' => '_CLMN_CHR_ACCID_', 'class' => '_CLMN_CHR_CLASS_', 'level' => '_CLMN_CHR_LVL_', 'binary' => '_CLMN_CHR_INV_', 'money' => '_CLMN_CHR_ZEN_']],
        ];
        foreach ($bindings as $entity => [$table, $connection, $fields]) {
            $contract['mappings'][$table] = (string)($settings['mappings'][$entity]['table'] ?? '');
            $columns = [];
            foreach ($fields as $field => $constant) {
                $contract['mappings'][$constant] = (string)($settings['mappings'][$entity][$field] ?? '');
                $columns[$constant] = ['label' => $field];
            }
            if ($entity === 'account') {
                $contract['mappings']['_CLMN_PASSWD_'] = 'PasswordHash';
                $contract['mappings']['_CLMN_MEMBID_'] = 'AccountNumber';
                $columns['_CLMN_PASSWD_'] = ['label' => 'PasswordHash'];
                $columns['_CLMN_MEMBID_'] = ['label' => 'AccountNumber'];
            }
            $contract['catalog'][$table] = [
                'label' => $entity,
                'connection' => $connection,
                'table' => ['key' => $table],
                'columns' => $columns,
            ];
        }
        return $contract;
    }
}
