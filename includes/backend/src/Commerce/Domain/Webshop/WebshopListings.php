<?php
declare(strict_types=1);

namespace WebEngine\Backend\Commerce\Domain\Webshop;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Commerce\Domain\Catalog\GlobalItemCatalog;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\GlobalCatalogSchema;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Sql;

/** Compatibility projections, never a second catalog or a second checkout writer. */
final class WebshopListings
{
    private SqlConnectionInterface $db;
    private string $schema;

    public function __construct(SqlConnectionInterface $db, string $schema = 'dbo')
    {
        Sql::identifier($schema);
        $this->db = $db;
        $this->schema = $schema;
    }

    public function catalog(): GlobalItemCatalog { return new GlobalItemCatalog($this->db, $this->schema); }

    /** A derived table preserves the existing filters and presentation vocabulary. */
    public function source(string $kind, bool $lock = false): string
    {
        $kind = GlobalCatalogSchema::targetKind($kind);
        $hint = $lock ? ' WITH (UPDLOCK, HOLDLOCK)' : '';
        $listings = Sql::table($this->schema, GlobalCatalogSchema::TABLE_LISTINGS);
        $targets = Sql::table($this->schema, GlobalCatalogSchema::targetTable($kind));
        $catResolve = $kind === 'product'
            ? 'COALESCE(l.category_id, CASE 
                WHEN p.item_group = 0 THEN 2 
                WHEN p.item_group IN (1, 2, 3) THEN 3 
                WHEN p.item_group = 4 THEN 4 
                WHEN p.item_group = 5 THEN 5 
                WHEN p.item_group = 6 THEN 12 
                WHEN p.item_group = 7 THEN 7 
                WHEN p.item_group = 8 THEN 8 
                WHEN p.item_group = 9 THEN 9 
                WHEN p.item_group = 10 THEN 10 
                WHEN p.item_group = 11 THEN 11 
                WHEN p.item_group = 12 THEN 13 
                WHEN p.item_group = 13 THEN 14 
                WHEN p.item_group IN (14, 15) THEN 15 
            END) AS category_id'
            : 'COALESCE(l.category_id, 16) AS category_id';
        $common = 'l.id, l.target_id, ' . $catResolve . ', l.currency_code, l.stock_limit, l.sold_count,
            l.sort_order AS popularity, l.is_featured, l.release_at, l.created_at, l.updated_at,
            l.class_mask AS listing_class_mask, l.pricing_rules,
            CASE WHEN l.is_enabled = 1 AND p.is_enabled = 1 THEN 1 ELSE 0 END AS is_enabled';
        if ($kind === 'product') {
            $fields = ', p.sku, COALESCE(l.label, p.title) AS title, p.description, p.item_group, p.item_index,
                p.item_level, p.item_additional, p.item_skill, p.item_luck, p.item_excellent, p.item_ancient,
                p.item_harmony, p.item_option380, p.item_sockets, p.item_durability,
                p.class_mask, p.min_level, p.max_level, p.max_additional, p.min_exc_options, p.max_exc_options,
                p.allowed_exc_mask, p.allow_skill, p.allow_luck, p.allow_ancient, p.allow_harmony,
                p.allow_option380, p.max_sockets, p.is_stackable, p.stack_sizes,
                p.item_durability AS default_durability, l.price AS base_price, l.min_tier AS tier';
        } else {
            $fields = ", p.code, p.code AS slug, COALESCE(l.label, p.name) AS name,
                COALESCE(l.description, p.description) AS description, l.class_mask,
                'FIXED' AS pricing_mode, l.price AS fixed_price, 0 AS discount_percent";
        }
        return '(SELECT ' . $common . $fields . ' FROM ' . $listings . ' l' . $hint
            . ' INNER JOIN ' . $targets . ' p' . $hint . ' ON p.id = l.target_id'
            . " WHERE l.channel = 'webshop' AND l.target_kind = '" . $kind . "')";
    }

    public function find(string $kind, int $id, bool $lock = false): ?array
    {
        return $this->db->fetchOne('SELECT * FROM ' . $this->source($kind, $lock) . ' ws WHERE id = :id', ['id' => $id]);
    }

    public function setEnabled(string $kind, int $id, bool $enabled): void
    {
        $kind = GlobalCatalogSchema::targetKind($kind);
        if ($this->find($kind, $id) === null) throw new \DomainException('That Webshop listing no longer exists.');
        $this->db->execute('UPDATE ' . Sql::table($this->schema, GlobalCatalogSchema::TABLE_LISTINGS)
            . " SET is_enabled = :enabled, updated_at = SYSUTCDATETIME() WHERE id = :id AND channel = 'webshop' AND target_kind = :kind",
            ['enabled' => $enabled ? 1 : 0, 'id' => $id, 'kind' => $kind]);
    }

    public function recordSale(string $kind, int $id): void
    {
        if (!$this->db->inTransaction()) throw new \LogicException('Webshop stock belongs to checkout transaction.');
        $kind = GlobalCatalogSchema::targetKind($kind);
        $affected = $this->db->execute('UPDATE ' . Sql::table($this->schema, GlobalCatalogSchema::TABLE_LISTINGS)
            . ' SET sold_count = sold_count + 1, updated_at = SYSUTCDATETIME()'
            . " WHERE id = :id AND channel = 'webshop' AND target_kind = :kind AND is_enabled = 1"
            . ' AND (stock_limit IS NULL OR sold_count < stock_limit)', ['id' => $id, 'kind' => $kind]);
        if ($affected !== 1) throw new \DomainException('This Webshop listing is no longer in stock.');
    }

    /** Global package resolution also expands quantities before fit checks and delivery. */
    public function members(int $targetId): array
    {
        $package = $this->catalog()->package($targetId);
        if ($package === null) throw new \DomainException('That package is unavailable.');
        $rows = [];
        foreach ($package['items'] as $member) {
            if ($member['product_id'] !== null) {
                $product = $this->catalog()->product((int)$member['product_id']);
                if ($product === null || empty($product['is_enabled'])) throw new \DomainException('A package product is unavailable.');
            }
            $sockets = trim((string)$member['sockets']);
            // Migration 004 historically copied JSON sockets verbatim. Support
            // those existing canonical rows without rewriting installed data.
            $decoded = $sockets !== '' && $sockets[0] === '[' ? json_decode($sockets, true) : null;
            if ($sockets !== '' && $sockets[0] === '[' && !is_array($decoded)) throw new \DomainException('Invalid package sockets.');
            $values = is_array($decoded) ? array_map('intval', $decoded)
                : ($sockets === '' ? [] : array_map('intval', explode(',', $sockets)));
            $quantity = max(1, (int)$member['quantity']);
            if ($quantity > 100 - count($rows)) throw new \DomainException('A package cannot deliver more than one hundred items.');
            for ($copy = 0; $copy < $quantity; ++$copy) {
                $row = ['id' => count($rows) + 1, 'component_price' => 0];
                foreach (['group','index','level','additional','skill','luck','excellent','ancient','harmony','option380','durability'] as $field) {
                    $row['item_' . $field] = $member[$field];
                }
                $row['item_sockets'] = json_encode(array_pad($values, 5, 255));
                $rows[] = $row;
            }
        }
        if (!$rows) throw new \DomainException('The selected package contains no items.');
        return $rows;
    }
}