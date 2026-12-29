<?php
declare(strict_types=1);
namespace WebEngine\Backend\Modules;

use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Omniversal\PlayerStorageInterface;
use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Kernel;

/**
 * Read-only storage reads for whichever database is currently loaded.
 *
 * Container geometry and item widths are derived from discovered column metadata
 * rather than a per-emulator table, so these routes serve 10-byte (Kayito),
 * 16-byte (MuEMU family) and evidenced 32-byte vendor layouts from one code path.
 * Nothing here writes game state: every read reports its own write readiness, so a
 * caller can distinguish a decoded read from a layout that has not been proven.
 */
final class StorageModule implements ModuleInterface
{
    public function manifest(): array
    {
        return [
            'id' => 'storage',
            'name' => 'Inventory & Warehouse',
            'version' => '1.0.0',
            'api_version' => 1,
            'required' => false,
            'depends' => ['system'],
            'description' => 'Account-scoped inventory, equipment, warehouse and extended-warehouse reads using the active server mappings.',
        ];
    }

    public function register(Kernel $k): void
    {
        $k->router()->add('GET', '/me/characters/{name}/inventory', static function (Request $r, array $p) use ($k): Response {
            $data = self::storage($k)->read('inventory', self::user($k), $p['name']);
            self::assertFound($data, 'inventory');
            return Response::data($data);
        }, 'session');

        $k->router()->add('GET', '/me/characters/{name}/equipment', static function (Request $r, array $p) use ($k): Response {
            $data = self::storage($k)->read('equipment', self::user($k), $p['name']);
            self::assertFound($data, 'equipment');
            return Response::data($data);
        }, 'session');

        $k->router()->add('GET', '/me/warehouse', static function (Request $r) use ($k): Response {
            $vault = filter_var($r->query['vault'] ?? 0, FILTER_VALIDATE_INT);
            if ($vault === false || $vault < 0) {
                $vault = 0;
            }
            $container = $vault > 0 ? 'ext_warehouse' : 'warehouse';
            $data = self::storage($k)->read($container, self::user($k), '', $vault);
            self::assertFound($data, $container);
            return Response::data($data);
        }, 'session');

        $k->router()->add('GET', '/me/extended-warehouse', static function (Request $r) use ($k): Response {
            $query = new Request($r->method, $r->path, $r->query);
            $vault = $query->optionalInt('vault', 1, 1, 255);
            $data = self::storage($k)->read('ext_warehouse', self::user($k), '', $vault);
            self::assertFound($data, 'extended_warehouse');
            return Response::data($data);
        }, 'session');

        // What the currently loaded database actually supports. Values come from the
        // detected capability state, never from per-emulator defaults, so an
        // unprobed layout is reported as unprobed instead of guessed.
        $k->router()->add('GET', '/storage/compatibility', static function () use ($k): Response {
            $registry = CapabilityRegistry::active();
            if ($registry === null) {
                throw new Exception(503, 'Storage compatibility has not been detected for the loaded database yet.');
            }
            $containers = [];
            foreach ($registry->storageReadiness() as $container => $state) {
                $state = is_array($state) ? $state : [];
                $containers[$container] = [
                    'codec' => $state['codec'] ?? null,
                    'layout_id' => $state['layout_id'] ?? null,
                    'item_bytes' => $state['item_bytes'] ?? null,
                    'binary_column' => $state['binary_column'] ?? null,
                    'equipment_slots' => $state['equipment_slots'] ?? null,
                    'status' => $state['status'] ?? 'unknown',
                    'read_ready' => (bool)($state['read_ready'] ?? false),
                    'write_ready' => (bool)($state['write_ready'] ?? false),
                    'reason' => $state['reason'] ?? null,
                ];
            }
            return Response::data([
                'adapter_family' => $k->universalDb()->adapterFamilyStatus(),
                'item_format' => $registry->itemFormat(),
                'character_slots' => $registry->characterSlotsCount(),
                'containers' => $containers,
                'currencies' => $registry->currencies(),
            ]);
        }, 'session');
    }

    private static function storage(Kernel $k): PlayerStorageInterface
    {
        return $k->omniversalSdk()->playerStorage();
    }

    /** Character and warehouse reads stay account-scoped to the signed-in account. */
    private static function user(Kernel $k): string
    {
        return (string)($k->identity()->user()['username'] ?? '');
    }

    /** @param array<string, mixed>|null $data */
    private static function assertFound(?array $data, string $container): void
    {
        if ($data !== null) {
            return;
        }
        throw new Exception(404, 'No readable ' . $container . ' was found for this account.', [
            'container' => $container,
            'hint' => 'The container may be unmapped, the account may have no rows, or the binary layout may lack reviewed compatibility evidence.',
        ]);
    }
}