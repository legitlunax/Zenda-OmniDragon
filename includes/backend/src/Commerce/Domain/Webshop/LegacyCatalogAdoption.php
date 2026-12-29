<?php
declare(strict_types=1);

namespace WebEngine\Backend\Commerce\Domain\Webshop;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Sql;
use WebEngine\Backend\Commerce\Security\AuditLogger;

/** Explicit adoption; inventory() is read-only and apply() requires its exact hash. */
final class LegacyCatalogAdoption
{
    private SqlConnectionInterface $db;
    private string $schema;

    public function __construct(SqlConnectionInterface $db, string $schema = 'dbo')
    {
        Sql::identifier($schema);
        $this->db = $db;
        $this->schema = $schema;
    }

    private function table(string $name): string { return Sql::table($this->schema, $name); }

    public function inventory(): array
    {
        $snapshot = [];
        foreach (['ZendaWeb_webshop_items', 'ZendaWeb_webshop_packages', 'ZendaWeb_webshop_package_items',
                  'ZendaWeb_core_products', 'ZendaWeb_core_packages', 'ZendaWeb_core_package_items',
                  'ZendaWeb_core_listings', 'ZendaWeb_core_legacy_webshop_map'] as $table) {
            $order = $table === 'ZendaWeb_core_legacy_webshop_map' ? 'target_kind, legacy_id' : 'id';
            $snapshot[$table] = $this->db->fetchAll('SELECT * FROM ' . $this->table($table) . ' ORDER BY ' . $order);
        }
        $entries = [];
        $maps = $snapshot['ZendaWeb_core_legacy_webshop_map'];
        foreach (['product' => 'items', 'package' => 'packages'] as $kind => $suffix) {
            foreach ($snapshot['ZendaWeb_webshop_' . $suffix] as $row) {
                $id = (int)$row['id'];
                $members = $kind === 'package' ? array_values(array_filter($snapshot['ZendaWeb_webshop_package_items'],
                    static function (array $member) use ($id): bool { return (int)$member['package_id'] === $id; })) : [];
                $sourceHash = hash('sha256', Sql::json([$row, $members]));
                $map = null;
                foreach ($maps as $candidate) {
                    if ($candidate['target_kind'] === $kind && (int)$candidate['legacy_id'] === $id) $map = $candidate;
                }
                $code = $kind === 'product' ? (string)$row['sku'] : (string)$row['code'];
                $conflicts = [];
                // Existing definitions may have been adopted by 004 and edited since.
                // Never infer ownership from coincident game group/index or overwrite them.
                if ($map === null) {
                    $table = $kind === 'product' ? 'ZendaWeb_core_products' : 'ZendaWeb_core_packages';
                    foreach ($snapshot[$table] as $target) {
                        if (($target[$kind === 'product' ? 'sku' : 'code'] ?? '') === $code) $conflicts[] = (int)$target['id'];
                    }
                }
                $entries[] = [
                    'kind' => $kind, 'legacy_id' => $id, 'source_hash' => $sourceHash,
                    'status' => $map !== null ? (hash_equals((string)$map['source_hash'], $sourceHash) ? 'MAPPED' : 'SOURCE_CHANGED')
                        : ($conflicts ? 'REVIEW_EXISTING' : 'IMPORT'),
                    'existing_targets' => $conflicts, 'mapping' => $map,
                    'row' => $row, 'members' => $members,
                ];
            }
        }
        return ['hash' => hash('sha256', Sql::json($snapshot)), 'entries' => $entries];
    }

