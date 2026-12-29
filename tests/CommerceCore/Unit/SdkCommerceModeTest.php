<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Database\Universal\Commerce\CommerceCandidate;
use WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory;
use WebEngine\Backend\Database\Universal\Commerce\Presets;
use WebEngine\Backend\Omniversal\Commerce\CommerceMode;

/**
 * The commerce mode: safe, or unsafe by the owner's choice.
 *
 * The platform refuses to infer two approvals - that an item format was
 * verified against a stored row, and that an item serial allocator was
 * reviewed for concurrency safety. Safe mode requires the evidence. Unsafe
 * mode is the owner stating that they accept the risk instead, and it changes
 * exactly those two approvals and nothing else.
 *
 * These checks prove that the mode is a policy of the draft, that it is never
 * inferred, that it never survives a reset of the approvals, and that the
 * runtime honours the mode the draft carries.
 */
return static function (callable $check, callable $throws): void {
    // ---------------------------------------------------------------------
    // The mode itself
    // ---------------------------------------------------------------------

    $check(CommerceMode::resolve([]) === CommerceMode::SAFE, 'a contract that declares no mode is in safe mode');
    $check(CommerceMode::resolve(['commerce_mode' => ['mode' => 'safe', 'evidence' => '']]) === CommerceMode::SAFE, 'a declared safe mode is safe');
    $check(CommerceMode::resolve(['commerce_mode' => ['mode' => 'unsafe', 'evidence' => 'owner accepts']]) === CommerceMode::UNSAFE, 'a declared unsafe mode is unsafe');
    $check(!CommerceMode::isUnsafe([]), 'a contract without a mode is never unsafe');
    $check(CommerceMode::normalize('SAFE') === CommerceMode::SAFE && CommerceMode::normalize(' unsafe ') === CommerceMode::UNSAFE, 'the mode is normalized before it is read');
    $throws(static function (): void { CommerceMode::normalize('loose'); },
        'an unknown mode is refused instead of being guessed',
        DomainException::class);

    $strict = ['enabled' => true, 'format_verified' => false, 'format_evidence' => '', 'allow_unreviewed_serial_allocator' => false];
    $applied = CommerceMode::apply($strict, []);
    $check($applied === $strict, 'safe mode changes nothing about the approvals');

    $unsafeContract = ['commerce_mode' => ['mode' => 'unsafe', 'evidence' => 'The owner accepts the unreviewed allocator for this deployment.']];
    $relaxed = CommerceMode::apply($strict, $unsafeContract);
    $check($relaxed['allow_unreviewed_serial_allocator'] === true, 'unsafe mode accepts the unreviewed serial allocator');
    $check($relaxed['format_verified'] === true, 'unsafe mode accepts the item format as verified');
    $check(strpos($relaxed['format_evidence'], 'without a verified binary round trip') !== false, 'the format evidence says the round trip was not verified');
    $check(strpos($relaxed['format_evidence'], 'The owner accepts the unreviewed allocator') !== false, 'the format evidence carries the owner statement');
    $check($relaxed['enabled'] === true, 'unsafe mode never enables commerce by itself');

    $described = CommerceMode::describe($unsafeContract);
    $check($described['mode'] === CommerceMode::UNSAFE && count($described['allows']) === 2 && count($described['refuses']) === 4,
        'the unsafe mode states what it allows and what it still refuses');
    $check(CommerceMode::describe([])['mode'] === CommerceMode::SAFE, 'the safe mode describes itself as safe');

    // ---------------------------------------------------------------------
    // The draft owns the mode and validates it
    // ---------------------------------------------------------------------

    $site = ['SQL_DB_NAME' => 'SyntheticGame', 'SQL_DB_2_NAME' => 'SyntheticAccounts', 'SQL_USE_2_DB' => true];
    $commerce = Presets::defaults('muemu');
    $bindings = [
        'account' => ['_TBL_MI_', 'Me_MuOnline', ['key' => '_CLMN_USERNM_', 'blocked' => '_CLMN_BLOCCODE_', 'personal_id' => '_CLMN_SNONUMBER_']],
        'status' => ['_TBL_MS_', 'Me_MuOnline', ['key' => '_CLMN_MS_MEMBID_', 'online' => '_CLMN_CONNSTAT_']],
        'character' => ['_TBL_CHR_', 'MuOnline', ['key' => '_CLMN_CHR_NAME_', 'owner' => '_CLMN_CHR_ACCID_', 'class' => '_CLMN_CHR_CLASS_', 'level' => '_CLMN_CHR_LVL_', 'binary' => '_CLMN_CHR_INV_', 'money' => '_CLMN_CHR_ZEN_']],
    ];
    $contract = ['version' => 1, 'target' => AutoDraftRuntime::target($site), 'mappings' => [], 'catalog' => [],
        'adapter' => ['name' => 'Synthetic universal', 'commerce_family' => 'unconfigured', 'capabilities' => []],
        'content' => [], 'capabilities' => [], 'limits' => ['character_slots' => 5], 'gens_rank_mode' => 'ordinal'];
    foreach ($bindings as $entity => [$table, $connection, $fields]) {
        $contract['mappings'][$table] = $commerce['mappings'][$entity]['table'];
        $columns = [];
        foreach ($fields as $field => $key) { $contract['mappings'][$key] = $commerce['mappings'][$entity][$field]; $columns[$key] = ['label' => $field]; }
        if ($entity === 'account') {
            foreach (['_CLMN_PASSWD_' => 'PasswordHash', '_CLMN_MEMBID_' => 'AccountNumber'] as $key => $column) {
                $contract['mappings'][$key] = $column; $columns[$key] = ['label' => $column];
            }
        }
        $contract['catalog'][$table] = ['label' => $entity, 'connection' => $connection, 'table' => ['key' => $table], 'columns' => $columns];
    }
    $contract['commerce'] = $commerce;

    $declared = $contract;
    $declared['commerce_mode'] = ['mode' => 'unsafe', 'evidence' => 'The owner accepts it.'];
    $check(AutoDraftRuntime::validate($declared)['commerce_mode']['mode'] === 'unsafe', 'the draft carries the declared mode');

    $unknown = $contract;
    $unknown['commerce_mode'] = ['mode' => 'loose', 'evidence' => ''];
    $throws(static function () use ($unknown): void { AutoDraftRuntime::validate($unknown); },
        'a draft with an unknown commerce mode is refused',
        DomainException::class);

    $malformed = $contract;
    $malformed['commerce_mode'] = 'unsafe';
    $throws(static function () use ($malformed): void { AutoDraftRuntime::validate($malformed); },
        'a malformed commerce mode section is refused',
        DomainException::class);

    // ---------------------------------------------------------------------
    // The candidate honours the mode
    // ---------------------------------------------------------------------

    $seed = $commerce;
    unset($seed['serial']);
    $throws(static function () use ($contract, $seed, $site): void {
        CommerceCandidate::fromDraft($contract, $seed, $site);
    }, 'safe mode refuses a candidate without the reviewed serial evidence', DomainException::class);

    $unsafeCandidate = CommerceCandidate::fromDraft($declared, $seed, $site);
    $check(is_array($unsafeCandidate['serial']), 'unsafe mode builds a candidate without the reviewed serial evidence');
    $check($unsafeCandidate['allow_unreviewed_serial_allocator'] === true, 'unsafe mode carries the unreviewed allocator acceptance');
    $check($unsafeCandidate['format_verified'] === true, 'unsafe mode carries the accepted item format');
    $check($unsafeCandidate['enabled'] === false, 'unsafe mode never enables commerce by itself');
    $check(!array_filter($unsafeCandidate['subsystems']), 'unsafe mode never enables a commerce subsystem by itself');

    // The reset of the approvals never takes the mode away.
    $reset = CommerceCandidate::fromDraft($declared, $seed, $site, true);
    $check($reset['allow_unreviewed_serial_allocator'] === true && $reset['format_verified'] === true,
        'a candidate that resets its approvals keeps the mode the owner chose');

    // ---------------------------------------------------------------------
    // The runtime honours the mode the draft carries
    // ---------------------------------------------------------------------

    $strictContract = $contract;
    $strictContract['commerce'] = $commerce;
    $strictSettings = CommerceGatewayFactory::fromContract($strictContract, $site);
    $check($strictSettings['allow_unreviewed_serial_allocator'] === false, 'safe mode keeps the unreviewed allocator refused');
    $check($strictSettings['format_verified'] === false, 'safe mode keeps the item format unverified');

    $relaxedSettings = CommerceGatewayFactory::fromContract($declared, $site);
    $check($relaxedSettings['allow_unreviewed_serial_allocator'] === true, 'the runtime honours the unsafe mode of the draft');
    $check($relaxedSettings['format_verified'] === true, 'the runtime honours the accepted item format of the draft');
    $check(strpos($relaxedSettings['format_evidence'], 'without a verified binary round trip') !== false,
        'the runtime evidence never claims a verified round trip in unsafe mode');

    // ---------------------------------------------------------------------
    // The mode is recorded in the draft and in the active contract
    // ---------------------------------------------------------------------

    $directory = sys_get_temp_dir() . '/sdk-commerce-mode-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    try {
        $repository = new Repository($directory);
        $stored = $site;
        $stored['game_autodraft']['draft'] = $contract;
        $stored['game_autodraft']['active'] = $contract;
        $repository->save('webengine', $stored);
        $runtime = new AutoDraftRuntime($repository);

        $check($runtime->commerceModes() === ['draft' => 'safe', 'active' => 'safe'], 'a draft without a mode reports safe mode');

        $runtime->setCommerceMode(CommerceMode::UNSAFE, 'The owner accepts the unreviewed allocator.', $runtime->revision());
        $modes = $runtime->commerceModes();
        $check($modes['draft'] === 'unsafe' && $modes['active'] === 'unsafe',
            'the mode is recorded in the staged draft and in the active contract');

        $written = $repository->json('webengine')['game_autodraft'];
        $check(CommerceMode::evidence($written['active']) === 'The owner accepts the unreviewed allocator.',
            'the owner statement is recorded with the mode');

        $throws(static function () use ($runtime): void { $runtime->setCommerceMode(CommerceMode::UNSAFE, '', 'stale-revision'); },
            'a stale revision cannot change the commerce mode',
            DomainException::class);
        $throws(static function () use ($runtime): void { $runtime->setCommerceMode('loose', '', $runtime->revision()); },
            'an unknown mode cannot be stored',
            DomainException::class);

        // The active contract now serves the unsafe mode.
        $resolved = CommerceGatewayFactory::settings($repository, ['enabled' => true]);
        $check($resolved['allow_unreviewed_serial_allocator'] === true,
            'the active contract serves the mode the owner applied');

        // Without a draft there is nothing to carry the mode.
        $empty = $repository->json('webengine');
        unset($empty['game_autodraft']);
        $repository->save('webengine', $empty);
        $throws(static function () use ($runtime): void { $runtime->setCommerceMode(CommerceMode::SAFE, '', $runtime->revision()); },
            'a deployment without a universal draft cannot carry a commerce mode',
            DomainException::class);
    } finally {
        foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
        @rmdir($directory);
    }
};
