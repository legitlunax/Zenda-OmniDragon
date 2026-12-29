<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\Universal\StorageInterface;
use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Modules\StorageModule;
use WebEngine\Backend\Omniversal\OmniversalSdk;
use WebEngine\Backend\Omniversal\PlayerStorage;
use WebEngine\Backend\Commerce\Application\VaultSummary;

return static function (callable $check, callable $throws): void {
    $directory = sys_get_temp_dir() . '/sdk-storage-' . bin2hex(random_bytes(8));
    mkdir($directory . '/includes/config', 0700, true);
    $session = $_SESSION ?? null;
    try {
        $repo = new Repository($directory . '/includes/config');
        $repo->save('webengine', ['admins'=>[]]);
        $data = new class implements StorageInterface {
            public array $calls = [];
            public bool $missing = false;
            private function snapshot(array $call): ?array {
                $this->calls[] = $call;
                return $this->missing ? null : ['items'=>[], 'write_ready'=>false, 'write_block_reason'=>'Unverified fixture layout'];
            }
            public function getCharacterInventory(string $character, ?string $account = null): ?array { return $this->snapshot(['inventory',$account,$character]); }
            public function getCharacterEquipment(string $character, ?string $account = null): ?array { return $this->snapshot(['equipment',$account,$character]); }
            public function getAccountWarehouse(string $account): ?array { return $this->snapshot(['warehouse',$account]); }
            public function getExtendedWarehouse(string $account, int $vaultId = 1): ?array { return $this->snapshot(['ext_warehouse',$account,$vaultId]); }
            public function insertItem(string $account, array $targetSpec, $itemOrRaw, ?int $targetSlot = null, array $dimensions = ['w'=>1,'h'=>1], ?callable $dimensionResolver = null): array { throw new LogicException('Read route attempted insertion.'); }
            public function replaceItem(string $account, array $targetSpec, int $slot, $itemOrRaw, array $dimensions = ['w' => 1, 'h' => 1], ?callable $dimensionResolver = null): array { throw new LogicException('Read route attempted replacement.'); }
            public function removeItem(string $account, array $sourceSpec, int $sourceSlot, ?string $expectedSerial = null): array { throw new LogicException('Read route attempted removal.'); }
            public function moveItem(string $account, array $sourceSpec, int $sourceSlot, array $targetSpec, ?int $targetSlot = null, array $dimensions = ['w'=>1,'h'=>1], ?callable $dimensionResolver = null): array { throw new LogicException('Read route attempted movement.'); }
        };
        $storage = new PlayerStorage($data, static function (): array { throw new DomainException('Commerce catalog is not configured.'); });
        // Compose the real SDK by constructor parameter name, without resolving
        // any installed mapping, commerce settings, connection or provider.
        $refused = static function () { throw new LogicException('Unrelated SDK dependency resolved.'); };
        $args = [];
        foreach ((new ReflectionMethod(OmniversalSdk::class, '__construct'))->getParameters() as $parameter) {
            $args[] = $parameter->getName() === 'playerStorageFactory' ? static function () use ($storage) { return $storage; }
                : ($parameter->isOptional() ? null : $refused);
        }
        $sdk = new OmniversalSdk(...$args);
        $kernel = new Kernel($directory, $repo);
        $kernel->services()->replace('omniversal.sdk', static function () use ($sdk) { return $sdk; });
        (new StorageModule())->register($kernel);
        foreach ($kernel->router()->describe() as $route) {
            $check($route['access'] === 'session' && $route['method'] === 'GET', 'Storage routes retain session-only read access');
        }
        $_SESSION = ['valid'=>true,'userid'=>1,'username'=>'Alpha','timeout'=>time()];
        $dispatch = static function (Request $request) use ($kernel) {
            return $kernel->router()->dispatch($request, [$kernel->identity(), 'guard']);
        };
        $cases = [
            ['/me/characters/Hero/inventory', [], ['inventory','Alpha','Hero']],
            ['/me/characters/Hero/equipment', [], ['equipment','Alpha','Hero']],
            ['/me/warehouse', ['account'=>'Other'], ['warehouse','Alpha']],
            ['/me/extended-warehouse', [], ['ext_warehouse','Alpha',1]],
            ['/me/extended-warehouse', ['vault'=>'3','account'=>'Other'], ['ext_warehouse','Alpha',3]],
            ['/me/extended-warehouse', ['vault'=>'255'], ['ext_warehouse','Alpha',255]],
        ];
        foreach ($cases as [$path, $query, $expected]) {
            $response = $dispatch(new Request('GET', $path, [], [], $query));
            $check($response->status === 200, 'SDK answers storage read without commerce catalog: ' . $path);
            $check(end($data->calls) === $expected, 'Exact signed-in account, character and vault delegated');
            $check($response->payload['data']['write_ready'] === false, 'Read response does not grant write readiness');
            $check($response->payload['data']['write_block_reason'] === 'Unverified fixture layout', 'Authority refusal remains intact');
        }
        $before = count($data->calls);
        foreach (['0','256','-1','1.5','invalid',['3']] as $vault) {
            try {
                $dispatch(new Request('GET', '/me/extended-warehouse', [], [], ['vault'=>$vault]));
                $check(false, 'Invalid vault must be rejected');
            } catch (Exception $error) { $check($error->status === 422, 'Invalid query vault rejected before reading'); }
        }
        $check(count($data->calls) === $before, 'Invalid vault never reaches storage authority');
        foreach (['/me/characters/Hero/inventory','/me/characters/Hero/equipment','/me/warehouse','/me/extended-warehouse'] as $path) {
            $data->missing = true;
            try {
                $dispatch(new Request('GET', $path));
                $check(false, 'Absent storage must not become empty success');
            } catch (Exception $error) { $check($error->status === 404, 'Unanswered container remains 404'); }
        }
        $_SESSION = [];
        $before = count($data->calls);
        try {
            $dispatch(new Request('GET', '/me/warehouse'));
            $check(false, 'Anonymous storage read must fail');
        } catch (Exception $error) { $check($error->status === 401, 'Session guard rejects anonymous storage read'); }
        $check(count($data->calls) === $before, 'Anonymous request never reaches storage authority');
        $throws(static function () use ($storage) { $storage->insert('Alpha','warehouse','',1,['group'=>0,'index'=>1],null); }, 'Absent catalog still refuses dimension-dependent mutation', DomainException::class);
        $root = dirname(__DIR__, 3);
        $source = file_get_contents($root . '/includes/backend/src/Kernel.php');
        $start = strpos($source, 'function(): Omniversal\\PlayerStorageInterface');
        $end = strpos($source, 'function(): Omniversal\\PlayerDirectoryInterface', $start);
        $factory = substr($source, $start, $end - $start);
        $check(strpos($factory, 'new Omniversal\\PlayerStorage') < strpos($factory, 'itemCommerce()->catalog()'), 'Kernel catalog lookup stays inside lazy dimensions callback');
        $page = file_get_contents($root . '/modules/usercp/warehouse.php');
        $check(strpos($page, 'omniversalSdk()->itemCommerce()->api()') !== false && strpos($page, "get('commerce.api')") === false, 'Warehouse page resolves SDK-owned API');
        $check(strpos($page, 'VaultSummary::mainWarehouseOnly(') !== false, 'Warehouse page uses the shared vault vocabulary and shows the main warehouse alone');
        $check(strpos($page, 'VaultSummary::requestedNumber(') === false, 'Warehouse page never reads the vault out of the request');
        $summary = VaultSummary::normalize(['active_vault'=>3,'vaults'=>[['vault_id'=>0],['vault_id'=>3]]]);
        $check(VaultSummary::numbers($summary) === [0,3] && $summary['active_vault'] === 3, 'Distinct primary and extended vault identities survive presentation');
    } finally {
        if ($session === null) unset($_SESSION); else $_SESSION = $session;
        foreach (glob($directory . '/includes/config/*') as $file) unlink($file);
        rmdir($directory . '/includes/config');
        rmdir($directory . '/includes');
        rmdir($directory);
    }
};