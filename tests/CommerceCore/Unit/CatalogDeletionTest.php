<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;
use ZendaMod\CommerceCore\Domain\Catalog\GlobalItemCatalog;
use ZendaMod\CommerceCore\Admin\GlobalCatalogWorkspace;

require_once dirname(__DIR__, 3) . '/dev/tests/Support/CommerceCoreSyntheticApi.php';

/** Strict, transactional fixture: unexpected SQL fails rather than returning success. */
final class CatalogDeletionConnection implements SqlConnectionInterface
{
    public array $products = [1 => ['id' => 1]];
    public array $packages = [2 => ['id' => 2]];
    public array $members = [3 => ['id' => 3, 'package_id' => 2, 'product_id' => 1]];
    public array $listings = [];
    public array $maps = [];
    public bool $mapInstalled = true;
    public array $writes = [];
    public int $commits = 0;
    public int $rollbacks = 0;
    public bool $failDelete = false;
    public bool $zeroDelete = false;
    private bool $active = false;

    public function driver(): string { return 'synthetic'; }
    public function inTransaction(): bool { return $this->active; }
    public function fetchAll(string $sql, array $params = []): array
    {
        throw new RuntimeException('Unexpected fetchAll in deletion fixture.');
    }
    public function fetchOne(string $sql, array $params = []): ?array
    {
        if (strpos($sql, 'SELECT OBJECT_ID') === 0) return ['object_id' => $this->mapInstalled ? 1 : null];
        if (strpos($sql, 'SELECT COUNT_BIG(*)') === 0 && strpos($sql, 'WITH (TABLOCKX,HOLDLOCK)') !== false && $this->active) return ['total'=>0];
        if (!$this->active || strpos($sql, 'WITH (UPDLOCK,HOLDLOCK)') === false) {
            throw new RuntimeException('Deletion reads must hold transaction locks.');
        }
        $id = $params['id'];
        if (strpos($sql, '[ZendaWeb_core_products]') !== false) return $this->products[$id] ?? null;
        if (strpos($sql, '[ZendaWeb_core_packages]') !== false) return $this->packages[$id] ?? null;
        if (strpos($sql, '[ZendaWeb_core_listings]') !== false) {
            if (strpos($sql, "channel = 'webshop'") !== false) {
                foreach ($this->listings as $row) {
                    if ($row['id'] === $id && $row['channel'] === 'webshop') return $row;
                }
                return null;
            }
            foreach ($this->listings as $row) {
                if ($row['target_kind'] === $params['kind'] && $row['target_id'] === $id) return $row;
            }
            return null;
        }
        if (strpos($sql, '[ZendaWeb_core_package_items]') !== false && strpos($sql, 'WHERE product_id = :id') !== false) {
            foreach ($this->members as $row) if ($row['product_id'] === $id) return $row;
            return null;
        }
        throw new RuntimeException('Unexpected fetchOne in deletion fixture: ' . $sql);
    }
    public function execute(string $sql, array $params = []): int
    {
        if (!$this->active || strpos($sql, 'DELETE FROM ') !== 0) throw new RuntimeException('Unexpected deletion write.');
        $this->writes[] = $sql;
        if ($params === []) {
            foreach (['maps'=>'ZendaWeb_core_legacy_webshop_map', 'listings'=>'ZendaWeb_core_listings',
                'members'=>'ZendaWeb_core_package_items', 'packages'=>'ZendaWeb_core_packages', 'products'=>'ZendaWeb_core_products'] as $property=>$table) {
                if ($sql === 'DELETE FROM [dbo].['.$table.']') {
                    if ($this->failDelete && $property === 'products') throw new RuntimeException('Fixture catalog reset failure');
                    $count = count($this->{$property});
                    $this->{$property} = [];
                    return $count;
                }
            }
            throw new RuntimeException('Unexpected bulk deletion write.');
        }
        $id = $params['id'];
        if (strpos($sql, '[ZendaWeb_core_legacy_webshop_map] WHERE listing_id = :id') !== false) {
            $count = 0;
            foreach ($this->maps as $key => $row) {
                if ($row['listing_id'] === $id) { unset($this->maps[$key]); ++$count; }
            }
            return $count;
        }
        if (strpos($sql, '[ZendaWeb_core_package_items] WHERE package_id = :id') !== false) {
            $count = 0;
            foreach ($this->members as $key => $row) {
                if ($row['package_id'] === $id) { unset($this->members[$key]); ++$count; }
            }
            return $count;
        }
        if ($this->failDelete) throw new RuntimeException('Injected parent deletion failure.');
        if ($this->zeroDelete) return 0;
        if (strpos($sql, "[ZendaWeb_core_listings] WHERE id = :id AND channel = 'webshop'") !== false) {
            foreach ($this->listings as $key => $row) {
                if ($row['id'] === $id && $row['channel'] === 'webshop') { unset($this->listings[$key]); return 1; }
            }
            return 0;
        }
        foreach (['products', 'packages'] as $kind) {
            if (strpos($sql, '[ZendaWeb_core_' . $kind . '] WHERE id = :id') !== false) {
                if (!isset($this->{$kind}[$id])) return 0;
                unset($this->{$kind}[$id]);
                return 1;
            }
        }
        throw new RuntimeException('Unexpected execute in deletion fixture: ' . $sql);
    }
    public function transaction(callable $operation)
    {
        if ($this->active) throw new RuntimeException('Unexpected nested transaction.');
        $snapshot = [$this->products, $this->packages, $this->members, $this->listings, $this->maps];
        $this->active = true;
        try {
            $result = $operation();
            ++$this->commits;
            return $result;
        } catch (Throwable $error) {
            [$this->products, $this->packages, $this->members, $this->listings, $this->maps] = $snapshot;
            ++$this->rollbacks;
            throw $error;
        } finally { $this->active = false; }
    }
}

