<?php
if (!defined('access')) exit;

$esc = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$webshopBaseUrl = !empty($isPublicRoute) ? (__BASE_URL__ . 'webshop/') : (__BASE_URL__ . 'usercp/webshop/');
$tabUrl = static function (string $tab) use ($webshopBaseUrl): string {
    return $webshopBaseUrl . '?tab=' . rawurlencode($tab);
};

$webshopHero=\WebEngine\Backend\PublicSite\Presentation::instance()->heroCopy('webshop');
// A lookup that failed is not a vault. The page says so and lets the player
// know why; it does not invent a destination they may not own. A visitor who
// is not signed in yet has no vaults to choose from, and gets the generic
// label until they are.
$vaultLookupFailed = isset($vaultLookupFailed) && $vaultLookupFailed;
$vaults = $vaultSummary['vaults'] ?? ($vaultLookupFailed ? [] : [['vault_number' => 0, 'label' => $webshopHero['vault_fallback']]]);
$selectedVaultVal = isset($preferredVault) ? (string)$preferredVault : 'auto';
$categoriesFlat = $categoriesData['flat'] ?? [];
$currencyCodes = array_keys($activeCurrencies ?? []);

// The picture of every category, so a card can show the icon of its category.
$categoryIconResolver = class_exists('WebEngine\\Backend\\Commerce\\Domain\\Webshop\\CategoryIcon')
    ? 'WebEngine\\Backend\\Commerce\\Domain\\Webshop\\CategoryIcon'
    : null;
