<?php
declare(strict_types=1);

namespace WebEngine\Backend\Commerce\Domain\Webshop;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Commerce\Domain\Items\AncientType;
use WebEngine\Backend\Commerce\Domain\Items\ItemCatalogService;
use WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver;
use WebEngine\Backend\Commerce\Domain\Items\ItemTooltipService;
use WebEngine\Backend\Commerce\Domain\Storage\MultiWarehouseService;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Sql;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\WebshopSchema;

/**
 * Package & Bundle System (ItemPackageService).
 *
 * Provides:
 *  - Canonical global package members, exposed through Webshop listing IDs.
 *  - Exact channel listing prices (legacy dynamic sums freeze during reviewed adoption).
 *  - Individual MU-style tooltip payload + HTML and icon previews for every item in the package.
 *  - Multi-item multi-vault 2D bin-packing pre-allocation checks (`checkVaultFit`).
 */
final class ItemPackageService
{
    private SqlConnectionInterface $db;
    private WebshopCatalogService $catalogService;
    private ItemCatalogService $itemCatalog;
    private ItemTooltipService $tooltip;
    private MultiWarehouseService $multiWarehouse;
    private string $schema;

    public function __construct(
        SqlConnectionInterface $db,
        WebshopCatalogService $catalogService,
        ItemCatalogService $itemCatalog,
        ItemTooltipService $tooltip,
        MultiWarehouseService $multiWarehouse,
        string $schema = 'dbo'
    ) {
        Sql::identifier($schema);
        $this->db = $db;
        $this->catalogService = $catalogService;
        $this->itemCatalog = $itemCatalog;
        $this->tooltip = $tooltip;
        $this->multiWarehouse = $multiWarehouse;
        $this->schema = $schema;
    }

    /**
     * Administrative view of a package, enabled or not, with raw component rows.
     *
     * getPackage() deliberately only serves enabled packages to shoppers; editing
     * needs the stored definition whatever its enabled state.
     *
     * @return array<string,mixed>|null
     */
    public function findPackageForAdmin(int $packageId): ?array
    {
        $listings = new WebshopListings($this->db, $this->schema);
        $row = $listings->find('package', $packageId);
        if ($row === null) return null;
        $row['component_items'] = $listings->members((int)$row['target_id']);
        return $row;
    }

    /**
     * Create or update a package definition.
     *
     * A package with no id is inserted; a positive id updates in place. The code
     * column is the stable identity used by links, so it is only assigned on insert.
     *
     * @param array<string,mixed> $data
     * @return int package id
     */
    public function savePackage(array $data): int
    {
        throw new \DomainException('Webshop cannot define packages or members. Edit Packages in the global Commerce Core catalog.');
    }

    /** Replace the component items of a package in one transaction. */
    public function savePackageItems(int $packageId, array $items): int
    {
        throw new \DomainException('Webshop cannot define packages or members. Edit Packages in the global Commerce Core catalog.');
    }

    public function setPackageEnabled(int $packageId, bool $enabled): void
    {
        (new WebshopListings($this->db, $this->schema))->setEnabled('package', $packageId, $enabled);
    }

    /** Remove a package. Component rows cascade in the schema. */
    public function deletePackage(int $packageId): void
    {
        (new WebshopListings($this->db, $this->schema))->setEnabled('package', $packageId, false);
    }

    /**
     * Lists Webshop packages with component item previews, tooltips, and pricing breakdown.
     *
     * A shopper is offered the packages that are on sale. The AdminCP needs
     * every package, because a package an operator has closed must stay
     * visible: it is the only way to open it again.
     *
     * @param array<string,mixed> $filters
     * @param bool $onlyEnabled hide the packages that are not on sale
     * @return array<int,array>
     */
    public function listPackages(array $filters = [], bool $onlyEnabled = true): array
    {
        $this->catalogService->ensureInitialized();
        $pkgTable = (new WebshopListings($this->db, $this->schema))->source('package') . ' ws';

        $where = $onlyEnabled ? ['is_enabled = 1'] : ['1 = 1'];
        $params = [];

        if (!empty($filters['category_id'])) {
            $where[] = 'category_id = :cat_id';
            $params['cat_id'] = (int)$filters['category_id'];
        }
        if (!empty($filters['currency_code']) && is_string($filters['currency_code'])) {
            $where[] = 'currency_code = :curr';
            $params['curr'] = trim($filters['currency_code']);
        }
        if (!empty($filters['class_mask']) && is_numeric($filters['class_mask'])) {
            $where[] = '(class_mask = 0 OR (class_mask & :cmask) <> 0)';
            $params['cmask'] = (int)$filters['class_mask'];
        }

        $rows = $this->db->fetchAll(
            'SELECT * FROM ' . $pkgTable . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY popularity DESC, id ASC',
            $params
        );

        $packages = [];
        foreach ($rows as $row) {
            $packages[] = $this->hydratePackage($row);
        }
        return $packages;
    }

