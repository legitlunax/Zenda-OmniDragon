<?php
if (!defined('access')) exit;

use WebEngine\Backend\Commerce\Domain\Market\MarketService;

$esc = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$marketBaseUrl = __BASE_URL__ . 'usercp/itemmarket';
echo \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::scriptTag();
$marketTabUrl = static function (string $tab) use ($marketBaseUrl): string {
    return $marketBaseUrl . '/?tab=' . rawurlencode($tab);
};

$tooltipLabels = \WebEngine\Backend\PublicSite\Presentation::instance()->itemTooltipLabels();
$renderTooltip = static function (array $details) use ($esc, $tooltipService, $tooltipLabels): string {
    if (isset($tooltipService) && is_array($details['raw_item'] ?? null)) {
        return $tooltipService->renderHtml($details['raw_item']);
    }
    $out = '<div class="mu-item-tooltip">';
    $titleClass = 'mu-tt-title ' . ($details['quality'] ?? 'normal');
    $out .= '<div class="' . $esc($titleClass) . '">' . $esc($details['full_name'] ?? $details['name'] ?? $tooltipLabels['item']) . '</div>';

    if (!empty($details['durability'])) {
        $out .= '<div class="mu-tt-durability">' . $esc($tooltipLabels['durability']) . (int)$details['durability'] . ' / 255]</div>';
    }

    if (!empty($details['options'])) {
        foreach ($details['options'] as $opt) {
            $out .= '<div class="mu-tt-option">' . $esc($opt) . '</div>';
        }
    }

    if (!empty($details['exc_options'])) {
        foreach ($details['exc_options'] as $exc) {
            $out .= '<div class="mu-tt-excellent">' . $esc($exc) . '</div>';
        }
    }

    if (!empty($details['option380_data'])) {
        foreach ($details['option380_data'] as $opt380) {
            $out .= '<div class="mu-tt-380">' . $esc($opt380) . '</div>';
        }
    }

    if (!empty($details['harmony_data'])) {
        $out .= '<div class="mu-tt-harmony">' . $esc($tooltipLabels['harmony']) . $esc($details['harmony_data']['text']) . '</div>';
    }

    if (!empty($details['socket_data'])) {
        $out .= '<div class="mu-tt-sockets">';
        foreach ($details['socket_data'] as $sock) {
            $color = $esc($sock['color'] ?? '#94a3b8');
            $out .= '<div class="mu-tt-socket" style="color:' . $color . ';">';
            $out .= '<span class="mu-socket-icon">' . $sock['icon'] . '</span> ';
            $out .= '<span class="mu-socket-text">' . $esc($sock['text']) . '</span>';
            $out .= '</div>';
        }
        $out .= '</div>';
    }

    if (!empty($details['serial_hex']) && $details['serial_hex'] !== 'N/A') {
        $out .= '<div class="mu-tt-serial">' . $esc($tooltipLabels['serial']) . $esc($details['serial_hex']) . '</div>';    }

    $out .= '</div>';
    return $out;
};
?>