    /**
     * Resolutions: product:12 => reviewed global product ID (or package:34).
     * An existing listing additionally needs {target_id:N, listing_id:M}; both
     * definitions and commercial terms are then kept unchanged, deliberately.
     */
    public function apply(string $expectedHash, array $resolutions, string $actor, string $ip): array
    {
        if ($this->db->inTransaction()) throw new \LogicException('Legacy adoption needs its own transaction.');
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $expectedHash)) throw new \DomainException('Review an inventory hash first.');
        return $this->db->transaction(function () use ($expectedHash, $resolutions, $actor, $ip): array {
            $lock = $this->db->fetchOne("DECLARE @r int; EXEC @r = sys.sp_getapplock @Resource = :resource, @LockMode = 'Exclusive', @LockOwner = 'Transaction', @LockTimeout = 10000; SELECT @r AS lock_result;",
                ['resource' => 'ZendaMod.CommerceCore.WebshopAdoption.' . $this->schema]);
            if ($lock === null || (int)($lock['lock_result'] ?? -1) < 0) throw new \RuntimeException('Catalog adoption is busy.');
            // Operators must stop all catalog writers and checkout during adoption.
            foreach (['ZendaWeb_webshop_items', 'ZendaWeb_webshop_packages', 'ZendaWeb_webshop_package_items',
                      'ZendaWeb_core_products', 'ZendaWeb_core_packages', 'ZendaWeb_core_package_items',
                      'ZendaWeb_core_listings', 'ZendaWeb_core_legacy_webshop_map'] as $table) {
                $this->db->fetchAll('SELECT * FROM ' . $this->table($table) . ' WITH (TABLOCKX, HOLDLOCK)');
            }
            $plan = $this->inventory();
            if (!hash_equals($expectedHash, $plan['hash'])) throw new \DomainException('The catalog changed. Review a fresh inventory before applying.');
            $catalog = (new WebshopListings($this->db, $this->schema))->catalog();
            $results = [];
            foreach ($plan['entries'] as $entry) {
                if ($entry['status'] === 'MAPPED') { $results[] = $entry['mapping']; continue; }
                if ($entry['status'] === 'SOURCE_CHANGED') throw new \DomainException('A mapped legacy definition changed; review it manually.');
                $kind = $entry['kind'];
                $row = $entry['row'];
                $key = $kind . ':' . $entry['legacy_id'];
                $resolution = $resolutions[$key] ?? 0;
                $targetId = is_array($resolution) ? (int)($resolution['target_id'] ?? 0) : (int)$resolution;
                $reviewedListing = is_array($resolution) ? (int)($resolution['listing_id'] ?? 0) : 0;
                if ($entry['status'] === 'REVIEW_EXISTING' && $targetId < 1) throw new \DomainException('Explicit target resolution required for ' . $key . '.');
                if ($targetId > 0) {
                    $target = $kind === 'product' ? $catalog->product($targetId) : $catalog->package($targetId);
                    if ($target === null) throw new \DomainException('The reviewed target does not exist for ' . $key . '.');
                } elseif ($kind === 'product') {
                    $data = $row;
                    unset($data['id']);
                    $data['title'] = $row['title'] ?: $row['sku'];
                    $data['item_durability'] = $row['default_durability'];
                    $targetId = $catalog->saveProduct($data);
                } else {
                    $members = [];
                    foreach ($entry['members'] as $member) {
                        // Preserve the actual purchased vector, not a guessed product link.
                        $sockets = json_decode((string)$member['item_sockets'], true);
                        if (!is_array($sockets)) throw new \DomainException('Invalid legacy sockets in ' . $key . '.');
                        $member['item_sockets'] = implode(',', array_map('intval', $sockets));
                        $member['product_id'] = null;
                        $members[] = $member;
                    }
                    $targetId = $catalog->savePackage($row, $members);
                }
                $listingId = null;
                foreach ($catalog->listings('webshop') as $existing) {
                    if ($existing['target_kind'] === $kind && (int)$existing['target_id'] === $targetId) {
                        if ((int)$existing['id'] !== $reviewedListing) throw new \DomainException('An existing Webshop listing needs explicit listing_id reconciliation for ' . $key . '; no price or stock was overwritten.');
                        $listingId = $reviewedListing;
                    }
                }
                if ($reviewedListing > 0 && $listingId === null) throw new \DomainException('The reviewed listing does not belong to this Webshop target.');
                if ($listingId === null) {
                    $price = (int)($row['base_price'] ?? $row['fixed_price'] ?? 0);
                    if ($kind === 'package') {
                        $sum = array_sum(array_column($entry['members'], 'component_price'));
                        $discount = max(0, min(95, (int)$row['discount_percent']));
                        if (($row['pricing_mode'] === 'DYNAMIC_SUM' && $sum > 0) || $price <= 0) $price = max(1, (int)floor($sum * (100 - $discount) / 100));
                    }
                    $listingId = $catalog->saveListing([
                        'channel' => 'webshop', 'target_kind' => $kind, 'target_id' => $targetId,
                        'currency_code' => $row['currency_code'], 'price' => $price,
                        'category_id' => $row['category_id'] ?? null, 'min_tier' => $row['tier'] ?? 0,
                        'class_mask' => $row['class_mask'] ?? 0, 'stock_limit' => $row['stock_limit'],
                        'sort_order' => $row['popularity'], 'is_featured' => $row['is_featured'] ?? false,
                        'pricing_rules' => $row['pricing_rules'] ?? '{}', 'is_enabled' => $row['is_enabled'],
                    ]);
                    $this->db->execute('UPDATE ' . $this->table('ZendaWeb_core_listings')
                        . ' SET sold_count = :sold, release_at = :release WHERE id = :id',
                        ['sold' => (int)$row['sold_count'], 'release' => $row['release_at'], 'id' => $listingId]);
                }
                $mapping = ['kind' => $kind, 'legacy' => $entry['legacy_id'], 'target' => $targetId,
                    'listing' => $listingId, 'hash' => $entry['source_hash']];
                $this->db->execute('INSERT INTO ' . $this->table('ZendaWeb_core_legacy_webshop_map')
                    . ' (target_kind, legacy_id, target_id, listing_id, source_hash) VALUES (:kind, :legacy, :target, :listing, :hash)', $mapping);
                $results[] = $mapping;
            }
            (new AuditLogger($this->db, $this->schema))->record($actor, $ip, 'webshop.catalog.adopt', 'global-catalog', null,
                ['inventory_hash' => $expectedHash, 'mappings' => $results]);
            return $results;
        });
    }
}