$categoryIcons = $categoryIconResolver !== null ? $categoryIconResolver::mapFor($categoriesFlat) : [];
$categoryIconFor = static function (array $item) use ($categoryIcons, $categoryIconResolver): string {
    $icon = $categoryIcons[(int)($item['category_id'] ?? 0)] ?? null;
    if (is_string($icon) && $icon !== '') return $icon;
    // An item of a category that is not published still shows the picture of its group.
    if ($categoryIconResolver !== null) return $categoryIconResolver::forGroup((int)($item['item_group'] ?? 0));
    return 'fa-solid fa-tag';
};
$cardImageResolver = \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::deploymentDefault();
$categorySvgFor = static function (array $item) use ($cardImageResolver): string {
    $group = (int)($item['item_group'] ?? -1);
    return $cardImageResolver->resolveCategory($group);
};
?>
<?php echo \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::scriptTag(); ?>
<div class="mu-market-wrapper" data-webshop-root data-api-base="<?php echo $esc(__BASE_URL__ . 'api/v1/webshop'); ?>" data-csrf="<?php echo $esc(csrf_token()); ?>" data-preferred-vault="<?php echo $esc($selectedVaultVal); ?>">
    <!-- Hero Header -->
    <header class="mu-market-hero">
        <div class="mu-market-hero-content">
            <span class="mu-market-badge"><i class="fa-solid fa-gem" aria-hidden="true"></i> <?php echo $esc($webshopHero['badge']); ?></span>
            <h2><i class="fa-solid fa-cart-shopping" aria-hidden="true"></i> <?php echo $esc($webshopHero['title']); ?></h2>
            <p><?php echo $esc($webshopHero['lead']); ?></p>
        </div>
        <div class="mu-market-hero-status">
            <?php if (empty($username)): ?>
                <div class="mu-status-box mu-status-ready">
                    <i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i>
                    <div>
                        <strong><?php echo $esc($webshopHero['visitor']); ?></strong>
                        <small><a href="<?php echo $esc(__BASE_URL__ . 'login'); ?>" style="color:#38bdf8;text-decoration:underline;">Log in</a> <?php echo $esc($webshopHero['visitor_hint']); ?></small>
                    </div>
                </div>
            <?php elseif (!empty($isOnline)): ?>
                <div class="mu-status-box mu-status-warning">
                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                    <div>
                        <strong><?php echo $esc($webshopHero['online']); ?></strong>
                        <small><?php echo $esc($webshopHero['online_hint']); ?></small>
                    </div>
                </div>
            <?php else: ?>
                <div class="mu-status-box mu-status-ready">
                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                    <div>
                        <strong><?php echo $esc($webshopHero['ready']); ?></strong>
                        <small><?php echo $esc($webshopHero['ready_hint']); ?></small>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </header>

    <!-- Dynamic Currency Wallet Bar -->
    <?php require __DIR__.'/webshop-wallet.php'; ?>
 
    <!-- Promotion Announcement Banner -->
    <?php if (!empty($webshopSettings['discount_announcement']) || (!empty($webshopSettings['global_discount_percent']) && (int)$webshopSettings['global_discount_percent'] > 0)): ?>
        <div class="mu-status-box mu-status-ready" style="margin-bottom:16px;border-left:4px solid #ec4899;background:rgba(236,72,153,0.12);display:flex;align-items:center;gap:12px;padding:12px 16px;border-radius:6px;">
            <i class="fa-solid fa-bullhorn" style="color:#ec4899;font-size:22px;" aria-hidden="true"></i>
            <div>
                <strong style="color:#f472b6;font-size:14px;">Storewide Promotion: <?php echo (int)($webshopSettings['global_discount_percent'] ?? 0); ?>% OFF Active</strong>
                <small style="display:block;color:#cbd5e1;font-size:12px;"><?php echo $esc($webshopSettings['discount_announcement'] ?: 'Discount automatically deducted at checkout across all items.'); ?></small>
            </div>
        </div>
    <?php endif; ?>

    <!-- Navigation Tabs -->
    <nav class="mu-market-tabs" aria-label="Webshop sections">
        <?php if (!isset($webshopSettings['enable_catalog']) || !empty($webshopSettings['enable_catalog'])): ?>
        <a class="mu-market-tab<?php echo $activeTab === 'catalog' ? ' active' : ''; ?>" href="<?php echo $esc($tabUrl('catalog')); ?>">
            <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
            <span>Item Catalog</span>
        </a>
        <?php endif; ?>
        <?php if (!isset($webshopSettings['enable_packages']) || !empty($webshopSettings['enable_packages'])): ?>
            <a class="mu-market-tab<?php echo $activeTab === 'packages' ? ' active' : ''; ?>" href="<?php echo $esc($tabUrl('packages')); ?>">
                <i class="fa-solid fa-cubes" aria-hidden="true"></i>
                <span>Equipment Sets &amp; Bundles</span>
            </a>
        <?php endif; ?>
        <?php if (!isset($webshopSettings['enable_custom_maker']) || !empty($webshopSettings['enable_custom_maker'])): ?>
            <a class="mu-market-tab<?php echo $activeTab === 'custom' ? ' active' : ''; ?>" href="<?php echo $esc($tabUrl('custom')); ?>">
                <i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i>
                <span>Custom Item Maker</span>
            </a>
        <?php endif; ?>
        <a class="mu-market-tab<?php echo $activeTab === 'orders' ? ' active' : ''; ?>" href="<?php echo $esc($tabUrl('orders')); ?>">
            <i class="fa-solid fa-receipt" aria-hidden="true"></i>
            <span>Order History</span>
        </a>
    </nav>

    <!-- TAB 1: ITEM CATALOG -->
    <?php if ($activeTab === 'catalog'): ?>
        <section class="mu-market-section" id="webshop-catalog">
            <form method="get" action="<?php echo $esc($webshopBaseUrl); ?>" class="mu-market-search-engine">
                <input type="hidden" name="tab" value="catalog">
                <input type="hidden" name="catalog_page" value="1">
                <div class="mu-search-row mu-search-primary" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;">
                    <div class="mu-search-field">
                        <label for="wsKeyword">Search Item</label>
                        <input type="text" id="wsKeyword" name="q" class="form-control" value="<?php echo $esc($_GET['q'] ?? ''); ?>" placeholder="Bone Blade, Bless, Wing...">
                    </div>
                    <div class="mu-search-field">
                        <label for="wsCategory">Category</label>
                        <select id="wsCategory" name="category_id" class="form-control">
                            <option value="">All Categories</option>
                            <?php foreach ($categoriesFlat as $cat): ?>
                                <option value="<?php echo (int)$cat['id']; ?>" <?php echo (isset($_GET['category_id']) && $_GET['category_id'] !== '' && (int)$_GET['category_id'] === (int)$cat['id']) ? 'selected' : ''; ?>>
                                    <?php echo $esc(($cat['parent_id'] !== null ? '— ' : '') . $cat['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mu-search-field">
                        <label for="wsCurrency">Currency</label>
                        <select id="wsCurrency" name="currency" class="form-control">
                            <option value="">All Currencies</option>
                            <?php foreach ($activeCurrencies as $cCode => $cDef): ?>
                                <option value="<?php echo $esc($cCode); ?>" <?php echo (isset($_GET['currency']) && strtoupper((string)$_GET['currency']) === $cCode) ? 'selected' : ''; ?>>
                                    <?php echo $esc($cDef['name'] ?? $cCode); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mu-search-field">
                        <label for="wsSort">Sort By</label>
                        <select id="wsSort" name="sort" class="form-control">
                            <option value="popular" <?php echo (($_GET['sort'] ?? '') === 'popular') ? 'selected' : ''; ?>>Popularity</option>
                            <option value="price_asc" <?php echo (($_GET['sort'] ?? '') === 'price_asc') ? 'selected' : ''; ?>>Price: Low to High</option>
                            <option value="price_desc" <?php echo (($_GET['sort'] ?? '') === 'price_desc') ? 'selected' : ''; ?>>Price: High to Low</option>
                            <option value="newest" <?php echo (($_GET['sort'] ?? '') === 'newest') ? 'selected' : ''; ?>>Newest Releases</option>
                        </select>
                    </div>
                    <div class="mu-search-field" style="display:flex;align-items:flex-end;gap:8px;">
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter" aria-hidden="true"></i> Filter</button>
                        <a href="<?php echo $esc($tabUrl('catalog')); ?>" class="btn btn-default">Reset</a>
                    </div>
                </div>
            </form>

            <?php if (empty($catalogData['items'])): ?>
                <div class="mu-empty-state">
                    <i class="fa-solid fa-box-open" aria-hidden="true"></i>
                    <h4>No Webshop items match your filters</h4>
                    <p>Try resetting your search filters or use the Custom Item Maker.</p>
                </div>
            <?php else: ?>
                <div class="mu-market-grid">
                    <?php foreach ($catalogData['items'] as $wsItem):
                        $details = $wsItem['details'] ?? [];
                        $quality = $wsItem['quality'] ?? ($details['quality'] ?? 'normal');
                        $itemTitle = (string)($wsItem['title'] ?? $wsItem['name'] ?? 'Item');
                        $categorySvg = $categorySvgFor($wsItem);
                        $cardAsset = $cardImageResolver->asset((int)($wsItem['item_group']??-1), (int)($wsItem['item_index']??-1), (string)($wsItem['image']??''));
                        $cardImage = $cardAsset['url'];
                    ?>
                        <article class="mu-market-card quality-border-<?php echo $esc($quality); ?>">
                            <div class="mu-card-header ws-catalog-card-header">
                                <span class="mu-card-category-icon" title="<?php echo $esc($wsItem['category_name'] ?? 'Category'); ?>">
                                    <img src="<?php echo $esc($categorySvg); ?>" alt="" width="28" height="28" aria-hidden="true"<?php echo \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::attributes(['placeholder_url'=>$cardImageResolver->resolveCategory(-1)]); ?>>
                                </span>
                                <h4 class="mu-card-title quality-<?php echo $esc($quality); ?>" title="<?php echo $esc($itemTitle); ?>">
                                    <?php echo $esc($itemTitle); ?>
                                </h4>
                                <span class="mu-card-dims"><?php echo (int)($wsItem['width'] ?? 1); ?>&times;<?php echo (int)($wsItem['height'] ?? 1); ?></span>
                            </div>
                            <div class="mu-card-body">
                                <div class="mu-card-visual" data-mu-tooltip>
                                    <img src="<?php echo $esc($cardImage); ?>" alt="<?php echo $esc($itemTitle); ?>" class="mu-item-img" loading="lazy"<?php echo \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::attributes(['category_url'=>$categorySvg,'placeholder_url'=>$cardImageResolver->resolveCategory(-1)]); ?>>
                                    <?php echo $wsItem['tooltip_html'] ?? ''; ?>
                                </div>
                            </div>
                            <div class="mu-card-footer ws-catalog-card-footer">
                                <div class="ws-catalog-price-container">
                                    <div class="ws-catalog-price-header">
                                        <span class="ws-price-badge"><i class="fa-solid fa-coins" aria-hidden="true"></i> Current Price</span>
                                    </div>
                                    <div class="ws-catalog-price-val">
                                        <span class="ws-price-amount"><?php echo number_format((int)($wsItem['calculated_price'] ?? $wsItem['current_price'] ?? $wsItem['base_price'])); ?></span>
                                        <span class="ws-price-currency"><?php echo $esc($wsItem['currency_code']); ?></span>
                                    </div>
                                </div>
                                <button type="button" class="btn btn-primary btn-block ws-open-modal-btn ws-checkout-btn"
                                            data-item-id="<?php echo (int)$wsItem['id']; ?>"
                                            data-group="<?php echo (int)$wsItem['item_group']; ?>"
                                            data-index="<?php echo (int)$wsItem['item_index']; ?>"
                                            data-title="<?php echo $esc($itemTitle); ?>"
                                            data-currency="<?php echo $esc($wsItem['currency_code']); ?>"
                                            data-base-price="<?php echo (int)$wsItem['base_price']; ?>"
                                            data-calculated-price="<?php echo (int)($wsItem['calculated_price'] ?? $wsItem['current_price'] ?? $wsItem['base_price']); ?>"
                                            data-min-level="<?php echo (int)($wsItem['limits']['min_level'] ?? 0); ?>"
                                            data-sale-level="<?php echo (int)($wsItem['sale_options']['level'] ?? $wsItem['limits']['min_level'] ?? 0); ?>"
                                            data-sale-excellent="<?php echo (int)($wsItem['sale_options']['excellent'] ?? 0); ?>"
                                data-stack-sizes="<?php echo $esc(json_encode(!empty($wsItem['limits']['is_stackable']) ? ($wsItem['limits']['stack_sizes'] ?? [1]) : [1])); ?>"
                                data-sale-stack="<?php echo (int)($wsItem['sale_options']['stack_size'] ?? 1); ?>"
                                            data-max-level="<?php echo (int)($wsItem['limits']['max_level'] ?? 15); ?>"
                                            data-max-add="<?php echo (int)($wsItem['limits']['max_additional'] ?? 7); ?>"
                                            data-allow-skill="<?php echo !empty($wsItem['limits']['allow_skill']) ? '1' : '0'; ?>"
                                            data-allow-luck="<?php echo !empty($wsItem['limits']['allow_luck']) ? '1' : '0'; ?>"
                                            data-max-exc="<?php echo (int)($wsItem['limits']['max_exc_options'] ?? 6); ?>"
                                            data-exc-mask="<?php echo (int)($wsItem['limits']['allowed_exc_mask'] ?? 63); ?>"
                                            data-allow-ancient="<?php echo !empty($wsItem['limits']['allow_ancient']) ? '1' : '0'; ?>"
                                            data-allow-harmony="<?php echo !empty($wsItem['limits']['allow_harmony']) ? '1' : '0'; ?>"
                                            data-allow-380="<?php echo !empty($wsItem['limits']['allow_option380']) ? '1' : '0'; ?>"
                                            data-max-sockets="<?php echo (int)($wsItem['limits']['max_sockets'] ?? 0); ?>"
                                            style="font-weight:700;display:flex;align-items:center;justify-content:center;"
                                            aria-label="Checkout <?php echo $esc($itemTitle); ?>"
                                            title="Configure the options of the item and check out">
                                        <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i>
                                    </button>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <?php
                $pagTotalPages = (int)($catalogData['pagination']['total_pages'] ?? $catalogData['total_pages'] ?? 1);
                $pagCurrentPage = (int)($catalogData['pagination']['page'] ?? $catalogData['page'] ?? 1);
                $pagTotalItems = (int)($catalogData['pagination']['total'] ?? $catalogData['total'] ?? 0);
                $pagPerPage = (int)($catalogData['pagination']['per_page'] ?? $catalogData['per_page'] ?? 24);
                $pagStartItem = $pagTotalItems > 0 ? (($pagCurrentPage - 1) * $pagPerPage) + 1 : 0;
                $pagEndItem = min($pagTotalItems, $pagCurrentPage * $pagPerPage);

                $pageUrl = static function (int $p) use ($webshopBaseUrl): string {
                    $params = $_GET;
                    unset($params['page'], $params['subpage']);
                    $params['tab'] = 'catalog';
                    $params['catalog_page'] = $p;
                    return $webshopBaseUrl . '?' . http_build_query($params);
                };
                ?>
                <?php if ($pagTotalPages > 1): ?>
                    <div class="mu-page-info-bar">
                        Showing <strong><?php echo $pagStartItem; ?>–<?php echo $pagEndItem; ?></strong> of <strong><?php echo $pagTotalItems; ?></strong> items (Page <strong><?php echo $pagCurrentPage; ?></strong> of <strong><?php echo $pagTotalPages; ?></strong>)
                    </div>
                    <nav class="mu-market-pagination" aria-label="Catalog pages">
                        <?php if ($pagCurrentPage > 1): ?>
                            <a href="<?php echo $esc($pageUrl($pagCurrentPage - 1)); ?>" class="mu-page-btn mu-page-prev" aria-label="Previous page">
                                <i class="fa-solid fa-chevron-left" aria-hidden="true"></i> Prev
                            </a>
                        <?php endif; ?>

                        <div class="mu-pagination-numbers">
                            <?php
                            $pagesToShow = [];
                            if ($pagTotalPages <= 7) {
                                for ($i = 1; $i <= $pagTotalPages; $i++) {
                                    $pagesToShow[] = $i;
                                }
                            } else {
                                if ($pagCurrentPage <= 4) {
                                    for ($i = 1; $i <= 5; $i++) {
                                        $pagesToShow[] = $i;
                                    }
                                    $pagesToShow[] = $pagTotalPages;
                                } elseif ($pagCurrentPage >= $pagTotalPages - 3) {
                                    $pagesToShow[] = 1;
                                    for ($i = $pagTotalPages - 4; $i <= $pagTotalPages; $i++) {
                                        $pagesToShow[] = $i;
                                    }
                                } else {
                                    $pagesToShow[] = 1;
                                    for ($i = $pagCurrentPage - 2; $i <= $pagCurrentPage + 2; $i++) {
                                        $pagesToShow[] = $i;
                                    }
                                    $pagesToShow[] = $pagTotalPages;
                                }
                            }

                            $lastP = 0;
                            foreach ($pagesToShow as $p):
                                if ($lastP > 0 && $p - $lastP > 1):
                            ?>
                                <span class="mu-page-dots">&hellip;</span>
                            <?php
                                endif;
                            ?>
                                <a href="<?php echo $esc($pageUrl($p)); ?>" class="mu-page-btn<?php echo $p === $pagCurrentPage ? ' active' : ''; ?>"<?php echo $p === $pagCurrentPage ? ' aria-current="page"' : ''; ?>>
                                    <?php echo $p; ?>
                                </a>
                            <?php
                                $lastP = $p;
                            endforeach;
                            ?>
                        </div>

                        <?php if ($pagCurrentPage < $pagTotalPages): ?>
                            <a href="<?php echo $esc($pageUrl($pagCurrentPage + 1)); ?>" class="mu-page-btn mu-page-next" aria-label="Next page">
                                Next <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                            </a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>

    <!-- TAB 2: EQUIPMENT SETS & PACKAGES -->
    <?php elseif ($activeTab === 'packages'): ?>
        <section class="mu-market-section" id="webshop-packages">
            <?php if (empty($packagesList)): ?>
                <div class="mu-empty-state">
                    <i class="fa-solid fa-cubes" aria-hidden="true"></i>
                    <h4>No equipment bundles available</h4>
                </div>
            <?php else: ?>
                <div class="mu-market-grid ws-package-modules">
                    <?php foreach ($packagesList as $pkg): ?>
                        <article class="ws-package-card ws-package-module" data-ws-package>
                            <div class="mu-card-header">
                                <span class="mu-card-category" style="display:flex;align-items:center;gap:6px;font-size:12px;font-weight:700;color:#38bdf8;">
                                    <i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i> <?php echo (int)$pkg['item_count']; ?>-Piece Equipment Set
                                </span>
                                <?php if ((int)($pkg['discount_percent'] ?? 0) > 0): ?>
                                    <span class="badge badge-success" style="font-size:11px;padding:4px 8px;font-weight:700;">-<?php echo (int)$pkg['discount_percent']; ?>% Bundle Saving</span>
                                <?php endif; ?>
                            </div>
                            <div class="mu-card-body" style="padding-top:10px;">
                                <h4 class="mu-card-title quality-excellent" style="font-size:1.15rem;margin:0 0 6px 0;"><?php echo $esc($pkg['title']); ?></h4>
                                <?php if (!empty($pkg['description'])): ?>
                                    <p class="text-muted" style="font-size:12px;margin-bottom:12px;line-height:1.4;"><?php echo $esc($pkg['description']); ?></p>
                                <?php endif; ?>

                                <!-- Each module keeps its own item navigation and checkout. -->
                                <div class="ws-package-viewer">
                                <div class="ws-package-slides">
                                    <?php $packageItemNumber = 0; foreach ($pkg['items'] ?? [] as $pItem):
                                        ++$packageItemNumber;
                                        $pItemName = $pItem['details']['full_name'] ?? $pItem['name'];
                                        $pLvl = (int)($pItem['level'] ?? 0);
                                        $pExc = !empty($pItem['excellent']);
                                        $pAnc = !empty($pItem['ancient']);
                                        $qClass = $pAnc ? 'quality-border-ancient' : ($pExc ? 'quality-border-excellent' : '');
                                        $nameColorClass = $pAnc ? 'quality-ancient' : ($pExc ? 'quality-excellent' : '');
                                        $packageCategorySvg = $categorySvgFor(['item_group' => $pItem['group'] ?? $pItem['item_group'] ?? $pItem['details']['group'] ?? -1]);
                                        $packageAsset = $cardImageResolver->asset((int)($pItem['group']??$pItem['item_group']??$pItem['details']['group']??-1), (int)($pItem['index']??$pItem['item_index']??$pItem['details']['index']??-1), (string)($pItem['image']??''));
                                        $packageImage = $packageAsset['url'];
                                    ?>
                                        <div class="ws-bundle-item-tile <?php echo $qClass; ?> mu-card-tooltip-trigger mu-table-item-cell" data-ws-package-slide <?php echo $packageItemNumber > 1 ? 'hidden' : ''; ?> tabindex="0" aria-label="<?php echo $esc($pItemName); ?>">
                                            <div class="ws-bundle-item-meta">
                                                <span class="ws-bundle-dim-badge"><?php echo (int)$pItem['width']; ?>&times;<?php echo (int)$pItem['height']; ?></span>
                                                <?php if ($pLvl > 0): ?>
                                                    <span class="ws-bundle-level-badge">+<?php echo $pLvl; ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="ws-bundle-item-thumb-box">
                                                <img src="<?php echo $esc($packageImage); ?>" alt="" class="ws-bundle-item-thumb" loading="lazy"<?php echo \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::attributes(['category_url'=>$packageCategorySvg,'placeholder_url'=>$cardImageResolver->resolveCategory(-1)]); ?>>
                                            </div>
                                            <span class="ws-bundle-item-name <?php echo $nameColorClass; ?>" title="<?php echo $esc($pItemName); ?>">
                                                <?php echo $esc($pItemName); ?>
                                            </span>
                                            <?php echo $pItem['tooltip_html'] ?? ''; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="ws-package-navigation" aria-label="Package items">
                                    <button type="button" class="ws-package-step" data-ws-package-step="-1" aria-label="Previous item" <?php echo $packageItemNumber < 2 ? 'disabled' : ''; ?>>&#8592;</button>
                                    <span data-ws-package-counter aria-live="polite" aria-atomic="true">Item <?php echo $packageItemNumber > 0 ? '1' : '0'; ?> of <?php echo $packageItemNumber; ?></span>
                                    <button type="button" class="ws-package-step" data-ws-package-step="1" aria-label="Next item" <?php echo $packageItemNumber < 2 ? 'disabled' : ''; ?>>&#8594;</button>
                                </div>
                                </div>
                            </div>
                            <div class="mu-card-footer ws-package-footer">
                                <form class="ws-package-checkout" method="post" action="<?php echo $esc($tabUrl('packages')); ?>">
                                    <div class="ws-package-price" aria-label="Package price">
                                        <?php if ((int)($pkg['discount_percent'] ?? 0) > 0 && (int)($pkg['original_price'] ?? 0) > (int)$pkg['final_price']): ?>
                                            <small class="ws-package-old-price">
                                                <?php echo number_format((int)$pkg['original_price']) . ' ' . $esc($pkg['currency_code']); ?>
                                            </small>
                                        <?php endif; ?>
                                        <strong class="mu-price-highlight">
                                            <?php echo number_format((int)$pkg['final_price']) . ' ' . $esc($pkg['currency_code']); ?>
                                        </strong>
                                    </div>
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="webshop_action" value="buy_package">
                                    <input type="hidden" name="package_id" value="<?php echo (int)$pkg['id']; ?>">
                                    <input type="hidden" name="currency_code" value="<?php echo $esc($pkg['currency_code']); ?>">
                                    <input type="hidden" name="return_tab" value="packages">
                                    <?php /*
                                        This form is rendered for one bundle, so a
                                        key minted here describes that bundle. A
                                        second submission of the same form is a
                                        retry and replays the first order.
                                    */ ?>
                                    <input type="hidden" name="idempotency_key" value="<?php echo $esc($webshopApplication->newIdempotencyKey()); ?>">
                                    <div class="ws-package-delivery">
                                        <select name="vault_number" class="ws-select-control" aria-label="Delivery destination vault" title="Delivery destination vault">
                                            <option value="auto"<?php echo $selectedVaultVal === 'auto' ? ' selected' : ''; ?>>Auto vault</option>
                                            <?php foreach ($vaults as $vInfo):
                                                $vIdx = (int)($vInfo['vault_number'] ?? 0);
                                            ?>
                                                <option value="<?php echo $vIdx; ?>"<?php echo $selectedVaultVal === (string)$vIdx ? ' selected' : ''; ?>>Vault #<?php echo $vIdx; ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <?php if (empty($username)): ?>
                                        <a href="<?php echo $esc(__BASE_URL__ . 'login'); ?>" class="btn btn-primary ws-package-buy" aria-label="Log in to buy this package">
                                            <i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i> Login
                                        </a>
                                    <?php else: ?>
                                        <button type="submit" class="btn btn-primary ws-package-buy" aria-label="Purchase <?php echo $esc($pkg['title']); ?>" <?php echo !empty($isOnline) ? 'disabled' : ''; ?>>
                                            <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i> Buy
                                        </button>
                                    <?php endif; ?>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

    <!-- TAB 3: CUSTOM ITEM MAKER -->
    <?php elseif ($activeTab === 'custom'): ?>
        <section class="mu-market-section" id="webshop-custom-maker">
            <div class="mu-sell-layout">
                <!-- Left: Custom Item Builder Form -->
                <div class="mu-listing-form-container">
                    <div class="mu-listing-panel">
                        <h4><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i> Dynamic Custom Item Maker</h4>
                        <form id="wsCustomBuilderForm" method="post" action="<?php echo $esc($tabUrl('custom')); ?>">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="webshop_action" value="buy_custom">
                            <input type="hidden" name="return_tab" value="custom">
                            <input type="hidden" name="item_id" id="wsCustomItemId" value="<?php echo (int)($_GET['item_id'] ?? 0); ?>">
                            <?php /*
                                The maker is reused for every option set, so the
                                key has to follow the intent the player builds
                                rather than the render. It starts at the key of
                                this render for a submission without JavaScript,
                                and the page script replaces it whenever the
                                player changes what they are buying.
                            */ ?>
                            <input type="hidden" name="idempotency_key" id="wsCustomIdempotencyKey" value="<?php echo $esc($webshopApplication->newIdempotencyKey()); ?>">

                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px;">
                                <div>
                                    <label for="wsCustomGroup" class="ws-form-label"><i class="fa-solid fa-layer-group" style="color:#38bdf8;"></i> Item Section (0–15)</label>
                                    <select id="wsCustomGroup" name="group" class="ws-select-control" data-ws-custom-input>
                                        <?php foreach ($itemGroups as $gId => $gName): ?>
                                            <option value="<?php echo (int)$gId; ?>" <?php echo ((int)($_GET['group'] ?? 0) === (int)$gId) ? 'selected' : ''; ?>>
                                                <?php echo (int)$gId . ' - ' . $esc($gName); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label for="wsCustomIndex" class="ws-form-label"><i class="fa-solid fa-hashtag" style="color:#a855f7;"></i> Item Index</label>
                                    <input type="number" id="wsCustomIndex" name="index" class="ws-form-control" min="0" max="511" value="<?php echo (int)($_GET['index'] ?? 22); ?>" data-ws-custom-input>
                                </div>
                            </div>

                            <?php
                            $makerMaxLvl = isset($webshopSettings['maker_max_level']) ? (int)$webshopSettings['maker_max_level'] : 15;
                            $makerMaxAdd = isset($webshopSettings['maker_max_additional']) ? (int)$webshopSettings['maker_max_additional'] : 28;
                            $makerAllowSkill = !isset($webshopSettings['maker_allow_skill']) || !empty($webshopSettings['maker_allow_skill']);
                            $makerAllowLuck = !isset($webshopSettings['maker_allow_luck']) || !empty($webshopSettings['maker_allow_luck']);
                            $makerAllow380 = !isset($webshopSettings['maker_allow_option380']) || !empty($webshopSettings['maker_allow_option380']);
                            $makerAllowAnc = !isset($webshopSettings['maker_allow_ancient']) || !empty($webshopSettings['maker_allow_ancient']);
                            $makerAllowHarm = !isset($webshopSettings['maker_allow_harmony']) || !empty($webshopSettings['maker_allow_harmony']);
                            $makerMaxExc = isset($webshopSettings['maker_max_exc']) ? (int)$webshopSettings['maker_max_exc'] : 6;
                            $makerMaxSock = isset($webshopSettings['maker_max_sockets']) ? (int)$webshopSettings['maker_max_sockets'] : 5;
                            ?>

                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px;">
                                <div>
                                    <label for="wsCustomLevel" class="ws-form-label"><i class="fa-solid fa-arrow-up-right-dots" style="color:#38bdf8;"></i> Item Level (+0 to +<?php echo $makerMaxLvl; ?>)</label>
                                    <select id="wsCustomLevel" name="level" class="ws-select-control" data-ws-custom-input>
                                        <?php for ($lvl = 0; $lvl <= $makerMaxLvl; $lvl++): ?>
                                            <option value="<?php echo $lvl; ?>" <?php echo ($lvl === min(13, $makerMaxLvl)) ? 'selected' : ''; ?>>+<?php echo $lvl; ?></option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                                <div>
                                    <label for="wsCustomOption" class="ws-form-label"><i class="fa-solid fa-wand-magic-sparkles" style="color:#a855f7;"></i> Additional Option (+0 to +<?php echo $makerMaxAdd; ?>)</label>
                                    <select id="wsCustomOption" name="option" class="ws-select-control" data-ws-custom-input>
                                        <?php for ($addOpt = 0; $addOpt <= $makerMaxAdd; $addOpt += 4): ?>
                                            <option value="<?php echo $addOpt; ?>" <?php echo ($addOpt === min(16, $makerMaxAdd)) ? 'selected' : ''; ?>>+<?php echo $addOpt; ?></option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                            </div>

                            <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px;">
                                <?php if ($makerAllowSkill): ?>
                                    <label class="ws-toggle-pill"><input type="checkbox" name="skill" value="1" checked data-ws-custom-input> <i class="fa-solid fa-bolt" style="color:#eab308;"></i> Weapon Skill</label>
                                <?php endif; ?>
                                <?php if ($makerAllowLuck): ?>
                                    <label class="ws-toggle-pill"><input type="checkbox" name="luck" value="1" checked data-ws-custom-input> <i class="fa-solid fa-clover" style="color:#22c55e;"></i> Luck (+25% Jewel / +5% Crit)</label>
                                <?php endif; ?>
                                <?php if ($makerAllow380): ?>
                                    <label class="ws-toggle-pill"><input type="checkbox" name="option380" value="1" data-ws-custom-input> <i class="fa-solid fa-shield-virus" style="color:#ec4899;"></i> 380 PvP Refinery</label>
                                <?php endif; ?>
                            </div>

                            <?php if ($makerMaxExc > 0): ?>
                            <div style="margin-bottom:14px;">
                                <label class="ws-form-label" style="color:#22c55e;margin-bottom:6px;"><i class="fa-solid fa-star"></i> Excellent Options (Max: <?php echo $makerMaxExc; ?>)</label>
                                <div class="ws-exc-grid">
                                    <label class="ws-exc-card"><input type="checkbox" name="exc_bits[]" value="1" checked data-ws-custom-input> <span>Opt 1: Mana Rec / Zen +40%</span></label>
                                    <label class="ws-exc-card"><input type="checkbox" name="exc_bits[]" value="2" checked data-ws-custom-input> <span>Opt 2: Life Rec / Def Rate +10%</span></label>
                                    <label class="ws-exc-card"><input type="checkbox" name="exc_bits[]" value="4" <?php echo $makerMaxExc >= 3 ? 'checked' : ''; ?> data-ws-custom-input> <span>Opt 3: Speed +7 / Reflect +5%</span></label>
                                    <label class="ws-exc-card"><input type="checkbox" name="exc_bits[]" value="8" data-ws-custom-input> <span>Opt 4: Dmg +2% / Dec +4%</span></label>
                                    <label class="ws-exc-card"><input type="checkbox" name="exc_bits[]" value="16" data-ws-custom-input> <span>Opt 5: Dmg Lvl/20 / Mana +4%</span></label>
                                    <label class="ws-exc-card"><input type="checkbox" name="exc_bits[]" value="32" data-ws-custom-input> <span>Opt 6: Exc Dmg 10% / HP +4%</span></label>
                                </div>
                            </div>
                            <?php endif; ?>

                            <div style="display:grid;grid-template-columns:<?php echo $makerAllowHarm ? 'repeat(auto-fit,minmax(140px,1fr))' : '1fr'; ?>;gap:12px;margin-bottom:14px;">
                                <?php if ($makerAllowAnc): ?>
                                <div>
                                    <label for="wsCustomAncient" class="ws-form-label"><i class="fa-solid fa-shield-halved" style="color:#06b6d4;"></i> Ancient Type</label>
                                    <select id="wsCustomAncient" name="ancient" class="ws-select-control" data-ws-custom-input>
                                        <?php foreach (\WebEngine\Backend\Commerce\Domain\Items\AncientType::choices() as $wsAncientValue => $wsAncientLabel): ?>
                                        <option value="<?php echo (int)$wsAncientValue; ?>"><?php echo $esc($wsAncientLabel); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <?php endif; ?>
                                <?php if ($makerAllowHarm): ?>
                                <div>
                                    <label for="wsHarmonyType" class="ws-form-label"><i class="fa-solid fa-gem" style="color:#facc15;"></i> Harmony Type</label>
                                    <input type="number" id="wsHarmonyType" name="harmony_type" class="ws-form-control" min="0" max="15" value="0" data-ws-custom-input>
                                </div>
                                <div>
                                    <label for="wsHarmonyLevel" class="ws-form-label"><i class="fa-solid fa-arrow-up-wide-short" style="color:#facc15;"></i> Harmony Level</label>
                                    <input type="number" id="wsHarmonyLevel" name="harmony_level" class="ws-form-control" min="0" max="13" value="0" data-ws-custom-input>
                                </div>
                                <?php endif; ?>
                            </div>

                            <?php if ($makerMaxSock > 0): ?>
                            <div style="margin-bottom:14px;">
                                <label for="wsCustomSockets" class="ws-form-label"><i class="fa-solid fa-circle-nodes" style="color:#38bdf8;"></i> Socket Slots (0 to <?php echo $makerMaxSock; ?>)</label>
                                <select id="wsCustomSockets" name="sockets" class="ws-select-control" data-ws-custom-input>
                                    <option value="0">No Sockets</option>
                                    <?php for ($s = 1; $s <= $makerMaxSock; $s++): ?>
                                        <option value="<?php echo $s; ?>"><?php echo $s; ?> Socket Slots</option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <?php endif; ?>

                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px;">
                                <div>
                                    <label for="wsCustomCurrency" class="ws-form-label"><i class="fa-solid fa-coins" style="color:#eab308;"></i> Payment Currency</label>
                                    <select id="wsCustomCurrency" name="currency_code" class="ws-select-control" data-ws-custom-input>
                                        <?php foreach ($activeCurrencies as $cCode => $cDef): ?>
                                            <?php if (!empty($webshopSettings['maker_currency_code']) && $cCode !== $webshopSettings['maker_currency_code']) continue; ?>
                                            <option value="<?php echo $esc($cCode); ?>"><?php echo $esc($cDef['name'] ?? $cCode); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label for="wsCustomVault" class="ws-form-label"><i class="fa-solid fa-vault" style="color:#f97316;"></i> Destination Vault</label>
                                    <select id="wsCustomVault" name="vault_number" class="ws-select-control">
                                        <option value="auto"<?php echo $selectedVaultVal === 'auto' ? ' selected' : ''; ?>>Auto-Resolve Free Vault</option>
                                        <?php foreach ($vaults as $vInfo):
                                            $vIdx = (int)($vInfo['vault_number'] ?? 0);
                                        ?>
                                            <option value="<?php echo $vIdx; ?>"<?php echo $selectedVaultVal === (string)$vIdx ? ' selected' : ''; ?>>Deliver to Vault #<?php echo $vIdx; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <?php if (empty($username)): ?>
                                <a href="<?php echo $esc(__BASE_URL__ . 'login'); ?>" class="btn btn-primary btn-block" style="padding:10px 14px;font-weight:700;">
                                    <i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i> Login to Forge &amp; Deliver
                                </a>
                            <?php else: ?>
                                <button type="submit" id="wsCustomBuyBtn" class="btn btn-primary btn-block" style="padding:10px 14px;font-weight:700;" disabled<?php echo !empty($isOnline) ? ' data-online-locked="1"' : ''; ?>>
                                    <i class="fa-solid fa-hammer" aria-hidden="true"></i> Forge &amp; Deliver Custom Item
                                </button>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>

                <!-- Right: Live MU Online Tooltip & Dynamic Price Breakdown -->
                <div class="mu-warehouse-container" style="background:#020617;border:1px solid #1e293b;border-radius:10px;padding:18px;">
                    <div class="mu-warehouse-header" style="margin-bottom:14px;border-bottom:1px solid #1e293b;padding-bottom:10px;">
                        <h4 style="margin:0;font-size:12px;text-transform:uppercase;color:#38bdf8;letter-spacing:0.06em;display:flex;align-items:center;gap:8px;">
                            <i class="fa-solid fa-eye" aria-hidden="true"></i> Live MU Tooltip &amp; Dynamic Pricing
                        </h4>
                    </div>
                    <div id="wsLiveTooltipContainer" class="ws-inline-tooltip" style="min-height:220px;padding:16px;background:rgba(15,23,42,0.4);border-radius:8px;border:1px dashed #334155;margin-bottom:16px;display:flex;align-items:center;justify-content:center;">
                        <?php echo $customPreview['tooltip_html'] ?? ($customPreview['html'] ?? ($customPreview['tooltip']['html'] ?? '<p class="text-muted" style="margin:0;font-size:12px;">Adjust options on the left to preview the item.</p>')); ?>
                    </div>
                    <div class="mu-payout-box" id="wsLivePriceBox" style="background:rgba(15,23,42,0.7);border:1px solid #1e293b;border-radius:8px;padding:12px;">
                        <div class="mu-payout-row" style="display:flex;justify-content:space-between;margin-bottom:6px;">
                            <span style="font-size:12px;color:#94a3b8;font-weight:600;">Validation Status:</span>
                            <strong id="wsLiveValidStatus" style="font-size:11px;color:#22c55e;"><?php echo !empty($customPreview['valid']) ? 'Valid Configuration' : 'Check Options'; ?></strong>
                        </div>
                        <div class="mu-payout-row mu-payout-total" style="display:flex;justify-content:space-between;align-items:baseline;">
                            <span style="font-size:13px;font-weight:700;color:#f8fafc;">Calculated Total Price:</span>
                            <strong id="wsLiveTotalPrice" class="mu-price-highlight" style="font-size:1.35rem;font-weight:800;color:#facc15;">
                                <?php echo number_format((int)($customPreview['pricing']['total_price'] ?? 0)) . ' ' . $esc($customPreview['pricing']['currency_code'] ?? ($currencyCodes[0] ?? '')); ?>
                            </strong>
                        </div>
                    </div>
                </div>
            </div>
        </section>

    <!-- TAB 4: ORDER HISTORY -->
    <?php elseif ($activeTab === 'orders'): ?>
        <section class="mu-market-section" id="webshop-orders">
            <div class="mu-history-card">
                <h3><i class="fa-solid fa-receipt" aria-hidden="true"></i> Your Webshop Orders (<?php echo count($ordersList); ?>)</h3>
                <?php if (empty($ordersList)): ?>
                    <p class="mu-history-empty">You have not placed any Webshop orders yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table mu-market-table">
                            <thead>
                                <tr>
                                    <th>Order #</th>
                                    <th>Type</th>
                                    <th>Total Paid</th>
                                    <th>Target Vault</th>
                                    <th>Allocated Slots</th>
                                    <th>Status</th>
                                    <th>Date (UTC)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($ordersList as $ord): ?>
                                    <tr>
                                        <td><strong>#<?php echo (int)$ord['id']; ?></strong></td>
                                        <td><span class="badge badge-secondary"><?php echo $esc(strtoupper((string)$ord['order_type'])); ?></span></td>
                                        <td class="mu-price-highlight"><strong><?php echo number_format((int)$ord['total_price']) . ' ' . $esc($ord['currency_code']); ?></strong></td>
                                        <td>Vault #<?php echo (int)$ord['vault_number']; ?></td>
                                        <td><code><?php echo $esc(implode(', ', $ord['slots_allocated'] ?? [])); ?></code></td>
                                        <td><span class="badge badge-success"><?php echo $esc($ord['status']); ?></span></td>
                                        <td><?php echo $esc($ord['created_at']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
</div>

<!-- Interactive Item Configuration & Purchase Modal -->
<div id="wsConfigModal" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(2,6,23,0.85);backdrop-filter:blur(6px);z-index:99999;align-items:center;justify-content:center;padding:16px;overflow-y:auto;">
    <div style="background:#0f172a;border:1px solid #334155;border-radius:12px;max-width:940px;width:100%;box-shadow:0 25px 50px -12px rgba(0,0,0,0.8);color:#e2e8f0;overflow:hidden;margin:auto;">
        <div style="display:flex;justify-content:space-between;align-items:center;padding:16px 22px;border-bottom:1px solid #1e293b;background:#1e293b;">
            <h3 style="margin:0;font-size:1.15rem;display:flex;align-items:center;gap:10px;color:#f8fafc;">
                <i class="fa-solid fa-cart-shopping" style="color:#38bdf8;" aria-hidden="true"></i>
                Checkout: <span id="wsModalItemTitle" style="color:#38bdf8;font-weight:700;">Item</span>
            </h3>
            <button type="button" id="wsModalCloseBtn" style="background:transparent;border:0;color:#94a3b8;font-size:24px;line-height:1;cursor:pointer;padding:4px 8px;" aria-label="Close modal">&times;</button>
        </div>
        <form id="wsModalForm" method="post" action="<?php echo $esc($tabUrl('catalog')); ?>">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="webshop_action" value="buy_single">
            <input type="hidden" name="return_tab" value="catalog">
            <input type="hidden" name="item_id" id="wsModalItemId" value="0">
            <input type="hidden" name="currency_code" id="wsModalCurrencyCode" value="">
            <?php /*
                The modal is reused for every item and every option set, so the
                key is minted when the player opens an item and whenever they
                change it. Two purchases of two different items must not share
                a key, or the second one would replay the first receipt.
            */ ?>
            <input type="hidden" name="idempotency_key" id="wsModalIdempotencyKey" value="<?php echo $esc($webshopApplication->newIdempotencyKey()); ?>">

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(330px,1fr));gap:20px;padding:22px;max-height:78vh;overflow-y:auto;">
                <!-- Left: Option Pickers -->
                <div>
                    <!-- Upgrade Level & Additional Option -->
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px;">
                        <div>
                            <label for="wsModalLevel" class="ws-form-label">
                                <i class="fa-solid fa-arrow-up-right-dots" style="color:#38bdf8;" aria-hidden="true"></i> Upgrade Level
                            </label>
                            <select name="level" id="wsModalLevel" class="ws-select-control"></select>
                        </div>
                        <div>
                            <label for="wsModalOption" class="ws-form-label">
                                <i class="fa-solid fa-wand-magic-sparkles" style="color:#a855f7;" aria-hidden="true"></i> Additional Option
                            </label>
                            <select name="option" id="wsModalOption" class="ws-select-control"></select>
                        </div>
                    </div>

                    <div id="wsModalStackWrap" hidden>
                        <label for="wsModalStack" class="ws-form-label">Stack quantity (one item slot)</label>
                        <select name="stack_size" id="wsModalStack" class="ws-select-control" disabled></select>
                    </div>
                    <!-- Quick Toggles Bar (Skill, Luck, 380 PvP) -->
                    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px;">
                        <label id="wsModalSkillWrap" class="ws-toggle-pill">
                            <input type="checkbox" name="skill" id="wsModalSkill" value="1">
                            <i class="fa-solid fa-bolt" style="color:#eab308;" aria-hidden="true"></i> Weapon Skill
                        </label>
                        <label id="wsModalLuckWrap" class="ws-toggle-pill">
                            <input type="checkbox" name="luck" id="wsModalLuck" value="1">
                            <i class="fa-solid fa-clover" style="color:#22c55e;" aria-hidden="true"></i> Luck (+25% Jewel / +5% Crit)
                        </label>
                        <label id="wsModal380Wrap" class="ws-toggle-pill">
                            <input type="checkbox" name="option380" id="wsModal380" value="1">
                            <i class="fa-solid fa-shield-virus" style="color:#ec4899;" aria-hidden="true"></i> 380 PvP Refinery
                        </label>
                    </div>

                    <!-- Excellent Options -->
                    <div id="wsModalExcSection" style="margin-bottom:14px;">
                        <label class="ws-form-label" style="color:#22c55e;margin-bottom:6px;">
                            <i class="fa-solid fa-star" aria-hidden="true"></i> Excellent Options (<span id="wsModalExcCount">0</span> / <span id="wsModalMaxExc">6</span> selected)
                        </label>
                        <div class="ws-exc-grid" id="wsModalExcChecks">
                            <label class="ws-exc-card ws-modal-exc-opt" data-bit="1">
                                <input type="checkbox" name="exc_bits[]" value="1"> <span>Opt 1: Mana Rec / Zen +40%</span>
                            </label>
                            <label class="ws-exc-card ws-modal-exc-opt" data-bit="2">
                                <input type="checkbox" name="exc_bits[]" value="2"> <span>Opt 2: Life Rec / Def Rate +10%</span>
                            </label>
                            <label class="ws-exc-card ws-modal-exc-opt" data-bit="4">
                                <input type="checkbox" name="exc_bits[]" value="4"> <span>Opt 3: Speed +7 / Reflect +5%</span>
                            </label>
                            <label class="ws-exc-card ws-modal-exc-opt" data-bit="8">
                                <input type="checkbox" name="exc_bits[]" value="8"> <span>Opt 4: Dmg +2% / Dec +4%</span>
                            </label>
                            <label class="ws-exc-card ws-modal-exc-opt" data-bit="16">
                                <input type="checkbox" name="exc_bits[]" value="16"> <span>Opt 5: Dmg Lvl/20 / Mana +4%</span>
                            </label>
                            <label class="ws-exc-card ws-modal-exc-opt" data-bit="32">
                                <input type="checkbox" name="exc_bits[]" value="32"> <span>Opt 6: Exc Dmg 10% / HP +4%</span>
                            </label>
                        </div>
                    </div>

                    <!-- Ancient Tier, Harmony Option, Socket Slots -->
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:14px;">
                        <div id="wsModalAncientWrap">
                            <label for="wsModalAncient" class="ws-form-label">
                                <i class="fa-solid fa-shield-halved" style="color:#06b6d4;" aria-hidden="true"></i> Ancient Type
                            </label>
                            <select name="ancient" id="wsModalAncient" class="ws-select-control">
                                <?php foreach (\WebEngine\Backend\Commerce\Domain\Items\AncientType::choices() as $wsAncientValue => $wsAncientLabel): ?>
                                <option value="<?php echo (int)$wsAncientValue; ?>"><?php echo $esc($wsAncientLabel); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div id="wsModalHarmonyWrap">
                            <label for="wsModalHarmonyType" class="ws-form-label">
                                <i class="fa-solid fa-gem" style="color:#facc15;" aria-hidden="true"></i> Harmony Option
                            </label>
                            <select name="harmony_type" id="wsModalHarmonyType" class="ws-select-control">
                                <option value="0">None</option>
                                <option value="1">Min Attack / Def +2</option>
                                <option value="2">Max Attack / Def +4</option>
                                <option value="3">Critical / SD Rate +2%</option>
                                <option value="4">Attack / Defense +10</option>
                            </select>
                        </div>
                        <div id="wsModalSocketsWrap">
                            <label for="wsModalSockets" class="ws-form-label">
                                <i class="fa-solid fa-circle-nodes" style="color:#38bdf8;" aria-hidden="true"></i> Socket Slots
                            </label>
                            <select name="socket_count" id="wsModalSockets" class="ws-select-control">
                                <option value="0">No Sockets</option>
                                <option value="1">1 Socket Slot</option>
                                <option value="2">2 Socket Slots</option>
                                <option value="3">3 Socket Slots</option>
                                <option value="4">4 Socket Slots</option>
                                <option value="5">5 Socket Slots</option>
                            </select>
                        </div>
                    </div>

                    <!-- Destination Vault -->
                    <div style="margin-bottom:10px;">
                        <label for="wsModalVault" class="ws-form-label">
                            <i class="fa-solid fa-vault" style="color:#f97316;" aria-hidden="true"></i> Destination Vault
                        </label>
                        <select name="vault_number" id="wsModalVault" class="ws-select-control">
                            <option value="auto"<?php echo $selectedVaultVal === 'auto' ? ' selected' : ''; ?>>Auto-Resolve Vault with Contiguous Space</option>
                            <?php foreach ($vaults as $vInfo):
                                $vIdx = (int)($vInfo['vault_number'] ?? 0);
                            ?>
                                <option value="<?php echo $vIdx; ?>"<?php echo $selectedVaultVal === (string)$vIdx ? ' selected' : ''; ?>>Deliver to Vault #<?php echo $vIdx; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Right: Live Preview & Price Breakdown -->
                <div style="background:#020617;border:1px solid #1e293b;border-radius:10px;padding:18px;display:flex;flex-direction:column;justify-content:space-between;">
                    <div>
                        <h5 style="margin:0 0 12px;font-size:12px;text-transform:uppercase;color:#38bdf8;letter-spacing:0.06em;display:flex;align-items:center;gap:8px;">
                            <i class="fa-solid fa-eye" aria-hidden="true"></i> Live MU Online Tooltip Preview
                        </h5>
                        <div id="wsModalTooltipContainer" class="ws-inline-tooltip" style="min-height:200px;display:flex;align-items:center;justify-content:center;background:rgba(15,23,42,0.4);border-radius:8px;padding:12px;border:1px dashed #334155;">
                            <span class="text-muted" style="font-size:12px;"><i class="fa-solid fa-spinner fa-spin"></i> Initializing preview...</span>
                        </div>
                    </div>
                    <div style="border-top:1px solid #1e293b;padding-top:14px;margin-top:16px;">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                            <span style="font-size:12px;color:#94a3b8;font-weight:600;">Configuration Status:</span>
                            <span id="wsModalValidBadge" class="badge badge-success" style="font-size:11px;padding:4px 8px;">Valid Configuration</span>
                        </div>
                        <div style="display:flex;justify-content:space-between;align-items:baseline;margin-bottom:14px;">
                            <span style="font-size:13px;font-weight:700;color:#f8fafc;">Total Calculated Price:</span>
                            <span id="wsModalTotalPrice" class="mu-price-highlight" style="font-size:1.45rem;font-weight:800;color:#facc15;">Loading...</span>
                        </div>
                        <?php if (empty($username)): ?>
                            <a href="<?php echo $esc(__BASE_URL__ . 'login'); ?>" class="btn btn-primary btn-block" style="padding:10px 14px;font-weight:700;">
                                <i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i> Login to Purchase
                            </a>
                        <?php else: ?>
                            <button type="submit" id="wsModalSubmitBtn" class="btn btn-primary btn-block" style="padding:10px 14px;font-weight:700;" <?php echo !empty($isOnline) ? 'disabled' : ''; ?>>
                                <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i> Confirm &amp; Purchase Item
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    'use strict';
    var root = document.querySelector('[data-webshop-root]');
    var apiBase = root ? root.getAttribute('data-api-base') : '/api/v1/webshop';
    var csrfToken = (root && root.getAttribute('data-csrf')) || (document.querySelector('input[name="csrf_token"]') ? document.querySelector('input[name="csrf_token"]').value : '');

    /**
     * A key for one checkout intent, in the shape the ledger accepts.
     *
     * A browser that exposes no randomness gets an empty field instead, so the
     * server mints one per request. Keeping a key the page already spent would
     * be worse than having none: the next order would replay the previous
     * receipt instead of being paid for again.
     */
    function newIdempotencyKey(prefix) {
        try {
            if (window.crypto && typeof window.crypto.getRandomValues === 'function') {
                var bytes = new Uint8Array(16);
                window.crypto.getRandomValues(bytes);
                var hex = '';
                for (var i = 0; i < bytes.length; i++) {
                    hex += ('0' + bytes[i].toString(16)).slice(-2);
                }
                return prefix + '-' + hex;
            }
        } catch (ignored) { /* No randomness here; the server keys the attempt. */ }
        return '';
    }

    /**
     * Give a form a key for the intent the player just settled on.
     *
     * The same form carries many intents. Changing what the player is buying
     * is what makes it another order, and a resubmission of an unchanged form
     * is what makes it the same order.
     *
     * A key the field already holds would make the next order replay this one,
     * so it is never posted back. A source that keeps handing back the same
     * bytes leaves the field empty, which the server turns into a key of its
     * own: paying twice is recoverable, replaying a receipt is not.
     */
    function rotateIdempotencyKey(input, prefix) {
        if (!input) return;
        var key = newIdempotencyKey(prefix);
        for (var attempt = 0; key !== '' && key === input.value && attempt < 3; attempt++) {
            key = newIdempotencyKey(prefix);
        }
        input.value = (key === input.value) ? '' : key;
    }

    // --- 1. Custom Item Maker Live Tooltip & Pricing ---
    var customForm = document.getElementById('wsCustomBuilderForm');
    if (customForm) {
        var ttBox = document.getElementById('wsLiveTooltipContainer');
        var statusEl = document.getElementById('wsLiveValidStatus');
        var priceEl = document.getElementById('wsLiveTotalPrice');
        var buyBtn = document.getElementById('wsCustomBuyBtn');
        var customIdempotencyKey = document.getElementById('wsCustomIdempotencyKey');
        var customTimer = null;

        function gatherCustomPayload() {
            var fd = new FormData(customForm);
            var excMask = 0;
            var excChecks = customForm.querySelectorAll('input[name="exc_bits[]"]:checked');
            for (var i = 0; i < excChecks.length; i++) {
                excMask |= parseInt(excChecks[i].value, 10) || 0;
            }
            var sockCount = parseInt(fd.get('sockets') || '0', 10) || 0;
            var socketsArr = [];
            for (var si = 0; si < sockCount; si++) {
                socketsArr.push(254);
            }
            var hType = parseInt(fd.get('harmony_type') || '0', 10) || 0;
            var hLvl = parseInt(fd.get('harmony_level') || '0', 10) || 0;

            return {
                custom_maker: true,
                item_id: parseInt(fd.get('item_id') || '0', 10) || 0,
                group: parseInt(fd.get('group') || '0', 10) || 0,
                index: parseInt(fd.get('index') || '0', 10) || 0,
                level: parseInt(fd.get('level') || '0', 10) || 0,
                option: parseInt(fd.get('option') || '0', 10) || 0,
                skill: fd.get('skill') ? 1 : 0,
                luck: fd.get('luck') ? 1 : 0,
                option380: fd.get('option380') ? 1 : 0,
                excellent: excMask,
                ancient: parseInt(fd.get('ancient') || '0', 10) || 0,
                harmony: {
                    type: hType,
                    level: hType > 0 ? hLvl : 0
                },
                sockets: socketsArr,
                currency_code: fd.get('currency_code') || ''
            };
        }

        var customPreviewSequence = 0;
        function refreshCustomPreview() {
            if (buyBtn) buyBtn.disabled = true;
            var sequence = ++customPreviewSequence;
            var payload = gatherCustomPayload();
            var headers = {'Content-Type': 'application/json'};
            if (csrfToken) headers['X-CSRF-Token'] = csrfToken;
            var bodyObj = Object.assign({}, payload);
            if (csrfToken) bodyObj.csrf_token = csrfToken;

            fetch(apiBase + '/preview-tooltip', {
                method: 'POST',
                headers: headers,
                body: JSON.stringify(bodyObj)
            })
            .then(function (r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then(function (res) {
                if (sequence !== customPreviewSequence || !res || !res.data) return;
                var d = res.data;
                var html = d.tooltip_html || d.html || (d.tooltip && d.tooltip.html) || '';
                if (ttBox && html) {
                    ttBox.innerHTML = html;
                }
                if (statusEl) {
                    statusEl.textContent = d.valid ? 'Valid Configuration' : (d.errors && d.errors[0] ? d.errors[0] : 'Invalid Option Combination');
                    statusEl.style.color = d.valid ? '#22c55e' : '#ef4444';
                }
                if (priceEl && d.pricing) {
                    var p = (typeof d.pricing.total_price !== 'undefined') ? d.pricing.total_price : 0;
                    var c = d.pricing.currency_code || (payload.currency_code || '');
                    priceEl.textContent = Number(p).toLocaleString() + ' ' + c;
                }
                if (buyBtn && !buyBtn.hasAttribute('data-online-locked')) {
                    buyBtn.disabled = !d.valid;
                }
            })
            .catch(function (err) {
                if (sequence !== customPreviewSequence) return;
                if (buyBtn) buyBtn.disabled = true;
                if (statusEl) {
                    statusEl.textContent = 'Unable to validate this item. Please try again.';
                    statusEl.style.color = '#ef4444';
                }
                console.warn('Custom preview fetch error:', err);
            });
        }

        customForm.addEventListener('change', function () {
            ++customPreviewSequence;
            if (buyBtn) buyBtn.disabled = true;
            rotateIdempotencyKey(customIdempotencyKey, 'webshop');
            clearTimeout(customTimer);
            customTimer = setTimeout(refreshCustomPreview, 50);
        });
        customForm.addEventListener('input', function () {
            ++customPreviewSequence;
            if (buyBtn) buyBtn.disabled = true;
            rotateIdempotencyKey(customIdempotencyKey, 'webshop');
            clearTimeout(customTimer);
            customTimer = setTimeout(refreshCustomPreview, 50);
        });

        // Trigger immediate preview render on initial display
        refreshCustomPreview();
    }

    // --- 2. Interactive "Configure & Buy" Modal ---
    var modal = document.getElementById('wsConfigModal');
    var modalCloseBtn = document.getElementById('wsModalCloseBtn');
    var modalForm = document.getElementById('wsModalForm');
    var modalItemTitle = document.getElementById('wsModalItemTitle');
    var modalItemId = document.getElementById('wsModalItemId');
    var modalCurrencyCode = document.getElementById('wsModalCurrencyCode');
    var modalIdempotencyKey = document.getElementById('wsModalIdempotencyKey');
    var modalLevel = document.getElementById('wsModalLevel');
    var modalOption = document.getElementById('wsModalOption');
    var modalSkill = document.getElementById('wsModalSkill');
    var modalSkillWrap = document.getElementById('wsModalSkillWrap');
    var modalLuck = document.getElementById('wsModalLuck');
    var modalLuckWrap = document.getElementById('wsModalLuckWrap');
    var modal380 = document.getElementById('wsModal380');
    var modal380Wrap = document.getElementById('wsModal380Wrap');
    var modalExcSection = document.getElementById('wsModalExcSection');
    var modalExcCount = document.getElementById('wsModalExcCount');
    var modalMaxExc = document.getElementById('wsModalMaxExc');
    var modalAncient = document.getElementById('wsModalAncient');
    var modalAncientWrap = document.getElementById('wsModalAncientWrap');
    var modalHarmonyType = document.getElementById('wsModalHarmonyType');
    var modalHarmonyWrap = document.getElementById('wsModalHarmonyWrap');
    var modalSockets = document.getElementById('wsModalSockets');
    var modalSocketsWrap = document.getElementById('wsModalSocketsWrap');
    var modalTooltipBox = document.getElementById('wsModalTooltipContainer');
    var modalValidBadge = document.getElementById('wsModalValidBadge');
    var modalTotalPrice = document.getElementById('wsModalTotalPrice');
    var modalSubmitBtn = document.getElementById('wsModalSubmitBtn');

    var currentConfigItem = null;
    var modalTimer = null;
    var modalPreviewSequence = 0;

    function itemNumber(value, fallback) {
        var parsed = parseInt(value, 10);
        return isNaN(parsed) ? fallback : parsed;
    }

    function openModalForItem(btn) {
        if (!modal) return;
        ++modalPreviewSequence;
        if (modalTooltipBox) modalTooltipBox.textContent = 'Loading item preview...';
        var ds = btn.dataset;
        var stackSizes;
        try { stackSizes = JSON.parse(ds.stackSizes || '[1]'); } catch (error) { stackSizes = [1]; }
        if (!Array.isArray(stackSizes) || !stackSizes.length) stackSizes = [1];
        stackSizes = stackSizes.filter(function (size) { return Number.isInteger(size) && size >= 1 && size <= 255; });
        if (!stackSizes.length) stackSizes = [1];
        currentConfigItem = {
            id: parseInt(ds.itemId, 10) || 0,
            group: parseInt(ds.group, 10) || 0,
            index: parseInt(ds.index, 10) || 0,
            title: ds.title || 'Item',
            currency: ds.currency || 'CREDITS',
            basePrice: parseInt(ds.basePrice, 10) || 0,
            calculatedPrice: parseInt(ds.calculatedPrice, 10) || parseInt(ds.basePrice, 10) || 0,
            minLevel: parseInt(ds.minLevel, 10) || 0,
            maxLevel: itemNumber(ds.maxLevel, 15),
            saleLevel: itemNumber(ds.saleLevel, itemNumber(ds.minLevel, 0)),
            saleExcellent: itemNumber(ds.saleExcellent, 0),
            maxAdd: itemNumber(ds.maxAdd, 7),
            allowSkill: ds.allowSkill === '1',
            allowLuck: ds.allowLuck === '1',
            maxExc: itemNumber(ds.maxExc, 6),
            excMask: itemNumber(ds.excMask, 63),
            allowAncient: ds.allowAncient === '1',
            allowHarmony: ds.allowHarmony === '1',
            allow380: ds.allow380 === '1',
            maxSockets: parseInt(ds.maxSockets, 10) || 0,
            stackSizes: stackSizes,
            saleStack: itemNumber(ds.saleStack, stackSizes[0])
        };

        if (modalItemTitle) modalItemTitle.textContent = currentConfigItem.title;
        // Only a different item is another order. Reopening the item the modal
        // already shows is a retry, and a retry has to replay one order rather
        // than pay for a second one. Configuring this item further rotates the
        // key again on the form listeners.
        // The id is compared as text on purpose. A browser coerces a field to
        // text on its own, and relying on that would make the comparison a
        // property of the host rather than of the code.
        var openedItemId = String(currentConfigItem.id);
        if (modalItemId && modalItemId.value !== openedItemId) {
            rotateIdempotencyKey(modalIdempotencyKey, 'webshop');
        }
        if (modalItemId) modalItemId.value = openedItemId;
        if (modalCurrencyCode) modalCurrencyCode.value = currentConfigItem.currency;
        var stackSelect = document.getElementById('wsModalStack');
        var stackWrap = document.getElementById('wsModalStackWrap');
        if (stackWrap) stackWrap.hidden = stackSizes.length < 2;
        if (stackSelect) {
            stackSelect.innerHTML = '';
            stackSelect.disabled = stackSizes.length < 2;
            stackSizes.forEach(function (size) {
                var option = document.createElement('option');
                option.value = size; option.textContent = 'x' + size;
                stackSelect.appendChild(option);
            });
            stackSelect.value = currentConfigItem.saleStack;
        }

        // Immediately initialize price and status to match current catalog card price
        if (modalTotalPrice) {
            modalTotalPrice.textContent = Number(currentConfigItem.calculatedPrice || currentConfigItem.basePrice).toLocaleString() + ' ' + currentConfigItem.currency;
        }
        if (modalValidBadge) {
            modalValidBadge.textContent = 'Valid Configuration';
            modalValidBadge.className = 'badge badge-success';
        }
        if (modalSubmitBtn && !modalSubmitBtn.hasAttribute('data-online-locked')) {
            modalSubmitBtn.disabled = false;
        }

        // Start with the same variant shown on the card and used by checkout.
        if (modalLevel) {
            modalLevel.innerHTML = '';
            for (var l = currentConfigItem.minLevel; l <= currentConfigItem.maxLevel; l++) {
                var opt = document.createElement('option');
                opt.value = l;
                opt.textContent = '+' + l;
                if (l === currentConfigItem.saleLevel) {
                    opt.selected = true;
                }
                modalLevel.appendChild(opt);
            }
            modalLevel.value = currentConfigItem.saleLevel;
        }

        // Additional options (+0..+28): optional, initially absent.
        var addLimit = Math.min(28, currentConfigItem.maxAdd > 7 ? currentConfigItem.maxAdd : currentConfigItem.maxAdd * 4);
        if (modalOption) {
            modalOption.innerHTML = '';
            for (var a = 0; a <= addLimit; a += 4) {
                var aOpt = document.createElement('option');
                aOpt.value = a;
                aOpt.textContent = '+' + a;
                if (a === 0) {
                    aOpt.selected = true;
                }
                modalOption.appendChild(aOpt);
            }
            modalOption.value = 0;
        }

        // Skill, Luck and 380 are not applied merely because they are allowed.
        if (modalSkillWrap) modalSkillWrap.style.display = currentConfigItem.allowSkill ? 'inline-flex' : 'none';
        if (modalSkill) modalSkill.checked = false;
        if (modalLuckWrap) modalLuckWrap.style.display = currentConfigItem.allowLuck ? 'inline-flex' : 'none';
        if (modalLuck) modalLuck.checked = false;
        if (modal380Wrap) modal380Wrap.style.display = currentConfigItem.allow380 ? 'inline-flex' : 'none';
        if (modal380) modal380.checked = false;

        // Excellent options: start with only the minimum required choices.
        if (modalMaxExc) modalMaxExc.textContent = currentConfigItem.maxExc;
        if (modalExcSection) {
            modalExcSection.style.display = currentConfigItem.maxExc > 0 ? 'block' : 'none';
            var excOpts = modal.querySelectorAll('.ws-modal-exc-opt');
            var checkedExc = 0;
            for (var ei = 0; ei < excOpts.length; ei++) {
                var bit = parseInt(excOpts[ei].getAttribute('data-bit'), 10) || 0;
                var chk = excOpts[ei].querySelector('input[type="checkbox"]');
                var allowed = currentConfigItem.maxExc > 0 && (currentConfigItem.excMask & bit) !== 0;
                excOpts[ei].style.display = allowed ? 'flex' : 'none';
                if (chk) {
                    chk.disabled = !allowed;
                    if (allowed && (currentConfigItem.saleExcellent & bit) !== 0 && checkedExc < currentConfigItem.maxExc) {
                        chk.checked = true;
                        checkedExc++;
                    } else {
                        chk.checked = false;
                    }
                }
            }
            if (modalExcCount) modalExcCount.textContent = checkedExc;
        }

        // Ancient, Harmony and sockets start absent.
        if (modalAncientWrap) modalAncientWrap.style.display = currentConfigItem.allowAncient ? 'block' : 'none';
            if (modalAncient) modalAncient.value = '0';
        if (modalHarmonyWrap) modalHarmonyWrap.style.display = currentConfigItem.allowHarmony ? 'block' : 'none';
        if (modalHarmonyType) modalHarmonyType.value = '0';
        if (modalSocketsWrap) modalSocketsWrap.style.display = currentConfigItem.maxSockets > 0 ? 'block' : 'none';
        if (modalSockets) {
            modalSockets.innerHTML = '';
            for (var s = 0; s <= currentConfigItem.maxSockets; s++) {
                var sOpt = document.createElement('option');
                sOpt.value = s;
                sOpt.textContent = s === 0 ? 'No Sockets' : (s + ' Socket Slots');
                if (s === 0) {
                    sOpt.selected = true;
                }
                modalSockets.appendChild(sOpt);
            }
            modalSockets.value = '0';
        }

        var excChecks = modalForm.querySelectorAll('input[name="exc_bits[]"]');
        for (var ci = 0; ci < excChecks.length; ci++) {
            excChecks[ci].onchange = function () {
                if (!currentConfigItem) return;
                var active = modalForm.querySelectorAll('input[name="exc_bits[]"]:checked');
                if (active.length > currentConfigItem.maxExc) {
                    this.checked = false;
                }
                var nowActive = modalForm.querySelectorAll('input[name="exc_bits[]"]:checked');
                if (modalExcCount) modalExcCount.textContent = nowActive.length;
                clearTimeout(modalTimer);
                modalTimer = setTimeout(refreshModalPreview, 50);
            };
        }

        var modalVault = document.getElementById('wsModalVault');
        var preferredVaultParam = (typeof URLSearchParams !== 'undefined' && window.location && window.location.search)
            ? (new URLSearchParams(window.location.search).get('vault') || (root && root.dataset ? root.dataset.preferredVault : null))
            : (root && root.dataset ? root.dataset.preferredVault : null);
        if (modalVault && preferredVaultParam && preferredVaultParam !== 'auto') {
            modalVault.value = preferredVaultParam;
        }

        modal.style.display = 'flex';
        refreshModalPreview();
    }

    function gatherModalPayload() {
        if (!currentConfigItem) return {};
        var excMask = 0;
        var excCount = 0;
        var checks = modalForm.querySelectorAll('input[name="exc_bits[]"]:checked');
        for (var i = 0; i < checks.length; i++) {
            excMask |= parseInt(checks[i].value, 10) || 0;
            excCount++;
        }
        if (modalExcCount) modalExcCount.textContent = excCount;

        var sockCount = parseInt(modalSockets ? modalSockets.value : '0', 10) || 0;
        var socketsArr = [];
        for (var si = 0; si < sockCount; si++) {
            socketsArr.push(254); // empty socket slot
        }

        var harmType = parseInt(modalHarmonyType ? modalHarmonyType.value : '0', 10) || 0;

        var stackSelect = document.getElementById('wsModalStack');
        var stackSize = stackSelect && !stackSelect.disabled ? itemNumber(stackSelect.value, currentConfigItem.saleStack) : currentConfigItem.saleStack;
        return {
            item_id: currentConfigItem.id,
            stack_size: stackSize,
            group: currentConfigItem.group,
            index: currentConfigItem.index,
            base_price: currentConfigItem.basePrice,
            currency_code: currentConfigItem.currency,
            level: parseInt(modalLevel ? modalLevel.value : '0', 10) || 0,
            option: parseInt(modalOption ? modalOption.value : '0', 10) || 0,
            skill: modalSkill && modalSkill.checked ? 1 : 0,
            luck: modalLuck && modalLuck.checked ? 1 : 0,
            option380: modal380 && modal380.checked ? 1 : 0,
            excellent: excMask,
            ancient: parseInt(modalAncient ? modalAncient.value : '0', 10) || 0,
            harmony: {
                type: harmType,
                level: harmType > 0 ? 1 : 0
            },
            sockets: socketsArr
        };
    }

    function refreshModalPreview() {
        if (!modalTooltipBox || !currentConfigItem) return;
        var selectedItem = currentConfigItem;
        var sequence = ++modalPreviewSequence;
        var payload = gatherModalPayload();
        var headers = {'Content-Type': 'application/json'};
        if (csrfToken) headers['X-CSRF-Token'] = csrfToken;
        var bodyObj = Object.assign({}, payload);
        if (csrfToken) bodyObj.csrf_token = csrfToken;

        fetch(apiBase + '/preview-tooltip', {
            method: 'POST',
            headers: headers,
            body: JSON.stringify(bodyObj)
        })
        .then(function (r) {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.json();
        })
        .then(function (res) {
            if (sequence !== modalPreviewSequence || currentConfigItem !== selectedItem || !res || !res.data) return;
            var d = res.data;
            var html = d.tooltip_html || d.html || (d.tooltip && d.tooltip.html) || '';
            if (modalTooltipBox && html) {
                modalTooltipBox.innerHTML = html;
            }
            if (modalValidBadge) {
                modalValidBadge.textContent = d.valid ? 'Valid Configuration' : (d.errors && d.errors[0] ? d.errors[0] : 'Check Options');
                modalValidBadge.className = 'badge ' + (d.valid ? 'badge-success' : 'badge-danger');
            }
            if (modalTotalPrice) {
                var calculated = (d.pricing && typeof d.pricing.total_price !== 'undefined') ? d.pricing.total_price : currentConfigItem.basePrice;
                var curr = (d.pricing && d.pricing.currency_code) ? d.pricing.currency_code : currentConfigItem.currency;
                modalTotalPrice.textContent = Number(calculated).toLocaleString() + ' ' + curr;
            }
            if (modalSubmitBtn && !modalSubmitBtn.hasAttribute('data-online-locked')) {
                modalSubmitBtn.disabled = !d.valid;
            }
        })
        .catch(function (err) {
            if (sequence !== modalPreviewSequence || currentConfigItem !== selectedItem) return;
            console.warn('Modal preview fetch error:', err);
            if (modalTotalPrice && currentConfigItem) {
                modalTotalPrice.textContent = Number(currentConfigItem.basePrice).toLocaleString() + ' ' + currentConfigItem.currency;
            }
        });
    }

    document.addEventListener('click', function (e) {
        var packageStep = e.target.closest('[data-ws-package-step]');
        if (packageStep) {
            var packageModule = packageStep.closest('[data-ws-package]');
            if (!packageModule || packageStep.disabled) return;
            var slides = packageModule.querySelectorAll('[data-ws-package-slide]');
            if (slides.length < 2) return;
            var active = 0;
            for (var pi = 0; pi < slides.length; pi++) {
                if (!slides[pi].hidden) active = pi;
            }
            var next = (active + parseInt(packageStep.getAttribute('data-ws-package-step'), 10) + slides.length) % slides.length;
            for (var pj = 0; pj < slides.length; pj++) slides[pj].hidden = pj !== next;
            var counter = packageModule.querySelector('[data-ws-package-counter]');
            if (counter) counter.textContent = 'Item ' + (next + 1) + ' of ' + slides.length;
            return;
        }
        var openBtn = e.target.closest('.ws-open-modal-btn');
        if (openBtn) {
            e.preventDefault();
            openModalForItem(openBtn);
            return;
        }
        if (e.target === modal || (modalCloseBtn && (e.target === modalCloseBtn || modalCloseBtn.contains(e.target)))) {
            modal.style.display = 'none';
            currentConfigItem = null;
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal && modal.style.display !== 'none') {
            modal.style.display = 'none';
            currentConfigItem = null;
        }
    });

    if (modalForm) {
        modalForm.addEventListener('change', function () {
            rotateIdempotencyKey(modalIdempotencyKey, 'webshop');
            clearTimeout(modalTimer);
            modalTimer = setTimeout(refreshModalPreview, 50);
        });
        modalForm.addEventListener('input', function () {
            rotateIdempotencyKey(modalIdempotencyKey, 'webshop');
            clearTimeout(modalTimer);
            modalTimer = setTimeout(refreshModalPreview, 50);
        });
    }
})();
</script>