<div class="mu-market-wrapper">
    <!-- Header Hero -->
    <header class="mu-market-hero">
        <div class="mu-market-hero-content">
            <span class="mu-market-badge"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Commerce Core Escrow</span>
            <h2><i class="fa-solid fa-store" aria-hidden="true"></i> Player Item Market</h2>
            <p>Trade weapons, armor sets, wings, and jewels safely with other players. Escrow locks prevent duping and Cas mutations ensure safe warehouse delivery.</p>
        </div>
        <div class="mu-market-hero-status">
            <?php if (!empty($isOnline)): ?>
                <div class="mu-status-box mu-status-warning" title="You must disconnect before listing or buying">
                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                    <div>
                        <strong>Account Online</strong>
                        <small>Disconnect from game server to trade</small>
                    </div>
                </div>
            <?php else: ?>
                <div class="mu-status-box mu-status-ready">
                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                    <div>
                        <strong>Ready to Trade</strong>
                        <small>Account verified offline</small>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </header>

    <!-- Navigation Tabs -->
    <nav class="mu-market-tabs" aria-label="Market sections">
        <a class="mu-market-tab<?php echo $activeTab === 'browse' ? ' active' : ''; ?>" href="<?php echo $esc($marketTabUrl('browse')); ?>">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <span>Browse Market</span>
        </a>
        <a class="mu-market-tab<?php echo $activeTab === 'sell' ? ' active' : ''; ?>" href="<?php echo $esc($marketTabUrl('sell')); ?>">
            <i class="fa-solid fa-tags" aria-hidden="true"></i>
            <span>Sell from Warehouse</span>
        </a>
        <a class="mu-market-tab<?php echo $activeTab === 'my_listings' ? ' active' : ''; ?>" href="<?php echo $esc($marketTabUrl('my_listings')); ?>">
            <i class="fa-solid fa-box-archive" aria-hidden="true"></i>
            <span>My Listings &amp; History</span>
        </a>
    </nav>

    <!-- TAB 1: BROWSE MARKET -->
    <?php if ($activeTab === 'browse'): ?>
        <section class="mu-market-section" id="market-browse">
            <!-- Advanced Search Engine Form -->
            <form method="get" action="<?php echo $esc($marketBaseUrl); ?>" class="mu-market-search-engine" id="muMarketSearchEngine">
                <input type="hidden" name="tab" value="browse">

                <!-- Primary Row: Name, Category, Currency, Sort -->
                <div class="mu-search-primary-row">
                    <div class="mu-filter-group mu-filter-name">
                        <label for="filter-name"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Item Name</label>
                        <div class="mu-input-icon-wrapper">
                            <input type="text" id="filter-name" name="name" class="form-control" placeholder="Search item name (e.g. Dragon, Wings, Kris)..." value="<?php echo $esc($_GET['name'] ?? ''); ?>" autocomplete="off">
                            <?php if (!empty($_GET['name'])): ?>
                                <button type="button" class="mu-input-clear" id="muClearNameBtn" title="Clear name">&times;</button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mu-filter-group mu-filter-category">
                        <label for="filter-group"><i class="fa-solid fa-layer-group" aria-hidden="true"></i> Category</label>
                        <select id="filter-group" name="group" class="form-control">
                            <option value="">All Categories</option>
                            <?php foreach ($categories as $grpId => $grpName): ?>
                                <option value="<?php echo $grpId; ?>"<?php echo (isset($_GET['group']) && (string)$_GET['group'] === (string)$grpId) ? ' selected' : ''; ?>>
                                    <?php echo $esc($grpName); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mu-filter-group mu-filter-currency">
                        <label for="filter-currency"><i class="fa-solid fa-coins" aria-hidden="true"></i> Currency</label>
                        <select id="filter-currency" name="currency" class="form-control">
                            <option value="">All Currencies</option>
                            <?php foreach (($marketConfig['allowed_currencies'] ?? []) as $curr): ?>
                                <option value="<?php echo $esc($curr); ?>"<?php echo (isset($_GET['currency']) && strtoupper((string)$_GET['currency']) === $curr) ? ' selected' : ''; ?>>
                                    <?php echo $esc($curr); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mu-filter-group mu-filter-sort">
                        <label for="filter-sort"><i class="fa-solid fa-arrow-down-wide-short" aria-hidden="true"></i> Sort by</label>
                        <select id="filter-sort" name="sort" class="form-control">
                            <option value="date_desc"<?php echo (($_GET['sort'] ?? '') === 'date_desc') ? ' selected' : ''; ?>>Newest First</option>
                            <option value="price_asc"<?php echo (($_GET['sort'] ?? '') === 'price_asc') ? ' selected' : ''; ?>>Price: Low to High</option>
                            <option value="price_desc"<?php echo (($_GET['sort'] ?? '') === 'price_desc') ? ' selected' : ''; ?>>Price: High to Low</option>
                            <option value="level_desc"<?php echo (($_GET['sort'] ?? '') === 'level_desc') ? ' selected' : ''; ?>>Item Level: High to Low</option>
                        </select>
                    </div>
                </div>

                <!-- Secondary Row: Level Range, Luck, Skill, Ancient, Quality -->
                <div class="mu-search-secondary-row">
                    <div class="mu-filter-group mu-filter-level">
                        <label for="filter-level-min"><i class="fa-solid fa-stairs" aria-hidden="true"></i> Min Level</label>
                        <select id="filter-level-min" name="level_min" class="form-control">
                            <option value="">Min: Any</option>
                            <?php for ($lvl = 0; $lvl <= 15; $lvl++): ?>
                                <option value="<?php echo $lvl; ?>"<?php echo (isset($_GET['level_min']) && $_GET['level_min'] !== '' && (int)$_GET['level_min'] === $lvl) ? ' selected' : ''; ?>>
                                    +<?php echo $lvl; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>

                    <div class="mu-filter-group mu-filter-level">
                        <label for="filter-level-max"><i class="fa-solid fa-stairs" aria-hidden="true"></i> Max Level</label>
                        <select id="filter-level-max" name="level_max" class="form-control">
                            <option value="">Max: Any</option>
                            <?php for ($lvl = 0; $lvl <= 15; $lvl++): ?>
                                <option value="<?php echo $lvl; ?>"<?php echo (isset($_GET['level_max']) && $_GET['level_max'] !== '' && (int)$_GET['level_max'] === $lvl) ? ' selected' : ''; ?>>
                                    +<?php echo $lvl; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>

                    <div class="mu-filter-group">
                        <label for="filter-luck"><i class="fa-solid fa-clover" aria-hidden="true"></i> Luck</label>
                        <select id="filter-luck" name="luck" class="form-control">
                            <option value="">Any Luck</option>
                            <option value="1"<?php echo (($_GET['luck'] ?? '') === '1') ? ' selected' : ''; ?>>Has Luck (+Crit/Soul)</option>
                            <option value="0"<?php echo (($_GET['luck'] ?? '') === '0') ? ' selected' : ''; ?>>No Luck</option>
                        </select>
                    </div>

                    <div class="mu-filter-group">
                        <label for="filter-skill"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i> Skill</label>
                        <select id="filter-skill" name="skill" class="form-control">
                            <option value="">Any Skill</option>
                            <option value="1"<?php echo (($_GET['skill'] ?? '') === '1') ? ' selected' : ''; ?>>Has Skill</option>
                            <option value="0"<?php echo (($_GET['skill'] ?? '') === '0') ? ' selected' : ''; ?>>No Skill</option>
                        </select>
                    </div>

                    <div class="mu-filter-group">
                        <label for="filter-ancient"><i class="fa-solid fa-gem" aria-hidden="true"></i> Ancient</label>
                        <select id="filter-ancient" name="ancient" class="form-control">
                            <option value="">Any Set</option>
                            <option value="1"<?php echo (($_GET['ancient'] ?? '') === '1') ? ' selected' : ''; ?>>Ancient Item Only</option>
                            <option value="0"<?php echo (($_GET['ancient'] ?? '') === '0') ? ' selected' : ''; ?>>Non-Ancient Only</option>
                        </select>
                    </div>

                    <div class="mu-filter-group">
                        <label for="filter-is-exc"><i class="fa-solid fa-star" aria-hidden="true"></i> Quality</label>
                        <select id="filter-is-exc" name="is_excellent" class="form-control">
                            <option value="">Any Quality</option>
                            <option value="1"<?php echo (($_GET['is_excellent'] ?? '') === '1') ? ' selected' : ''; ?>>Excellent Only</option>
                            <option value="0"<?php echo (($_GET['is_excellent'] ?? '') === '0') ? ' selected' : ''; ?>>Normal (Non-Exc)</option>
                        </select>
                    </div>
                </div>

                <!-- Excellent Options Accordion Panel -->
                <?php
                // The page supplies the option definitions from the contract it was given.
                // The template does not reach into the domain for them, so the two
                // can never name different options.
                $excDefinitions = $excDefinitions ?? [];
                $selectedExcOpts = (array)($_GET['exc_opts'] ?? []);
                $hasActiveExcOpts = !empty($selectedExcOpts) || !empty($_GET['exc_min']);
                ?>
                <div class="mu-exc-panel<?php echo $hasActiveExcOpts ? ' open' : ''; ?>">
                    <div class="mu-exc-panel-toggle" id="muExcPanelToggle" role="button" tabindex="0" title="Click to expand/collapse excellent options">
                        <div class="mu-exc-toggle-title">
                            <i class="fa-solid fa-bolt" aria-hidden="true"></i>
                            <span>Select Excellent Options</span>
                            <?php if (count($selectedExcOpts) > 0): ?>
                                <span class="mu-badge-counter"><?php echo count($selectedExcOpts); ?> selected</span>
                            <?php endif; ?>
                        </div>
                        <div class="mu-exc-toggle-meta">
                            <span class="mu-toggle-arrow"><i class="fa-solid <?php echo $hasActiveExcOpts ? 'fa-chevron-up' : 'fa-chevron-down'; ?>" id="muExcToggleIcon"></i></span>
                        </div>
                    </div>

                    <div class="mu-exc-panel-body" id="muExcPanelBody" style="<?php echo $hasActiveExcOpts ? '' : 'display:none;'; ?>">
                        <div class="mu-exc-controls-bar">
                            <div class="mu-exc-ctrl-group">
                                <label for="filter-exc-match"><i class="fa-solid fa-sliders" aria-hidden="true"></i> Match Options:</label>
                                <select id="filter-exc-match" name="exc_match" class="form-control">
                                    <option value="all"<?php echo (($_GET['exc_match'] ?? 'all') === 'all') ? ' selected' : ''; ?>>Match ALL Selected (Strict)</option>
                                    <option value="any"<?php echo (($_GET['exc_match'] ?? '') === 'any') ? ' selected' : ''; ?>>Match ANY Selected</option>
                                </select>
                            </div>

                            <div class="mu-exc-ctrl-group">
                                <label for="filter-exc-min"><i class="fa-solid fa-hashtag" aria-hidden="true"></i> Minimum Options:</label>
                                <select id="filter-exc-min" name="exc_min" class="form-control">
                                    <option value="">Any Count</option>
                                    <option value="1"<?php echo (($_GET['exc_min'] ?? '') === '1') ? ' selected' : ''; ?>>1+ Exc Option</option>
                                    <option value="2"<?php echo (($_GET['exc_min'] ?? '') === '2') ? ' selected' : ''; ?>>2+ Exc Options (Semi-FO)</option>
                                    <option value="3"<?php echo (($_GET['exc_min'] ?? '') === '3') ? ' selected' : ''; ?>>3+ Exc Options</option>
                                    <option value="4"<?php echo (($_GET['exc_min'] ?? '') === '4') ? ' selected' : ''; ?>>4+ Exc Options</option>
                                    <option value="5"<?php echo (($_GET['exc_min'] ?? '') === '5') ? ' selected' : ''; ?>>5+ Full Option (FO)</option>
                                </select>
                            </div>

                            <button type="button" class="btn btn-outline-secondary btn-sm" id="muClearExcOpts">Clear Options</button>
                        </div>

                        <div class="mu-exc-categories-grid">
                            <?php foreach ($excDefinitions as $catKey => $catDef): ?>
                                <div class="mu-exc-cat-card">
                                    <div class="mu-exc-cat-header">
                                        <i class="fa-solid <?php echo $catKey === 'weapons' ? 'fa-wand-magic' : ($catKey === 'wings' ? 'fa-feather' : 'fa-shield-halved'); ?>" aria-hidden="true"></i>
                                        <h6><?php echo $esc($catDef['label']); ?></h6>
                                    </div>
                                    <div class="mu-exc-options-list">
                                        <?php foreach ($catDef['options'] as $bit => $opt):
                                            $isChecked = in_array($opt['id'], $selectedExcOpts, true);
                                        ?>
                                            <label class="mu-exc-checkbox-label<?php echo $isChecked ? ' checked' : ''; ?>">
                                                <input type="checkbox" name="exc_opts[]" value="<?php echo $esc($opt['id']); ?>"<?php echo $isChecked ? ' checked' : ''; ?>>
                                                <span class="mu-exc-checkbox-text">
                                                    <strong><?php echo $esc($opt['short']); ?></strong>
                                                    <small><?php echo $esc($opt['name']); ?></small>
                                                </span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Action Buttons & Active Filters Indicator -->
                <div class="mu-search-actions-row">
                    <div class="mu-active-filters-chips">
                        <?php
                        $activeFiltersCount = 0;
                        if (!empty($_GET['name'])) $activeFiltersCount++;
                        if (isset($_GET['group']) && $_GET['group'] !== '') $activeFiltersCount++;
                        if (!empty($_GET['currency'])) $activeFiltersCount++;
                        if (isset($_GET['level_min']) && $_GET['level_min'] !== '') $activeFiltersCount++;
                        if (isset($_GET['level_max']) && $_GET['level_max'] !== '') $activeFiltersCount++;
                        if (isset($_GET['luck']) && $_GET['luck'] !== '') $activeFiltersCount++;
                        if (isset($_GET['skill']) && $_GET['skill'] !== '') $activeFiltersCount++;
                        if (isset($_GET['ancient']) && $_GET['ancient'] !== '') $activeFiltersCount++;
                        if (isset($_GET['is_excellent']) && $_GET['is_excellent'] !== '') $activeFiltersCount++;
                        if (!empty($_GET['exc_min'])) $activeFiltersCount++;
                        if (!empty($selectedExcOpts)) $activeFiltersCount += count($selectedExcOpts);
                        ?>
                        <?php if ($activeFiltersCount > 0): ?>
                            <span class="mu-filter-active-pill">
                                <i class="fa-solid fa-filter" aria-hidden="true"></i> <?php echo $activeFiltersCount; ?> filter<?php echo $activeFiltersCount > 1 ? 's' : ''; ?> active
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="mu-search-buttons">
                        <a href="<?php echo $esc($marketTabUrl('browse')); ?>" class="btn btn-outline-secondary">
                            <i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Reset All
                        </a>
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Search Market
                        </button>
                    </div>
                </div>
            </form>

            <!-- Results Grid -->
            <?php if (empty($browseData['items'])): ?>
                <div class="mu-market-empty">
                    <i class="fa-solid fa-box-open mu-empty-icon" aria-hidden="true"></i>
                    <h4>No items found</h4>
                    <p>There are currently no active listings matching your search filters. Check back soon or list an item of your own!</p>
                </div>
            <?php else: ?>
                <div class="mu-market-grid">
                    <?php foreach ($browseData['items'] as $listing):
                        $itemProps = $listing['item'];
                        $formatted = $marketApplication->formatItemDetails($itemProps);
                        $isOwn = strcasecmp((string)$listing['seller'], (string)$_SESSION['username']) === 0;
                        $qualityClass = $formatted['quality'] ?? 'normal';
                    ?>
                        <article class="mu-item-card quality-<?php echo $esc($qualityClass); ?>" data-listing-id="<?php echo (int)$listing['id']; ?>">
                            <div class="mu-card-header">
                                <span class="mu-card-quality"><?php echo strtoupper($esc($qualityClass)); ?></span>
                                <?php if (!empty($listing['is_private'])): ?>
                                    <span class="mu-card-private" title="Private listing (requires PIN)"><i class="fa-solid fa-lock" aria-hidden="true"></i> PIN</span>
                                <?php endif; ?>
                            </div>

                            <div class="mu-card-visual" tabindex="0">
                                <div class="mu-item-icon-box">
                                    <?php if (!empty($formatted['image'])): ?>
                                        <img src="<?php echo $esc($formatted['image']); ?>" alt="<?php echo $esc($formatted['full_name']); ?>" class="mu-item-img" loading="lazy"<?php echo \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::attributes(($formatted['image_asset']??[])); ?>>
                                    <?php else: ?>
                                        <?php $fallbackAsset = $formatted['image_asset'] ?? \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::deploymentDefault()->asset((int)($formatted['group'] ?? -1), (int)($formatted['index'] ?? -1)); ?>
                                        <img src="<?php echo $esc($fallbackAsset['url']); ?>" alt="" class="mu-item-img" loading="lazy"<?php echo \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::attributes($fallbackAsset); ?>>
                                    <?php endif; ?>
                                </div>
                                <?php echo $renderTooltip($formatted); ?>
                            </div>

                            <div class="mu-card-info">
                                <h4 class="mu-item-name" title="<?php echo $esc($formatted['full_name']); ?>">
                                    <?php echo $esc($formatted['full_name']); ?>
                                </h4>
                                <div class="mu-item-submeta">
                                    <span><i class="fa-solid fa-user" aria-hidden="true"></i> <?php echo $esc($listing['seller']); ?></span>
                                    <span><i class="fa-solid fa-fingerprint" aria-hidden="true"></i> <?php echo $esc($formatted['serial_hex']); ?></span>
                                </div>
                            </div>

                            <div class="mu-card-footer">
                                <div class="mu-card-price">
                                    <span class="mu-price-amount"><?php echo number_format((int)$listing['price']); ?></span>
                                    <span class="mu-price-curr"><?php echo $esc($listing['currency']); ?></span>
                                </div>

                                <?php if ($isOwn): ?>
                                    <span class="mu-btn-own" title="You are the seller of this item"><i class="fa-solid fa-user-tag" aria-hidden="true"></i> Your Item</span>
                                <?php elseif (!empty($isOnline)): ?>
                                    <button type="button" class="btn btn-secondary btn-sm" disabled title="Disconnect game account to purchase">Offline Req.</button>
                                <?php else: ?>
                                    <button type="button" class="btn btn-primary btn-sm mu-open-buy-modal"
                                        data-listing-id="<?php echo (int)$listing['id']; ?>"
                                        data-item-name="<?php echo $esc($formatted['full_name']); ?>"
                                        data-price="<?php echo number_format((int)$listing['price']) . ' ' . $esc($listing['currency']); ?>"
                                        data-is-private="<?php echo !empty($listing['is_private']) ? '1' : '0'; ?>"
                                        data-seller="<?php echo $esc($listing['seller']); ?>">
                                        <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i> Buy
                                    </button>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <!-- Pagination -->
                <?php if (($browseData['pages'] ?? 1) > 1): ?>
                    <nav class="mu-market-pagination" aria-label="Market pages">
                        <?php if ($browseData['page'] > 1): ?>
                            <a href="<?php echo $esc($marketBaseUrl . '/?' . http_build_query(array_merge($_GET, ['market_page' => $browseData['page'] - 1]))); ?>" class="btn btn-secondary btn-sm">
                                <i class="fa-solid fa-chevron-left" aria-hidden="true"></i> Previous
                            </a>
                        <?php endif; ?>

                        <span class="mu-page-info">Page <?php echo (int)$browseData['page']; ?> of <?php echo (int)$browseData['pages']; ?> (<?php echo (int)$browseData['total']; ?> items)</span>

                        <?php if ($browseData['page'] < $browseData['pages']): ?>
                            <a href="<?php echo $esc($marketBaseUrl . '/?' . http_build_query(array_merge($_GET, ['market_page' => $browseData['page'] + 1]))); ?>" class="btn btn-secondary btn-sm">
                                Next <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                            </a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>

        <!-- Buy Item Modal Dialog -->
        <dialog id="mu-buy-modal" class="mu-market-modal">
            <div class="mu-modal-content">
                <header class="mu-modal-header">
                    <h3><i class="fa-solid fa-cart-shopping" aria-hidden="true"></i> Purchase Item</h3>
                    <button type="button" class="mu-modal-close" id="muBuyModalClose" aria-label="Close dialog">&times;</button>
                </header>

                <form method="post" action="<?php echo $esc($marketTabUrl('browse')); ?>">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="market_action" value="buy">
                    <input type="hidden" name="listing_id" id="modalListingId" value="">
                    <input type="hidden" name="return_tab" value="browse">
                    <?php /*
                        The purchase is delivered to the main warehouse, which is
                        what this dialog names. The form states the destination
                        instead of leaving the page to infer it from the
                        address the form happened to be rendered at.
                    */ ?>
                    <input type="hidden" name="vault_number" value="0">
                    <?php /*
                        This form is reused by every listing, so the key it posts
                        has to belong to the listing the player opened rather
                        than to this render. The field starts with the key of
                        this render for a submission without JavaScript, and the
                        page script replaces it when a listing is opened.
                    */ ?>
                    <input type="hidden" name="idempotency_key" id="muBuyIdempotencyKey"
                           value="<?php echo $esc($marketApplication->newIdempotencyKey()); ?>">

                    <div class="mu-modal-body">
                        <div class="mu-purchase-summary">
                            <div class="mu-summary-row">
                                <span>Item:</span>
                                <strong id="modalItemName">-</strong>
                            </div>
                            <div class="mu-summary-row">
                                <span>Price:</span>
                                <strong id="modalItemPrice" class="mu-price-highlight">-</strong>
                            </div>
                            <div class="mu-summary-row">
                                <span>Seller:</span>
                                <span id="modalSeller">-</span>
                            </div>
                            <div class="mu-summary-row">
                                <span>Delivery destination:</span>
                                <span><i class="fa-solid fa-vault" aria-hidden="true"></i> Main Warehouse</span>
                            </div>
                        </div>

                        <div id="modalPinGroup" class="form-group" style="display:none;">
                            <label for="modalPinInput"><i class="fa-solid fa-key" aria-hidden="true"></i> Private Listing PIN</label>
                            <input type="password" id="modalPinInput" name="pin" class="form-control" placeholder="Enter private seller PIN" autocomplete="off">
                            <small class="form-text text-muted">This listing requires a PIN set by the seller.</small>
                        </div>

                        <div class="mu-modal-notice">
                            <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                            <div>
                                Purchases are instant and atomic. The item will be delivered directly into an available slot in your warehouse.
                            </div>
                        </div>
                    </div>

                    <footer class="mu-modal-footer">
                        <button type="button" class="btn btn-outline-secondary" id="muBuyModalCancel">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="muBuyModalSubmit">
                            <i class="fa-solid fa-check" aria-hidden="true"></i> Confirm Purchase
                        </button>
                    </footer>
                </form>
            </div>
        </dialog>

    <!-- TAB 2: SELL FROM WAREHOUSE -->
    <?php elseif ($activeTab === 'sell'): ?>
        <section class="mu-market-section" id="market-sell">
            <?php if (!empty($storageGrid['error'])): ?>
                <div class="mu-market-empty">
                    <i class="fa-solid fa-vault mu-empty-icon" aria-hidden="true"></i>
                    <h4>Warehouse not available</h4>
                    <p><?php echo $esc($storageGrid['error']); ?></p>
                    <p><small>Tip: Open your vault at least once in game to initialize warehouse storage.</small></p>
                </div>
            <?php else: ?>
                <div class="mu-sell-layout">
                    <!-- Left: Interactive Warehouse Grid -->
                    <div class="mu-warehouse-container">
                        <div class="mu-warehouse-header">
                            <h4><i class="fa-solid fa-vault" aria-hidden="true"></i> Your Warehouse (Vault #<?php echo (int)($selectedVault ?? 0); ?>)</h4>
                            <span class="mu-warehouse-hint"><i class="fa-solid fa-hand-pointer" aria-hidden="true"></i> Click an item to select it</span>
                        </div>
                        <?php if (!empty($vaultSummary['vaults']) && is_array($vaultSummary['vaults'])): ?>
                            <div class="mu-vault-tabs" role="tablist" aria-label="Warehouse Vaults" style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px;">
                                <?php foreach ($vaultSummary['vaults'] as $vInfo):
                                    $vIdx = (int)($vInfo['vault_number'] ?? 0);
                                    $isActiveVault = ($vIdx === (int)($selectedVault ?? 0));
                                ?>
                                    <a href="<?php echo $esc($marketBaseUrl . '/?tab=sell&vault=' . $vIdx); ?>"
                                       class="btn btn-xs <?php echo $isActiveVault ? 'btn-primary' : 'btn-default'; ?>"
                                       role="tab"
                                       aria-selected="<?php echo $isActiveVault ? 'true' : 'false'; ?>">
                                        <i class="fa-solid fa-box-open" aria-hidden="true"></i>
                                        Vault #<?php echo $vIdx; ?>
                                        <?php if (!empty($vInfo['is_active'])): ?>
                                            <span class="badge">Active</span>
                                        <?php endif; ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="mu-warehouse-grid" style="--grid-cols: <?php echo (int)($storageGrid['width'] ?? 8); ?>; --grid-rows: <?php echo (int)($storageGrid['height'] ?? 15); ?>;">
                            <?php
                            $gridW = (int)($storageGrid['width'] ?? 8);
                            $gridH = (int)($storageGrid['height'] ?? 15);
                            $totalCells = $gridW * $gridH;
                            for ($i = 0; $i < $totalCells; $i++):
                                $cCol = ($i % $gridW) + 1;
                                $cRow = (int)floor($i / $gridW) + 1;
                            ?>
                                <div class="mu-grid-cell" style="grid-column: <?php echo $cCol; ?>; grid-row: <?php echo $cRow; ?>;" data-cell-idx="<?php echo $i; ?>"></div>
                            <?php endfor; ?>

                            <?php foreach ($storageGrid['items'] as $slot => $item):
                                $colStart = (int)$item['x'] + 1;
                                $colSpan = (int)$item['width'];
                                $rowStart = (int)$item['y'] + 1;
                                $rowSpan = (int)$item['height'];
                                $quality = $item['quality'] ?? 'normal';
                                $isEligible = !empty($item['is_eligible']);
                            ?>
                                <div class="mu-grid-item quality-<?php echo $esc($quality); ?><?php echo $isEligible ? '' : ' mu-ineligible'; ?>"
                                    style="grid-column: <?php echo $colStart; ?> / span <?php echo $colSpan; ?>; grid-row: <?php echo $rowStart; ?> / span <?php echo $rowSpan; ?>;"
                                    data-slot="<?php echo (int)$slot; ?>"
                                    data-name="<?php echo $esc($item['full_name']); ?>"
                                    data-eligible="<?php echo $isEligible ? '1' : '0'; ?>"
                                    data-reason="<?php echo $esc($item['ineligible_reason'] ?? ''); ?>"
                                    data-serial="<?php echo $esc($item['serial_hex']); ?>"
                                    data-level="<?php echo (int)$item['level']; ?>"
                                    data-image="<?php echo $esc($item['image'] ?? ''); ?>" data-image-asset="<?php echo $esc(json_encode($item['image_asset']??[])); ?>"
                                    tabindex="0">
                                    <div class="mu-grid-item-inner">
                                        <?php if (!empty($item['image'])): ?>
                                            <img src="<?php echo $esc($item['image']); ?>" alt="" class="mu-grid-item-thumb" loading="lazy"<?php echo \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::attributes(($item['image_asset']??[])); ?>>
                                        <?php endif; ?>
                                        <span class="mu-item-label"><?php echo $esc($item['name']); ?></span>
                                    </div>
                                    <?php echo $renderTooltip($item); ?>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="mu-warehouse-legend">
                            <span class="legend-item"><span class="legend-color quality-normal"></span> Normal</span>
                            <span class="legend-item"><span class="legend-color quality-excellent"></span> Excellent</span>
                            <span class="legend-item"><span class="legend-color quality-ancient"></span> Ancient</span>
                            <span class="legend-item"><span class="legend-color mu-ineligible-sample"></span> Ineligible (No Serial)</span>
                        </div>
                    </div>

                    <!-- Right: Listing Form -->
                    <div class="mu-listing-form-container">
                        <div class="mu-listing-panel">
                            <h4><i class="fa-solid fa-tag" aria-hidden="true"></i> List Item for Sale</h4>

                            <div id="muNoSelectionNotice" class="mu-no-selection">
                                <i class="fa-solid fa-arrow-left-long" aria-hidden="true"></i>
                                <p>Select an item from the warehouse grid to configure its listing.</p>
                            </div>

                            <div id="muIneligibleNotice" class="mu-ineligible-warning" style="display:none;">
                                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                                <strong id="muIneligibleReasonText">This item cannot be listed.</strong>
                            </div>

                            <form id="muListingForm" method="post" action="<?php echo $esc($marketTabUrl('sell') . '&vault=' . (int)($selectedVault ?? 0)); ?>" style="display:none;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="market_action" value="list">
                                <input type="hidden" name="slot" id="muSelectedSlot" value="">
                                <input type="hidden" name="vault_number" value="<?php echo (int)($selectedVault ?? 0); ?>">
                                <input type="hidden" name="return_tab" value="sell">

                                <div class="mu-selected-item-preview">
                                    <div id="muSelectedItemImgBox" class="mu-selected-item-imgbox" style="display:none;">
                                        <img id="muSelectedItemImg" src="" alt="">
                                    </div>
                                    <div class="mu-selected-item-text">
                                        <strong id="muSelectedItemTitle">-</strong>
                                        <small id="muSelectedItemSerial">-</small>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label for="muListPrice"><i class="fa-solid fa-money-bill-wave" aria-hidden="true"></i> Sale Price</label>
                                    <input type="number" id="muListPrice" name="price" class="form-control"
                                        min="<?php echo (int)$marketConfig['min_price']; ?>"
                                        max="<?php echo (int)$marketConfig['max_price']; ?>"
                                        value="1000000" required>
                                </div>

                                <div class="form-group">
                                    <label for="muListCurrency"><i class="fa-solid fa-coins" aria-hidden="true"></i> Currency</label>
                                    <select id="muListCurrency" name="currency" class="form-control">
                                        <?php foreach (($marketConfig['allowed_currencies'] ?? []) as $curr): ?>
                                            <option value="<?php echo $esc($curr); ?>"><?php echo $esc($curr); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="muListDuration"><i class="fa-solid fa-clock" aria-hidden="true"></i> Duration</label>
                                    <select id="muListDuration" name="duration" class="form-control">
                                        <option value="1">1 Day</option>
                                        <option value="3">3 Days</option>
                                        <option value="7" selected>7 Days (Standard)</option>
                                        <option value="14">14 Days</option>
                                        <option value="30">30 Days</option>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="muListPin"><i class="fa-solid fa-lock" aria-hidden="true"></i> Private Listing PIN (Optional)</label>
                                    <input type="password" id="muListPin" name="pin" class="form-control" maxlength="32" placeholder="Leave empty for public listing" autocomplete="off">
                                    <small class="form-text text-muted">If set, buyers must enter this PIN to purchase your item.</small>
                                </div>

                                <!-- Fee & Payout calculation box -->
                                <div class="mu-payout-box" data-fee-percent="<?php echo (int)($marketConfig['fee_percent'] ?? 5); ?>">
                                    <div class="mu-payout-row">
                                        <span>Market Commission (<?php echo (int)($marketConfig['fee_percent'] ?? 5); ?>%):</span>
                                        <span id="muCalculatedFee">0</span>
                                    </div>
                                    <div class="mu-payout-row mu-payout-total">
                                        <span>Your Payout upon Sale:</span>
                                        <strong id="muCalculatedPayout" class="mu-price-highlight">0</strong>
                                    </div>
                                </div>

                                <?php if (!empty($isOnline)): ?>
                                    <div class="mu-submit-disabled-notice">
                                        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                                        Disconnect from the game server to list this item.
                                    </div>
                                    <button type="submit" class="btn btn-primary btn-block" disabled>List Item for Sale</button>
                                <?php else: ?>
                                    <button type="submit" class="btn btn-primary btn-block">
                                        <i class="fa-solid fa-check" aria-hidden="true"></i> List Item on Marketplace
                                    </button>
                                <?php endif; ?>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </section>

    <!-- TAB 3: MY LISTINGS & HISTORY -->
    <?php elseif ($activeTab === 'my_listings'): ?>
        <section class="mu-market-section" id="market-my-listings">
            <!-- Active Listings -->
            <div class="mu-history-card">
                <h3><i class="fa-solid fa-boxes-packing" aria-hidden="true"></i> Your Active Listings (<?php echo count($myActiveListings); ?>)</h3>
                <?php if (empty($myActiveListings)): ?>
                    <p class="mu-history-empty">You have no active items listed on the marketplace.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table mu-market-table">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th>Serial</th>
                                    <th>Price</th>
                                    <th>Fee</th>
                                    <th>Your Payout</th>
                                    <th>Type</th>
                                    <th>Expires (UTC)</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($myActiveListings as $listing):
                                    $formatted = $marketApplication->formatItemDetails($listing['item']);
                                    $qualityClass = $formatted['quality'] ?? 'normal';
                                ?>
                                    <tr>
                                        <td>
                                            <div class="mu-table-item-cell">
                                                <?php if (!empty($formatted['image'])): ?>
                                                    <img src="<?php echo $esc($formatted['image']); ?>" alt="" class="mu-table-thumb" loading="lazy"<?php echo \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::attributes(($formatted['image_asset']??[])); ?>>
                                                <?php endif; ?>
                                                <span class="mu-table-item quality-<?php echo $esc($qualityClass); ?>">
                                                    <?php echo $esc($formatted['full_name']); ?>
                                                </span>
                                                <?php echo $renderTooltip($formatted); ?>
                                            </div>
                                        </td>
                                        <td><code><?php echo $esc($formatted['serial_hex']); ?></code></td>
                                        <td><strong><?php echo number_format($listing['price']) . ' ' . $esc($listing['currency']); ?></strong></td>
                                        <td><?php echo (int)$listing['fee_percent']; ?>%</td>
                                        <td class="mu-price-highlight"><?php echo number_format($listing['seller_payout']) . ' ' . $esc($listing['currency']); ?></td>
                                        <td>
                                            <?php if (!empty($listing['is_private'])): ?>
                                                <span class="badge badge-warning"><i class="fa-solid fa-lock" aria-hidden="true"></i> PIN</span>
                                            <?php else: ?>
                                                <span class="badge badge-secondary">Public</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo $esc($listing['expires_at']); ?></td>
                                        <td>
                                            <form method="post" action="<?php echo $esc($marketTabUrl('my_listings')); ?>" style="display:inline;" onsubmit="return confirm('Cancel this listing and restore the item to your warehouse?');">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="market_action" value="cancel">
                                                <input type="hidden" name="listing_id" value="<?php echo (int)$listing['id']; ?>">
                                                <input type="hidden" name="return_tab" value="my_listings">
                                                <button type="submit" class="btn btn-outline-danger btn-sm"<?php echo !empty($isOnline) ? ' disabled title="Disconnect game account to cancel"' : ''; ?>>
                                                    <i class="fa-solid fa-ban" aria-hidden="true"></i> Cancel
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Expired Listings (Reclaim) -->
            <?php if (!empty($myExpiredListings)): ?>
                <div class="mu-history-card mu-card-expired">
                    <h3><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Expired Items (Action Required: <?php echo count($myExpiredListings); ?>)</h3>
                    <p class="text-muted"><small>These items reached their duration without being sold. Reclaim them to return them to your warehouse.</small></p>
                    <div class="table-responsive">
                        <table class="table mu-market-table">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th>Serial</th>
                                    <th>Listed Price</th>
                                    <th>Expired At</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($myExpiredListings as $listing):
                                    $formatted = $marketApplication->formatItemDetails($listing['item']);
                                ?>
                                    <tr>
                                        <td><div class="mu-table-item-cell"><?php if (!empty($formatted['image'])): ?><img src="<?php echo $esc($formatted['image']); ?>" alt="" class="mu-table-thumb" loading="lazy"<?php echo \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::attributes(($formatted['image_asset']??[])); ?>><?php endif; ?><span class="mu-table-item"><?php echo $esc($formatted['full_name']); ?></span><?php echo $renderTooltip($formatted); ?></div></td>
                                        <td><code><?php echo $esc($formatted['serial_hex']); ?></code></td>
                                        <td><?php echo number_format($listing['price']) . ' ' . $esc($listing['currency']); ?></td>
                                        <td><?php echo $esc($listing['expires_at']); ?></td>
                                        <td>
                                            <form method="post" action="<?php echo $esc($marketTabUrl('my_listings')); ?>" style="display:inline;">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="market_action" value="reclaim">
                                                <input type="hidden" name="listing_id" value="<?php echo (int)$listing['id']; ?>">
                                                <input type="hidden" name="return_tab" value="my_listings">
                                                <button type="submit" class="btn btn-success btn-sm"<?php echo !empty($isOnline) ? ' disabled title="Disconnect game account to reclaim"' : ''; ?>>
                                                    <i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Reclaim to Warehouse
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Sales History -->
            <div class="mu-history-card">
                <h3><i class="fa-solid fa-receipt" aria-hidden="true"></i> Completed Sales (<?php echo count($mySoldListings); ?>)</h3>
                <?php if (empty($mySoldListings)): ?>
                    <p class="mu-history-empty">You have not completed any sales yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table mu-market-table">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th>Buyer</th>
                                    <th>Sale Price</th>
                                    <th>Commission</th>
                                    <th>Payout Credited</th>
                                    <th>Date (UTC)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($mySoldListings as $listing):
                                    $formatted = $marketApplication->formatItemDetails($listing['item']);
                                ?>
                                    <tr>
                                        <td><div class="mu-table-item-cell"><?php if (!empty($formatted['image'])): ?><img src="<?php echo $esc($formatted['image']); ?>" alt="" class="mu-table-thumb" loading="lazy"<?php echo \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::attributes(($formatted['image_asset']??[])); ?>><?php endif; ?><span class="mu-table-item"><?php echo $esc($formatted['full_name']); ?></span><?php echo $renderTooltip($formatted); ?></div></td>
                                        <td><i class="fa-solid fa-user-check" aria-hidden="true"></i> <?php echo $esc($listing['buyer']); ?></td>
                                        <td><?php echo number_format($listing['price']) . ' ' . $esc($listing['currency']); ?></td>
                                        <td><?php echo (int)$listing['fee_percent']; ?>%</td>
                                        <td class="mu-price-highlight">+<?php echo number_format($listing['seller_payout']) . ' ' . $esc($listing['currency']); ?></td>
                                        <td><?php echo $esc($listing['sold_at']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Purchases History -->
            <div class="mu-history-card">
                <h3><i class="fa-solid fa-bag-shopping" aria-hidden="true"></i> Purchase History (<?php echo count($myPurchases); ?>)</h3>
                <?php if (empty($myPurchases)): ?>
                    <p class="mu-history-empty">You have not made any marketplace purchases yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table mu-market-table">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th>Seller</th>
                                    <th>Price Paid</th>
                                    <th>Date (UTC)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($myPurchases as $purchase):
                                    $formatted = $marketApplication->formatItemDetails($purchase['item']);
                                ?>
                                    <tr>
                                        <td><div class="mu-table-item-cell"><?php if (!empty($formatted['image'])): ?><img src="<?php echo $esc($formatted['image']); ?>" alt="" class="mu-table-thumb" loading="lazy"<?php echo \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::attributes(($formatted['image_asset']??[])); ?>><?php endif; ?><span class="mu-table-item"><?php echo $esc($formatted['full_name']); ?></span><?php echo $renderTooltip($formatted); ?></div></td>
                                        <td><i class="fa-solid fa-user-tag" aria-hidden="true"></i> <?php echo $esc($purchase['seller']); ?></td>
                                        <td class="mu-price-highlight"><?php echo number_format($purchase['price']) . ' ' . $esc($purchase['currency']); ?></td>
                                        <td><?php echo $esc($purchase['sold_at']); ?></td>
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