    /**
     * Retrieves a single package by ID with full item tooltips and optional warehouse bin-packing verification.
     */
    public function getPackage(int $packageId, ?string $account = null, ?int $preferredVaultId = null): ?array
    {
        $this->catalogService->ensureInitialized();
        $pkgTable = (new WebshopListings($this->db, $this->schema))->source('package') . ' ws';
        $row = $this->db->fetchOne(
            'SELECT * FROM ' . $pkgTable . ' WHERE id = :id AND is_enabled = 1',
            ['id' => $packageId]
        );
        if ($row === null) {
            return null;
        }
        $pkg = $this->hydratePackage($row);

        if ($account !== null && $account !== '') {
            $pkg['vault_fit'] = $this->checkVaultFit($pkg, $account, $preferredVaultId);
        }
        return $pkg;
    }

    /**
     * Simulates 2D bin-packing across the target warehouse (or across all unlocked multi-warehouses)
     * to verify that all $N$ items in the package fit concurrently.
     *
     * @param array<string,mixed> $hydratedPackage
     * @return array{fits:bool,vault_id:?int,allocations:?array,error:?string}
     */
    public function checkVaultFit(array $hydratedPackage, string $account, ?int $preferredVaultId = null): array
    {
        $dimensionsList = [];
        foreach ($hydratedPackage['items'] ?? [] as $idx => $comp) {
            $dimensionsList[$idx] = [
                'group' => (int)$comp['item_group'],
                'index' => (int)$comp['item_index'],
                'width' => (int)$comp['width'],
                'height' => (int)$comp['height'],
            ];
        }

        try {
            $resolved = $this->multiWarehouse->resolveTargetVault($account, $dimensionsList, $preferredVaultId, false);
            return [
                'fits' => true,
                'vault_id' => $resolved['vault_id'],
                'allocations' => $resolved['allocations'],
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'fits' => false,
                'vault_id' => $preferredVaultId,
                'allocations' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Simulates 2D bin-packing allocation for a package ID against a target account's warehouses.
     *
     * @return array{fits:bool,vault_id:int,vault_number:int,slots:int[],allocations:array<int,int>}
     */
    public function simulateAllocation(string $account, int $packageId, ?int $preferredVaultId = null): array
    {
        $pkg = $this->getPackage($packageId);
        if ($pkg === null) {
            throw new \DomainException('Webshop package not found.');
        }
        $fit = $this->checkVaultFit($pkg, $account, $preferredVaultId);
        if (!$fit['fits']) {
            throw new \DomainException($fit['error'] ?? 'The package items do not fit into the requested warehouse vault.');
        }
        $vaultId = (int)$fit['vault_id'];
        $alloc = $fit['allocations'] ?? [];
        return [
            'fits' => true,
            'vault_id' => $vaultId,
            'vault_number' => $vaultId,
            'slots' => array_values($alloc),
            'allocations' => $alloc,
        ];
    }

    private function hydratePackage(array $row): array
    {
        $pkgId = (int)$row['id'];
        $itemRows = (new WebshopListings($this->db, $this->schema))->members((int)$row['target_id']);

        $currencies = $this->catalogService->activeCurrencies();
        $currencyCode = (string)$row['currency_code'];
        $currencyName = $currencies[$currencyCode]['name'] ?? $currencyCode;

        $items = [];
        $componentSum = 0;
        $totalGridCells = 0;

        foreach ($itemRows as $ir) {
            $grp = (int)$ir['item_group'];
            $idx = (int)$ir['item_index'];
            $lvl = (int)($ir['item_level'] ?? 0);
            $add = (int)($ir['item_additional'] ?? 0);
            $skill = !empty($ir['item_skill']);
            $luck = !empty($ir['item_luck']);
            $exc = (int)($ir['item_excellent'] ?? 0);
            $anc = (int)($ir['item_ancient'] ?? 0);
            $harm = (int)($ir['item_harmony'] ?? 0);
            $opt380 = !empty($ir['item_option380']);
            $sockets = json_decode((string)($ir['item_sockets'] ?? '[255,255,255,255,255]'), true);
            if (!is_array($sockets) || count($sockets) < 5) {
                $sockets = [255, 255, 255, 255, 255];
            }

            $def = $this->itemCatalog->definition($grp, $idx);
            $width = max(1, (int)($def['width'] ?? 1));
            $height = max(1, (int)($def['height'] ?? 1));
            $dur = isset($ir['item_durability']) && $ir['item_durability'] !== null
                ? (int)$ir['item_durability']
                : (int)($def['max_durability'] ?? 255);

            $compPrice = max(0, (int)($ir['component_price'] ?? 0));
            $componentSum += $compPrice;
            $totalGridCells += ($width * $height);

            $itemVector = [
                'group' => $grp,
                'index' => $idx,
                'level' => $lvl,
                'durability' => $dur,
                'skill' => $skill,
                'luck' => $luck,
                'additional' => $add,
                'excellent' => $exc,
                'ancient' => $anc,
                'harmony' => $harm,
                'option380' => $opt380,
                'sockets' => array_slice(array_map('intval', $sockets), 0, 5),
                'width' => $width,
                'height' => $height,
            ];

            $tooltipPayload = $this->tooltip->buildPayload($itemVector);

            $items[] = [
                'id' => (int)$ir['id'],
                'item_group' => $grp,
                'item_index' => $idx,
                'name' => $tooltipPayload['name'],
                'title' => is_array($tooltipPayload['title']) ? ($tooltipPayload['title']['text'] ?? $tooltipPayload['name']) : (string)$tooltipPayload['title'],
                'image' => \WebEngine\Backend\Commerce\Domain\Market\MarketService::resolveItemImage($grp, $idx, $lvl),
                'image_asset' => ItemImageResolver::deploymentDefault()->asset($grp, $idx),
                'width' => $width,
                'height' => $height,
                'component_price' => $compPrice,
                'properties' => $itemVector,
                'quality' => (string)($tooltipPayload['rarity'] ?? 'excellent'),
                'details' => [
                    'quality' => (string)($tooltipPayload['rarity'] ?? 'excellent'),
                    'full_name' => is_array($tooltipPayload['title']) ? ($tooltipPayload['title']['text'] ?? $tooltipPayload['name']) : (string)$tooltipPayload['title'],
                ],
                'tooltip' => $tooltipPayload,
                'tooltip_html' => (string)($tooltipPayload['html'] ?? ''),
            ];
        }

        $pricingMode = strtoupper((string)($row['pricing_mode'] ?? 'FIXED'));
        $discountPercent = max(0, min(95, (int)($row['discount_percent'] ?? 0)));
        $fixedPrice = max(0, (int)($row['fixed_price'] ?? 0));

        if ($pricingMode === 'DYNAMIC_SUM' && $componentSum > 0) {
            $originalPrice = $componentSum;
            $finalPrice = max(1, (int)floor($componentSum * (100 - $discountPercent) / 100));
        } else {
            $originalPrice = $componentSum > $fixedPrice ? $componentSum : $fixedPrice;
            $finalPrice = $fixedPrice;
        }

        $stockLimit = isset($row['stock_limit']) && $row['stock_limit'] !== null ? (int)$row['stock_limit'] : null;
        $soldCount = (int)($row['sold_count'] ?? 0);
        $slug = (string)($row['slug'] ?? $row['code'] ?? ('pkg-' . $pkgId));

        return [
            'id' => $pkgId,
            'target_id' => (int)$row['target_id'],
            'slug' => $slug,
            'category_id' => isset($row['category_id']) && $row['category_id'] !== null ? (int)$row['category_id'] : null,
            'code' => (string)$row['code'],
            'name' => (string)$row['name'],
            'description' => isset($row['description']) && $row['description'] !== null ? (string)$row['description'] : null,
            'currency_code' => $currencyCode,
            'currency_name' => $currencyName,
            'pricing_mode' => $pricingMode,
            'original_price' => $originalPrice,
            'component_sum' => $componentSum,
            'discount_percent' => $discountPercent,
            'final_price' => $finalPrice,
            'class_mask' => (int)($row['class_mask'] ?? 0),
            'tier' => (int)($row['tier'] ?? 1),
            'item_count' => count($items),
            'total_grid_cells' => $totalGridCells,
            'stock' => [
                'limit' => $stockLimit,
                'sold' => $soldCount,
                'remaining' => $stockLimit !== null ? max(0, $stockLimit - $soldCount) : null,
                'in_stock' => $stockLimit === null || $soldCount < $stockLimit,
            ],
            'items' => $items,
        ];
    }
}
