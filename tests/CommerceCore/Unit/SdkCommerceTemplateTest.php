<?php
declare(strict_types=1);
/**
 * The reviewed commerce contract box starts from a template.
 *
 * A draft that carries no commerce contract used to leave the operator with an
 * empty box and nothing to go on. The template gives them the identifiers the
 * discovery found, and it is deliberately incomplete: it names no item serial
 * allocator, so the existing validator refuses it by name until they supply
 * the reviewed serial evidence. It is a starting point, never a contract the
 * runtime could accept.
 */
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\Universal\Commerce\CommerceCandidate;
use WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory;

require_once dirname(__DIR__) . '/Support/DraftAuthority.php';

return static function (callable $check, callable $throws): void {
    $site = ['SQL_DB_NAME' => 'SyntheticGame', 'SQL_USE_2_DB' => false];
    $draft = CommerceCoreDraftAuthority::contract($site);
    unset($draft['commerce']);

    // 1. The template carries the draft's own identifiers.
    $template = CommerceCandidate::template($draft);
    $check(($template['mappings']['character']['table'] ?? '') === 'Heroes',
        'The template takes the character table from the draft');
    $check(($template['mappings']['character']['owner'] ?? '') === 'OwnerLogin',
        'The template takes the character owner column from the draft');
    $check(($template['mappings']['account']['table'] ?? '') === 'SiteAccounts',
        'The template takes the account table from the draft');
    $check(($template['mappings']['character']['database'] ?? '') === 'game',
        'The template takes the logical connection from the draft');
    $check(($template['mappings']['character']['schema'] ?? '') === 'dbo',
        'The template names the explicit schema');
    $check(isset($template['mappings']['warehouse']['table'], $template['mappings']['ext_warehouse']['table']),
        'The template carries the vault mappings the runtime expects');

    // 2. Every approval stays off.
    $check(($template['enabled'] ?? true) === false, 'The template never enables commerce');
    $check(($template['format_verified'] ?? true) === false, 'The template is not a format approval');
    $check(($template['format_evidence'] ?? 'x') === '', 'The template carries no format evidence');
    $check(($template['allow_unreviewed_serial_allocator'] ?? true) === false,
        'The template never allows an unreviewed serial allocator');
    $check(($template['subsystems'] ?? null) === ['storage' => false, 'economy' => false, 'recipes' => false],
        'The template keeps every subsystem switched off');

    // 3. The serial evidence is the one thing the template never supplies.
    $check(!array_key_exists('serial', $template), 'The template names no item serial allocator');

    // 4. The existing validator refuses the template by name.
    $contract = $draft;
    $contract['commerce'] = $template;
    $message = '';
    try {
        CommerceGatewayFactory::fromContract($contract, $site);
    } catch (\DomainException $error) {
        $message = $error->getMessage();
    }
    $check($message !== '', 'The template cannot be staged as it stands');
    $check(strpos($message, 'Incomplete Universal SDK commerce contract: serial') !== false,
        'The refusal names the one thing the operator must supply: ' . $message);

    // 5. Supplying the reviewed serial evidence completes it.
    $completed = $template;
    $completed['serial'] = ['schema' => 'dbo', 'procedure' => 'WZ_GetItemSerial', 'column' => 'ItemSerial', 'argument' => null, 'bits' => 32];
    $contract['commerce'] = $completed;
    $accepted = null;
    try {
        $accepted = CommerceGatewayFactory::fromContract($contract, $site);
    } catch (\DomainException $error) {
        $accepted = null;
    }
    $check(is_array($accepted), 'Supplying the reviewed serial evidence completes the contract');
    $check(($accepted['mappings']['character']['table'] ?? '') === 'Heroes',
        'The completed contract still carries the draft identifiers');
    $check(($accepted['format_verified'] ?? true) === false,
        'The completed contract still needs the format approval');
    $check(($accepted['subsystems']['storage'] ?? true) === false,
        'The completed contract still keeps the subsystems switched off');

    // 6. A template for a draft that declares no storage still carries the
    //    vault mappings the validator requires.
    $withoutStorage = $draft;
    unset($withoutStorage['storage']);
    $plain = CommerceCandidate::template($withoutStorage);
    $check(isset($plain['mappings']['warehouse']['table'], $plain['mappings']['ext_warehouse']['table']),
        'A template without a storage declaration still carries the vault mappings');
};
