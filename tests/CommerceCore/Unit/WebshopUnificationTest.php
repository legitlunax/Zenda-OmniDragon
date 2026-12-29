<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;
use ZendaMod\CommerceCore\Domain\Webshop\WebshopListings;
use ZendaMod\CommerceCore\Domain\Webshop\LegacyCatalogAdoption;
use ZendaMod\CommerceCore\Domain\Catalog\GlobalItemCatalog;

return static function (callable $check, callable $throws): void {
    $db = new class implements SqlConnectionInterface {
        public array $reads = [];
        public array $writes = [];
        public array $tables = [];
        public bool $active = false;
        public int $affected = 1;
        public function driver(): string { return 'synthetic'; }
        public function inTransaction(): bool { return $this->active; }
        public function transaction(callable $operation) {
            if ($this->active) throw new LogicException('Nested transaction.');
            $before = $this->writes;
            $this->active = true;
            try { return $operation($this); }
            catch (Throwable $error) { $this->writes = $before; throw $error; }
            finally { $this->active = false; }
        }
        public function fetchAll(string $sql, array $params = []): array {
            $this->reads[] = [$sql, $params];
            if (strpos($sql, 'sp_getapplock') !== false) return [['lock_result'=>0]];
            if (strpos($sql, 'SCOPE_IDENTITY') !== false) return [['id'=>1]];
            if (strpos($sql, 'ZendaWeb_core_package_items') !== false) return $this->tables['members'] ?? [];
            if (strpos($sql, 'ZendaWeb_core_products') !== false && strpos($sql, 'ZendaWeb_core_listings') === false) {
                if (isset($params['id'])) return isset($this->tables['products'][$params['id']]) ? [$this->tables['products'][$params['id']]] : [];
                return array_values($this->tables['products'] ?? []);
            }
            if (strpos($sql, 'ZendaWeb_core_packages') !== false && strpos($sql, 'ZendaWeb_core_listings') === false) {
                if (isset($params['id'])) return isset($this->tables['packages'][$params['id']]) ? [$this->tables['packages'][$params['id']]] : [];
                return array_values($this->tables['packages'] ?? []);
            }
            foreach ($this->tables as $table => $rows) if (strpos($sql, '[' . $table . ']') !== false) return $rows;
            if (strpos($sql, 'ZendaWeb_core_listings') !== false && isset($params['id'])) return [['id'=>$params['id']]];
            return [];
        }
        public function fetchOne(string $sql, array $params = []): ?array { return $this->fetchAll($sql, $params)[0] ?? null; }
        public function execute(string $sql, array $params = []): int { $this->writes[] = [$sql, $params]; return $this->affected; }
    };
    $listings = new WebshopListings($db, 'isolated_core');
    $check($db->reads === [] && $db->writes === [], 'Constructing the listing adapter has no side effects.');
    foreach (['product','package'] as $kind) {
        $source = $listings->source($kind);
        $check(strpos($source, '[isolated_core].[ZendaWeb_core_listings]') !== false, 'Projection uses the configured global schema: ' . $kind);
        $check(strpos($source, "l.channel = 'webshop'") !== false && strpos($source, "l.target_kind = '" . $kind . "'") !== false, 'Projection fences channel and target kind: ' . $kind);
        $check(strpos($source, 'l.is_enabled = 1 AND p.is_enabled = 1') !== false, 'Definition and listing must both be enabled: ' . $kind);
        $check(strpos($source, 'ZendaWeb_webshop_items') === false && strpos($source, 'ZendaWeb_webshop_packages') === false, 'Projection never reads legacy definitions: ' . $kind);
        $check(substr_count($listings->source($kind, true), 'WITH (UPDLOCK, HOLDLOCK)') === 2, 'Checkout locks both the listing and canonical target: ' . $kind);
    }
    $throws(static function () use ($listings): void { $listings->source("product'; DROP TABLE warehouse;"); }, 'A projection kind cannot inject SQL.');
    $throws(static function () use ($db): void { new WebshopListings($db, 'bad.schema'); }, 'A projection schema cannot inject SQL.');
    $throws(static function () use ($listings): void { $listings->recordSale('product', 1); }, 'Stock writes require the existing checkout transaction owner.');
    $db->transaction(static function () use ($listings): void { $listings->recordSale('product', 1); });
    [$sql, $params] = $db->writes[0];
    $check(strpos($sql, 'stock_limit IS NULL OR sold_count < stock_limit') !== false && strpos($sql, "channel = 'webshop'") !== false, 'Stock decrement is guarded even after locking.');
    $check($params === ['id'=>1, 'kind'=>'product'], 'Stock update addresses one global listing kind.');
    $db->affected = 0;
    $throws(static function () use ($db, $listings): void { $db->transaction(static function () use ($listings): void { $listings->recordSale('package', 1); }); }, 'An unavailable stock write aborts the entire checkout.');
    $check(count($db->writes) === 1 && !$db->active, 'Stock rejection rolls back and releases the transaction.');
    $db->affected = 1;
    $listings->setEnabled('product', 1, false);
    [$sql, $params] = $db->writes[1];
    $check(strpos($sql, 'SET is_enabled') !== false && strpos($sql, 'DELETE') === false, 'Listing removal is reversible, not a destructive delete.');
    $check(strpos($sql, 'sold_count =') === false && $params['enabled'] === 0, 'Removal never resets sales history.');

    $member = ['package_id'=>8, 'product_id'=>null, 'item_group'=>7, 'item_index'=>1,
        'item_level'=>13, 'item_additional'=>4, 'item_skill'=>1, 'item_luck'=>0,
        'item_excellent'=>5, 'item_ancient'=>6, 'item_harmony'=>0, 'item_option380'=>0,
        'item_sockets'=>'254,255,255,255,255', 'item_durability'=>90, 'quantity'=>3, 'sort_order'=>0];
    $db->tables['packages'] = [8=>['id'=>8, 'name'=>'Canonical bundle', 'is_enabled'=>1]];
    $db->tables['members'] = [$member];
    $members = $listings->members(8);
    $check(count($members) === 3, 'Canonical quantities expand before fit simulation and checkout.');
    $check($members[2]['item_ancient'] === 6 && $members[2]['item_additional'] === 4, 'Expanded vectors retain ancient type and additional steps.');
    $check(json_decode($members[0]['item_sockets'], true) === [254,255,255,255,255], 'Canonical socket CSV reaches the existing tooltip/validator JSON vocabulary.');
    $db->tables['members'][0]['item_sockets'] = '[254,255,255,255,255]';
    $check(json_decode($listings->members(8)[0]['item_sockets'], true) === [254,255,255,255,255],
        'Historical migration-004 canonical JSON sockets remain readable without installed data rewrites.');
    $db->tables['members'][0]['quantity'] = 101;
    $throws(static function () use ($listings): void { $listings->members(8); }, 'Package expansion is bounded before allocating memory or serials.');
    $db->tables['members'][0]['quantity'] = 1;
    $db->tables['members'][0]['product_id'] = 9;
    $db->tables['members'][0] += ['p_sku'=>'BLADE','p_title'=>'Blade','p_group'=>0,'p_index'=>15,'p_level'=>11,
        'p_additional'=>2,'p_skill'=>0,'p_luck'=>1,'p_excellent'=>3,'p_ancient'=>5,
        'p_harmony'=>0,'p_option380'=>0,'p_sockets'=>'','p_durability'=>null];
    $db->tables['products'][9] = ['id'=>9,'item_group'=>0,'item_index'=>15,'item_level'=>11,'item_additional'=>2,'is_enabled'=>false];
    $throws(static function () use ($listings): void { $listings->members(8); }, 'A disabled referenced global product cannot be delivered through a package.');
    $db->tables['products'][9]['is_enabled'] = true;
    $members = $listings->members(8);
    $check($members[0]['item_group'] === 0 && $members[0]['item_level'] === 11, 'Referenced canonical definitions win over stale package copies.');

    $db->tables = [];
    $adoption = new LegacyCatalogAdoption($db, 'isolated_core');
    $writesBefore = count($db->writes);
    $plan = $adoption->inventory();
    $check(strlen($plan['hash']) === 64 && $plan['entries'] === [], 'Empty inventory is deterministic and bounded to website catalog tables.');
    $check($adoption->inventory() === $plan && count($db->writes) === $writesBefore, 'Repeated inventory is read-only.');
    $throws(static function () use ($adoption): void { $adoption->apply(str_repeat('0',64), [], 'Owner','127.0.0.1'); }, 'A stale inventory hash cannot import anything.');
    $check(count($db->writes) === $writesBefore, 'Rejected adoption writes no mappings, definitions or audit.');
    $legacy = ['id'=>2,'sku'=>'OLD','title'=>'Old blade'];
    $db->tables['ZendaWeb_webshop_items'] = [$legacy];
    $db->tables['products'][3] = ['id'=>3,'sku'=>'OLD'];
    $plan = $adoption->inventory();
    $check($plan['entries'][0]['status'] === 'REVIEW_EXISTING' && $plan['entries'][0]['existing_targets'] === [3], 'Matching SKU requires explicit reconciliation, never blind merging.');
    $throws(static function () use ($adoption, $plan): void { $adoption->apply($plan['hash'], [], 'Owner','127.0.0.1'); }, 'An unresolved legacy/global collision blocks the transaction.');
    $sourceHash = $plan['entries'][0]['source_hash'];
    $db->tables['ZendaWeb_core_legacy_webshop_map'] = [['target_kind'=>'product','legacy_id'=>2,'target_id'=>3,'listing_id'=>5,'source_hash'=>$sourceHash]];
    $plan = $adoption->inventory();
    $check($plan['entries'][0]['status'] === 'MAPPED', 'Durable mappings make repeated adoption explicit.');
    $mapped = $adoption->apply($plan['hash'], [], 'Owner','127.0.0.1');
    $check(count($mapped) === 1 && $mapped[0]['listing_id'] === 5, 'Repeat adoption reuses the durable target and listing without creating definitions.');
    $lastWrite = $db->writes[count($db->writes)-1];
    $check(strpos($lastWrite[0], 'ZendaWeb_audit_logs') !== false, 'Explicit adoption remains audited even when every row is already mapped.');
    $db->tables['ZendaWeb_webshop_items'][0]['title'] = 'Changed after adoption';
    $plan = $adoption->inventory();
    $check($plan['entries'][0]['status'] === 'SOURCE_CHANGED', 'Changed legacy sources cannot overwrite canonical definitions on retry.');

    $root = dirname(__DIR__, 3);
    $service = file_get_contents($root . '/includes/backend/src/Commerce/Domain/Webshop/WebshopService.php');
    $check(strpos($service, 'catalog_listing_id') !== false, 'New order receipts distinguish listing IDs from historical legacy references.');
    foreach (['WebshopCatalogService','ItemPackageService'] as $name) {
        $source = file_get_contents($root . '/includes/commerce-core/Domain/Webshop/' . $name . '.php');
        $check(strpos($source, 'WebshopSchema::TABLE_ITEMS') === false && strpos($source, 'WebshopSchema::TABLE_PACKAGES') === false,
            'The live compatibility service no longer reads or writes legacy definitions: ' . $name);
    }

    require_once $root . '/dev/tests/Support/CommerceCoreSyntheticApi.php';
    $memory = new CommerceCoreSyntheticConnection();
    $memory->catalogInstalled = true;
    $catalog = new GlobalItemCatalog($memory);
    $productId = $catalog->saveProduct(['sku'=>'UNIFIED','title'=>'Unified product','item_group'=>0,'item_index'=>15,
        'max_additional'=>3,'stack_sizes'=>'[1,10]']);
    $api = commerceCoreSyntheticApi([], $memory);
    $id = $api->catalog()->list('webshop','product',$productId,'ZEN',100,
        ['channel'=>'gifts','target_kind'=>'package','target_id'=>999,'currency_code'=>'BAD','price'=>0,
         'pricing_rules'=>'{"level_weight":12}','is_featured'=>true]);
    $listing = $catalog->listing($id);
    $check($listing['channel'] === 'webshop' && $listing['target_kind'] === 'product' && $listing['target_id'] === $productId,
        'Options cannot override the gateway channel or canonical target.');
    $check($listing['price'] === 100 && $listing['currency_code'] === 'ZEN', 'Options cannot forge the explicit gateway price or currency.');
    $check(json_decode($listing['pricing_rules'], true) === ['level_weight'=>12] && $listing['is_featured'] === 1,
        'Channel pricing modifiers and merchandising metadata persist in the global listing.');
    $catalog->setListingEnabled($id, false);
    $sameId = $api->catalog()->list('webshop','product',$productId,'ZEN',200);
    $check($sameId === $id && $catalog->listing($id)['is_enabled'], 'Re-add resumes the same global listing identity.');
    $catalog->saveProduct(['sku'=>'UNIFIED','title'=>'Renamed globally','item_group'=>0,'item_index'=>15], $productId);
    $product = $catalog->product($productId);
    $check($product['max_additional'] === 3 && json_decode($product['stack_sizes'], true) === [1,10],
        'Older global callers cannot erase newly adopted additional/stack constraints by omission.');
    $throws(static function () use ($catalog, $productId): void {
        $catalog->saveListing(['channel'=>'webshop','target_kind'=>'product','target_id'=>$productId,'currency_code'=>'ZEN','price'=>1,'pricing_rules'=>'not-json']);
    }, 'Malformed channel pricing metadata is rejected before writing.');
    $db->tables = [];
    $db->reads = [];
    $nativeCatalog = new GlobalItemCatalog($db);
    $check($nativeCatalog->saveProduct(['sku'=>'BATCH','title'=>'Batch identity','item_group'=>0,'item_index'=>15]) === 1,
        'A native-style connection gets its new identity from the INSERT batch.');
    $batches = array_values(array_filter(array_column($db->reads, 0), static function (string $sql): bool {
        return strpos($sql, 'SCOPE_IDENTITY') !== false;
    }));
    $check(count($batches) === 1 && strpos($batches[0], 'INSERT INTO') !== false,
        'SCOPE_IDENTITY is never queried in a separate PDO scope.');
    $check(strpos($batches[0], 'SET NOCOUNT') === false, 'Identity reads do not alter session row-count behavior used by stock and CAS checks.');
};