<?php
declare(strict_types=1);
/**
 * Commerce never works by itself.
 *
 * The universal draft is the only authority that sets up and configures
 * commerce. This suite proves the runtime refuses without an activated draft
 * instead of falling back to the legacy Commerce Core settings, and that the
 * operator's tools - detection, compatibility review, serial review and the
 * legacy import - still work before such a draft exists, because the draft is
 * what the operator is about to create.
 */
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Commerce\ItemCommerceRuntime;
use WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;

require_once dirname(__DIR__) . '/Support/DraftAuthority.php';

return static function (callable $check, callable $throws): void {
    $root = str_replace('\\', '/', dirname(__DIR__, 3));
    $directory = sys_get_temp_dir() . '/sdk-draft-authority-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    try {
        $db = new class implements SqlConnectionInterface {
            public array $reads = [];
            public function driver(): string { return 'synthetic'; }
            public function inTransaction(): bool { return false; }
            public function fetchAll(string $sql, array $params = []): array { $this->reads[] = $sql; return []; }
            public function fetchOne(string $sql, array $params = []): ?array { $this->reads[] = $sql; return null; }
            public function execute(string $sql, array $params = []): int { throw new LogicException('No write is authorized.'); }
            public function transaction(callable $operation) { return $operation($this); }
        };
        $repository = new Repository($directory);
        $repository->save('webengine', ['SQL_DB_NAME' => 'SyntheticGame', 'SQL_USE_2_DB' => false]);

        // 1. Without an activated draft the runtime refuses.
        $message = '';
        try {
            CommerceGatewayFactory::settings($repository, ['enabled' => true]);
        } catch (\DomainException $error) {
            $message = $error->getMessage();
        }
        $check($message !== '', 'Commerce refuses to work without an activated universal draft');
        $check(strpos($message, 'universal draft is the only authority') !== false,
            'The refusal names the universal draft as the only authority: ' . $message);
        $check(strpos($message, 'Legacy Commerce Core settings cannot configure commerce by themselves') !== false,
            'The refusal says the legacy settings cannot configure commerce by themselves');

        // 2. A draft that is staged but not activated is still not an authority.
        $contract = CommerceCoreDraftAuthority::contract(['SQL_DB_NAME' => 'SyntheticGame', 'SQL_USE_2_DB' => false]);
        $stored = $repository->json('webengine');
        $stored['game_autodraft']['draft'] = $contract;
        $repository->save('webengine', $stored);
        $message = '';
        try {
            CommerceGatewayFactory::settings($repository, ['enabled' => true]);
        } catch (\DomainException $error) {
            $message = $error->getMessage();
        }
        $check($message !== '', 'A staged draft does not unlock commerce before it is activated');
        $check(strpos($message, 'universal draft is the only authority') !== false,
            'The staged-draft refusal names the universal draft');

        // 3. An activated draft is the authority.
        CommerceCoreDraftAuthority::activate($repository);
        $resolved = CommerceGatewayFactory::settings($repository, ['enabled' => true]);
        $check(($resolved['mappings']['character']['table'] ?? '') === 'Heroes',
            'The activated draft owns the commerce mappings');
        $check(($resolved['enabled'] ?? false) === true,
            'The activated draft owns the business enable switch');

        // 4. The legacy settings cannot override the activated draft.
        $resolved = CommerceGatewayFactory::settings($repository, [
            'enabled' => false,
            'mappings' => ['character' => ['table' => 'LegacyHeroes', 'owner' => 'LegacyOwner']],
            'codec' => 'kayito97k-10',
        ]);
        $check(($resolved['mappings']['character']['table'] ?? '') === 'Heroes',
            'The legacy settings cannot override the activated draft');
        $check(($resolved['codec'] ?? '') === 'muemu-16',
            'The activated draft owns the item codec');
        $check(($resolved['enabled'] ?? false) === true,
            'A legacy switch that nobody can reach cannot close the commerce the owner enabled');

        // 5. An activated draft without a commerce contract fails closed.
        $stored = $repository->json('webengine');
        unset($stored['game_autodraft']['active']['commerce']);
        $repository->save('webengine', $stored);
        $message = '';
        try {
            CommerceGatewayFactory::settings($repository, ['enabled' => true]);
        } catch (\DomainException $error) {
            $message = $error->getMessage();
        }
        $check($message !== '', 'An activated draft without a commerce contract fails closed');
        $check(strpos($message, 'Commerce is not configured.') === 0,
            'The closed runtime names the missing configuration: ' . $message);
        $check(strpos($message, 'Server Modes, Universal website draft') !== false,
            'The closed runtime names the universal draft step');
        $check(strpos($message, 'import the commerce contract into the draft') !== false,
            'The closed runtime names the action to take');
        $check(strpos($message, 'Legacy Commerce Core mappings cannot override the activated draft') !== false,
            'The closed runtime says the legacy mappings cannot override the draft');

        // The guidance is for an owner; a player is given nothing.
        $failure = \WebEngine\Backend\Commerce\Api\CommerceFailure::classify(
            new \WebEngine\Backend\Database\Universal\Commerce\CommerceNotConfiguredException('Commerce is not configured.')
        );
        $check($failure->playerMessage() === null, 'A player is given no sentence about an unconfigured commerce');
        $check(\WebEngine\Backend\Commerce\Api\CommerceFailure::status($failure) === 503,
            'An unconfigured commerce answers as an unavailable service');

        // 6. The operator's tools still work before a draft exists: the draft
        //    is what the operator is about to create.
        $repository->save('webengine', ['SQL_DB_NAME' => 'SyntheticGame', 'SQL_USE_2_DB' => false]);
        $runtime = new ItemCommerceRuntime(
            $repository,
            static function () use ($db): SqlConnectionInterface { return $db; },
            $root
        );
        $candidate = $runtime->settings();
        $check(is_array($candidate) && $candidate !== [],
            'The saved commerce settings are still readable as migration input');
        $detected = $runtime->autoDetect();
        $check(is_array($detected) && isset($detected['ok']),
            'Schema detection still works before a draft exists');
        $review = $runtime->validateCompatibility();
        $check(is_array($review),
            'The compatibility review of a candidate still works before a draft exists');
        $serial = $runtime->serialContractReview();
        $check(is_array($serial),
            'The serial allocator review still works before a draft exists');
    } finally {
        foreach (glob($directory . '/*') ?: [] as $file) if (is_file($file)) unlink($file);
        @rmdir($directory);
    }
};