return static function (callable $check, callable $throws): void {
    $db = new CatalogDeletionConnection();
    $catalog = new GlobalItemCatalog($db);
    $throws(static function () use ($catalog): void { $catalog->deleteProduct(1); },
        'A package reference prevents product deletion.', DomainException::class);
    $check(isset($db->products[1]) && $db->writes === [], 'Dependency refusal makes no writes.');
    foreach (['product' => 1, 'package' => 2] as $kind => $id) {
        $db->listings = [['id' => 4, 'target_kind' => $kind, 'target_id' => $id, 'is_enabled' => 0]];
        $method = $kind === 'product' ? 'deleteProduct' : 'deletePackage';
        $throws(static function () use ($catalog, $method, $id): void { $catalog->{$method}($id); },
            'Even disabled channel listings prevent ' . $kind . ' deletion.', DomainException::class);
        $check($db->writes === [], 'Listed ' . $kind . ' is untouched.');
    }
    $db->listings = [];
    foreach (['failDelete', 'zeroDelete'] as $failure) {
        $db->{$failure} = true;
        $throws(static function () use ($catalog): void { $catalog->deletePackage(2); },
            'A failed parent deletion is not reported as success.', $failure === 'failDelete' ? RuntimeException::class : DomainException::class);
        $check(isset($db->members[3], $db->packages[2], $db->products[1]), 'Package members roll back with parent deletion failure.');
        $db->{$failure} = false;
    }
    $catalog->deletePackage(2);
    $check($db->packages === [] && $db->members === [] && isset($db->products[1]),
        'Deleting a package removes its members but keeps underlying products.');
    $catalog->deleteProduct(1);
    $check($db->products === [] && $db->commits === 2 && $db->rollbacks === 5,
        'Unused product deletion commits and all rejected transactions rolled back.');
    $throws(static function () use ($catalog): void { $catalog->deleteProduct(1); }, 'Missing product is rejected.', DomainException::class);
    $throws(static function () use ($catalog): void { $catalog->deletePackage(2); }, 'Missing package is rejected.', DomainException::class);
    $throws(static function () use ($catalog): void { $catalog->deleteProduct(0); }, 'Invalid product ID is rejected.', DomainException::class);

    $synthetic = new CommerceCoreSyntheticConnection();
    $api = commerceCoreSyntheticApi([], $synthetic);
    $workspace = new GlobalCatalogWorkspace(new stdClass(), static function () use ($api) { return $api; });
    $throws(static function () use ($workspace): void {
        $workspace->dispatch(['catalog_action' => 'delete_package', 'package_id' => '2'], 'Owner', '127.0.0.1');
    }, 'Package deletion still requires explicit confirmation.', DomainException::class);
    foreach (['product', 'package'] as $kind) {
        $throws(static function () use ($workspace, $kind): void {
            $workspace->dispatch(['catalog_action' => 'delete_' . $kind, $kind . '_id' => '1 OR 1=1', 'confirm_delete' => '1'], 'Owner', '127.0.0.1');
        }, 'Deletion validates the ' . $kind . ' identifier.', DomainException::class);
    }
    $check($synthetic->statements === [], 'Unconfirmed or malformed deletion never reaches persistence.');

    // Keep the real API guard and workspace, but route catalog persistence to
    // the strict transactional fixture instead of any installed database.
    $db = new CatalogDeletionConnection();
    $catalog = new GlobalItemCatalog($db);
    $property = new ReflectionProperty($api, 'globalItemCatalog');
    $property->setAccessible(true);
    $property->setValue($api, $catalog);
    $gatewayProperty = new ReflectionProperty($api, 'catalogGateway');
    $gatewayProperty->setAccessible(true);
    $gatewayProperty->setValue($api, null);
    try {
        $workspace->dispatch(['catalog_action' => 'delete_product', 'product_id' => '1'], 'Owner', '127.0.0.1');
        $check(false, 'Referenced product deletion must be refused.');
    } catch (\ZendaMod\CommerceCore\Api\CommerceCoreException $error) {
        $check(strpos((string)$error->playerMessage(), 'belongs to a package') !== false,
            'The API preserves the actionable deletion refusal for the AdminCP.');
    }
    $check(isset($db->products[1]) && $db->writes === [], 'One-click deletion preserves referenced products.');
    $db->members = [];
    $notice = $workspace->dispatch(['catalog_action' => 'delete_product', 'product_id' => '1'], 'Owner', '127.0.0.1');
    $check($db->products === [] && $db->commits === 1 && strpos($notice['message'], 'permanently deleted') !== false,
        'A valid unused product is deleted through the workspace and API without confirmation.');

    $db->products = [1 => ['id' => 1]];
    $db->listings = [4 => ['id' => 4, 'channel' => 'webshop', 'target_kind' => 'product', 'target_id' => 1, 'sold_count' => 8],
        5 => ['id' => 5, 'channel' => 'vipstore', 'target_kind' => 'product', 'target_id' => 1]];
    $db->maps = [1 => ['listing_id' => 4]];
    foreach (['failDelete', 'zeroDelete'] as $failure) {
        $db->{$failure} = true;
        $throws(static function () use ($workspace): void {
            $workspace->dispatch(['catalog_action' => 'delete_webshop_listing', 'listing_id' => '4'], 'Owner', '127.0.0.1');
        }, 'Listing deletion failures are surfaced through the API.', \ZendaMod\CommerceCore\Api\CommerceCoreException::class);
        $check(isset($db->listings[4], $db->maps[1]), 'Failed removal rolls back the listing and its legacy map.');
        $db->{$failure} = false;
    }
    $notice = $workspace->dispatch(['catalog_action' => 'delete_webshop_listing', 'listing_id' => '4'], 'Owner', '127.0.0.1');
    $check(!isset($db->listings[4]) && $db->maps === [] && isset($db->products[1], $db->listings[5]),
        'One-click removal deletes an imported sold listing and its map, keeping products and other channels.');
    $check(strpos($notice['message'], 'purchase history were kept') !== false, 'Removal reports preserved purchase history.');
    $throws(static function () use ($catalog): void { $catalog->deleteWebshopListing(5); },
        'Other channels cannot be removed with the webshop action.', DomainException::class);
    $throws(static function () use ($catalog): void { $catalog->deleteWebshopListing(4); },
        'Repeated listing removal is rejected.', DomainException::class);
    $throws(static function () use ($workspace): void {
        $workspace->dispatch(['catalog_action' => 'delete_webshop_listing', 'listing_id' => '4 OR 1=1'], 'Owner', '127.0.0.1');
    }, 'One-click listing removal validates the identifier.', DomainException::class);
    $db->mapInstalled = false;
    $db->listings[6] = ['id' => 6, 'channel' => 'webshop'];
    $catalog->deleteWebshopListing(6);
    $check(!isset($db->listings[6]), 'Listing removal works without the optional legacy migration table.');
    foreach ([true, false] as $mapInstalled) {
        $db = new CatalogDeletionConnection(); $db->mapInstalled = $mapInstalled;
        $db->products = array_fill_keys(range(1, 1201), ['id'=>1]);
        $db->listings = [4=>['id'=>4,'channel'=>'webshop'], 5=>['id'=>5,'channel'=>'vipstore'],
            6=>['id'=>6,'channel'=>'rewards'], 7=>['id'=>7,'channel'=>'gifts'], 8=>['id'=>8,'channel'=>'lottery']];
        $db->maps = $mapInstalled ? [1=>['listing_id'=>4]] : [];
        $catalog = new GlobalItemCatalog($db);
        $before = [$db->products, $db->packages, $db->members, $db->listings, $db->maps];
        $db->failDelete = true;
        $throws(static function () use ($catalog): void { $catalog->clearConfiguredCatalog(); }, 'Bulk deletion failure propagates.', RuntimeException::class);
        $check([$db->products, $db->packages, $db->members, $db->listings, $db->maps] === $before && $db->rollbacks === 1, 'Late bulk failure rolls back every configured table.');
        $db->failDelete = false;
        $counts = $catalog->clearConfiguredCatalog();
        $check($counts === ['listings'=>5,'package_members'=>1,'packages'=>1,'products'=>1201], 'Bulk catalog reset includes all channels and exceeds pagination limits.');
        $check([$db->products, $db->packages, $db->members, $db->listings, $db->maps] === [[],[],[],[],[]], 'Bulk catalog reset removes dependency rows before definitions.');
        $check($catalog->clearConfiguredCatalog() === ['listings'=>0,'package_members'=>0,'packages'=>0,'products'=>0], 'Empty catalog reset safely reports zero deletions.');
    }
};