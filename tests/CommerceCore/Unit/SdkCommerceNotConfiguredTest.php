<?php
declare(strict_types=1);
/**
 * Commerce that the universal draft has not configured is a deployment state.
 *
 * The refusal belongs to the owner: it names the universal draft and the
 * steps to run. It must never reach a player, because a player can do
 * nothing about a missing contract. A refusal the service wrote for the
 * player still reaches the player.
 */
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Commerce\Api\CommerceCoreException;
use WebEngine\Backend\Commerce\Api\CommerceFailure;
use WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory;
use WebEngine\Backend\Database\Universal\Commerce\CommerceNotConfiguredException;

require_once dirname(__DIR__) . '/Support/DraftAuthority.php';

return static function (callable $check, callable $throws): void {
    $site = ['SQL_DB_NAME' => 'SyntheticGame', 'SQL_USE_2_DB' => false];
    $directory = sys_get_temp_dir() . '/sdk-commerce-not-configured-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    try {
        $repository = new Repository($directory);
        $repository->save('webengine', $site);

        // 1. With no draft at all, the refusal names the draft and its steps.
        $message = '';
        try {
            CommerceGatewayFactory::settings($repository, ['enabled' => true]);
        } catch (\DomainException $error) {
            $message = $error->getMessage();
        }
        $check($message !== '', 'Commerce refuses to work without a universal draft');
        $check(strpos($message, 'Server Modes, Universal website draft') !== false,
            'The refusal names where the owner goes: ' . $message);
        $check(strpos($message, 'AutoConfigure universal draft') !== false,
            'The refusal names the first step of the draft workflow');
        $check(strpos($message, 'import the commerce contract into the draft') !== false,
            'The refusal names the staging step of the draft workflow');
        $check(strpos($message, 'activate it explicitly') !== false,
            'The refusal names the activation step of the draft workflow');

        // 2. With an activated draft that carries no commerce contract, the
        //    refusal names the same workflow.
        $draft = CommerceCoreDraftAuthority::contract($site);
        unset($draft['commerce']);
        $stored = $repository->json('webengine');
        $stored['game_autodraft']['draft'] = $draft;
        $stored['game_autodraft']['active'] = $draft;
        $repository->save('webengine', $stored);
        $message = '';
        try {
            CommerceGatewayFactory::settings($repository, ['enabled' => true]);
        } catch (\DomainException $error) {
            $message = $error->getMessage();
        }
        $check($message !== '', 'An activated draft without a commerce contract fails closed');
        $check(strpos($message, 'Server Modes, Universal website draft') !== false,
            'The closed runtime names where the owner goes: ' . $message);
        $check(strpos($message, 'import the commerce contract into the draft') !== false,
            'The closed runtime names the staging step of the draft workflow');
        $check(strpos($message, 'Legacy Commerce Core mappings cannot override the activated draft') !== false,
            'The closed runtime says the legacy mappings cannot override the draft');

        // 3. The refusal is a deployment state, so a player is told nothing.
        $failure = CommerceFailure::classify(new CommerceNotConfiguredException('Commerce is not configured.'));
        $check($failure->errorCode() === CommerceCoreException::UNAVAILABLE,
            'An unconfigured commerce is an outage, not a refusal');
        $check($failure->playerMessage() === null,
            'A player is given no sentence about an unconfigured commerce');
        $check(CommerceFailure::status($failure) === 503,
            'An unconfigured commerce answers as an unavailable service');

        // 4. A refusal the service wrote for the player still reaches them.
        $refusal = CommerceFailure::classify(new \DomainException('Your character is online. Disconnect it first.'));
        $check($refusal->errorCode() === CommerceCoreException::REJECTED,
            'A player-actionable refusal keeps its kind');
        $check($refusal->playerMessage() === 'Your character is online. Disconnect it first.',
            'A player-actionable refusal keeps its sentence for the player');
    } finally {
        foreach (glob($directory . '/*') ?: [] as $file) if (is_file($file)) unlink($file);
        @rmdir($directory);
    }
};
