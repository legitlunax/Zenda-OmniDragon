<?php
if (!defined('access')) exit;

$esc = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$warehouseBaseUrl = __BASE_URL__ . 'usercp/warehouse/';
// The destinations the page offers. A page that offers none shows no link.
$warehouseDestinations = is_array($warehouseDestinations ?? null) ? $warehouseDestinations : [];
$activeInGameVault = (int)($vaultSummary['active_vault'] ?? 0);
$currentVault = (int)($selectedVault ?? 0);
$gridW = max(1, min(16, (int)($vaultInspection['width'] ?? 8)));
$gridH = max(1, min(60, (int)($vaultInspection['height'] ?? 15)));
$vaultItems = $vaultInspection['items'] ?? [];
$freeSlots = (int)($vaultInspection['free_slots'] ?? ($gridW * $gridH));
$totalSlots = (int)($vaultInspection['total_slots'] ?? ($gridW * $gridH));
$vaultMoney = (int)($vaultInspection['money'] ?? 0);
$isLocked = !empty($vaultInspection['locked']);

$warehouseHero=\WebEngine\Backend\PublicSite\Presentation::instance()->heroCopy('warehouse');
$marketCss = is_file(__PATH_TEMPLATE_ROOT__ . 'css/item-market.css') ? __PATH_TEMPLATE_CSS__ . 'item-market.css' : __BASE_URL__ . 'templates/default/css/item-market.css';
$commerceCss = is_file(__PATH_TEMPLATE_ROOT__ . 'css/commerce.css') ? __PATH_TEMPLATE_CSS__ . 'commerce.css' : __BASE_URL__ . 'templates/default/css/commerce.css';
$marketJs = is_file(__PATH_TEMPLATE_ROOT__ . 'js/item-market.js') ? __PATH_TEMPLATE_JS__ . 'item-market.js' : __BASE_URL__ . 'templates/default/js/item-market.js';
?>
<link rel="stylesheet" href="<?php echo $esc($commerceCss); ?>">
<link rel="stylesheet" href="<?php echo $esc($marketCss); ?>">

<div class="mu-market-wrapper" data-multi-warehouse>
    <!-- Hero Header -->
    <header class="mu-market-hero">
        <div class="mu-market-hero-content">
            <span class="mu-market-badge"><i class="fa-solid fa-vault" aria-hidden="true"></i> <?php echo $esc($warehouseHero['badge']); ?></span>
            <h2><i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i> <?php echo $esc($warehouseHero['title']); ?></h2>
            <p><?php echo $esc($warehouseHero['lead']); ?></p>
        </div>
        <div class="mu-market-hero-status">
            <?php if (!empty($isOnline)): ?>
                <div class="mu-status-box mu-status-warning">
                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                    <div>
                        <strong><?php echo $esc($warehouseHero['online']); ?></strong>
                        <small><?php echo $esc($warehouseHero['online_hint']); ?></small>
                    </div>
                </div>
            <?php else: ?>
                <div class="mu-status-box mu-status-ready">
                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                    <div>
                        <strong><?php echo $esc($warehouseHero['offline']); ?></strong>
                        <small><?php echo $esc($warehouseHero['offline_hint']); ?><?php echo $activeInGameVault; ?></small>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </header>

    <!-- Warehouse Section Layout -->
    <section class="mu-market-section">
        <div class="mu-sell-layout">
            <!-- Left: Authentic MU 8x15 Warehouse Grid Frame -->
            <div class="mu-warehouse-container">
                <div class="mu-warehouse-header">
                    <h4>
                        <i class="fa-solid fa-vault" aria-hidden="true"></i>
                        Main Warehouse
                        <?php if ($currentVault === $activeInGameVault): ?>
                            <span class="badge mu-badge-in-game">Active In-Game</span>
                        <?php endif; ?>
                        <?php if ($isLocked): ?>
                            <span class="badge badge-warning"><i class="fa-solid fa-lock" aria-hidden="true"></i> Locked</span>
                        <?php endif; ?>
                    </h4>
                    <span class="mu-warehouse-hint">
                        <i class="fa-solid fa-hand-pointer" aria-hidden="true"></i> Click an item to inspect &middot; Free: <strong><?php echo $freeSlots; ?> / <?php echo $totalSlots; ?></strong>
                    </span>
                </div>

                <?php if (!empty($vaultInspection['error'])): ?>
                    <div class="alert alert-warning"><?php echo $esc($vaultInspection['error']); ?></div>
                <?php endif; ?>

                <!-- Authentic Grid Surface -->
                <div class="mu-warehouse-grid" style="--grid-cols: <?php echo $gridW; ?>; --grid-rows: <?php echo $gridH; ?>;">
                    <?php
                    $totalCells = $gridW * $gridH;
                    for ($i = 0; $i < $totalCells; $i++):
                        // Every cell takes its place in the grid. A cell
                        // without a place is placed by the grid itself, and
                        // the items already own the cells they cover: the
                        // remaining cells would fall out of the grid and
                        // pile up under the inventory as a second, squeezed
                        // block of stripes.
                        $cellCol = ($i % $gridW) + 1;
                        $cellRow = (int)floor($i / $gridW) + 1;
                    ?>
                        <div class="mu-grid-cell" style="grid-column: <?php echo $cellCol; ?>; grid-row: <?php echo $cellRow; ?>;" data-cell-idx="<?php echo $i; ?>"></div>
                    <?php endfor; ?>

                    <?php foreach ($vaultItems as $slot => $item):
                        $colStart = (int)($item['x'] ?? 0) + 1;
                        $colSpan = max(1, (int)($item['width'] ?? 1));
                        $rowStart = (int)($item['y'] ?? 0) + 1;
                        $rowSpan = max(1, (int)($item['height'] ?? 1));
                        $quality = $item['quality'] ?? 'normal';
                        $rawOrItem = is_array($item['item'] ?? null) ? $item['item'] : null;
                        $tooltipHtml = (isset($itemApi) && is_array($rawOrItem))
                            ? $itemApi->tooltipHtml($rawOrItem)
                            : '';
                        $serialHex = (string)($item['serial_hex'] ?? 'N/A');
                        $durability = (int)($item['durability'] ?? 255);
                        $itemFullName = (string)($item['full_name'] ?? $item['name'] ?? 'Item');
                    ?>
                        <div class="mu-grid-item quality-<?php echo $esc($quality); ?>"
                             style="grid-column: <?php echo $colStart; ?> / span <?php echo $colSpan; ?>; grid-row: <?php echo $rowStart; ?> / span <?php echo $rowSpan; ?>;"
                             data-slot="<?php echo (int)$slot; ?>"
                             data-name="<?php echo $esc($itemFullName); ?>"
                             data-quality="<?php echo $esc($quality); ?>"
                             data-serial="<?php echo $esc($serialHex); ?>"
                             data-durability="<?php echo $durability; ?>"
                             data-width="<?php echo $colSpan; ?>"
                             data-height="<?php echo $rowSpan; ?>"
                             data-x="<?php echo (int)($item['x'] ?? 0); ?>"
                             data-y="<?php echo (int)($item['y'] ?? 0); ?>"
                             data-image="<?php echo $esc($item['image'] ?? ''); ?>"
                             tabindex="0"
                             role="button"
                             aria-label="<?php echo $esc($itemFullName); ?>">
                            <div class="mu-grid-item-inner">
                                <?php if (!empty($item['image'])): ?>
                                    <img src="<?php echo $esc($item['image']); ?>" alt="" class="mu-grid-item-thumb" loading="lazy">
                                <?php endif; ?>
                                <span class="mu-item-label"><?php echo $esc($item['name'] ?? 'Item'); ?></span>
                            </div>
                            <?php echo $tooltipHtml; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Warehouse Rarity Legend -->
                <div class="mu-warehouse-legend">
                    <span class="legend-item"><span class="legend-color quality-normal"></span> Normal</span>
                    <span class="legend-item"><span class="legend-color quality-excellent"></span> Excellent</span>
                    <span class="legend-item"><span class="legend-color quality-ancient"></span> Ancient</span>
                    <span class="legend-item"><span class="legend-color quality-socket"></span> Socket</span>
                    <span class="legend-item"><span class="legend-color quality-harmony"></span> Harmony</span>
                    <span class="legend-item"><span class="legend-color" style="background:#facc15;"></span> Selected</span>
                </div>
            </div>

            <!-- Right: Interactive Item Inspection & Vault Metadata -->
            <div class="mu-listing-form-container">
                <!-- Item Inspector Panel -->
                <div class="mu-listing-panel mu-inspector-panel" id="muWarehouseInspector">
                    <h4><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Item Inspection</h4>

                    <!-- Default Empty State -->
                    <div id="muInspectorEmpty" class="mu-select-prompt">
                        <i class="fa-solid fa-hand-pointer mu-prompt-icon" aria-hidden="true"></i>
                        <h5>No Item Selected</h5>
                        <p>Click on any item in your main warehouse to inspect its complete MU Online attributes, serial, durability, and quick transfer actions.</p>
                    </div>

                    <!-- Selected Item Active State -->
                    <div id="muInspectorContent" style="display:none;">
                        <div class="mu-inspector-card">
                            <div id="muInspectorImgBox" class="mu-inspector-img-box">
                                <img id="muInspectorImg" src="" alt="" class="mu-inspector-img">
                            </div>
                            <div>
                                <h4 id="muInspectorName" class="mu-inspector-title">Item Name</h4>
                                <div class="mu-inspector-badges">
                                    <span class="badge mu-inspector-badge" id="muInspectorSlotBadge">Slot #0</span>
                                    <span class="badge mu-inspector-badge" id="muInspectorSizeBadge">1x1</span>
                                    <span class="badge mu-inspector-badge mu-inspector-badge-mono" id="muInspectorSerialBadge">Serial</span>
                                </div>
                            </div>
                        </div>

                        <!-- Rendered Tooltip Box -->
                        <div id="muInspectorTooltipBox" class="mu-inspector-tooltip-box"></div>

                        <!-- Quick Actions for Selected Item -->
                        <div class="mu-inspector-actions">
                            <?php if (isset($warehouseDestinations['itemmarket'])): ?>
                                <a id="muInspectMarketBtn" href="<?php echo $esc($warehouseDestinations['itemmarket']); ?>" class="btn btn-primary btn-block">
                                    <i class="fa-solid fa-tag" aria-hidden="true"></i> Sell this Item on Market
                                </a>
                            <?php endif; ?>
                            <?php if (isset($warehouseDestinations['workshop'])): ?>
                                <a id="muInspectWorkshopBtn" href="<?php echo $esc($warehouseDestinations['workshop']); ?>" class="btn btn-default btn-block">
                                    <i class="fa-solid fa-hammer" aria-hidden="true"></i> Use this Item in Workshop
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Vault Metadata & Settings Card -->
                <div class="mu-listing-panel">
                    <h4><i class="fa-solid fa-sliders" aria-hidden="true"></i> Main Warehouse Overview</h4>
                    <div class="mu-payout-box mu-inspector-tooltip-box">
                        <div class="mu-payout-row">
                            <span>Items Stored:</span>
                            <strong><?php echo count($vaultItems); ?> items</strong>
                        </div>
                        <div class="mu-payout-row">
                            <span>Free Grid Cells:</span>
                            <strong><?php echo $freeSlots; ?> / <?php echo $totalSlots; ?> cells</strong>
                        </div>
                        <div class="mu-payout-row">
                            <span>Stored Money:</span>
                            <strong><?php echo number_format($vaultMoney); ?> Zen</strong>
                        </div>
                        <div class="mu-payout-row">
                            <span>In-Game State:</span>
                            <strong>
                                <?php if ($currentVault === $activeInGameVault): ?>
                                    <span class="mu-badge-in-game"><i class="fa-solid fa-circle-check"></i> Active in Game</span>
                                <?php else: ?>
                                    <span class="mu-badge-secondary">Not the active in-game warehouse</span>
                                <?php endif; ?>
                            </strong>
                        </div>
                    </div>

                    <?php if ($currentVault !== $activeInGameVault): ?>
                        <form method="post" action="<?php echo $esc($warehouseBaseUrl); ?>" style="margin-bottom:12px;">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="warehouse_action" value="switch_vault">
                            <input type="hidden" name="vault_number" value="<?php echo $currentVault; ?>">
                            <button type="submit" class="btn btn-success btn-block" <?php echo !empty($isOnline) ? 'disabled' : ''; ?>>
                                <i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i> Set Main Warehouse as Active in Game
                            </button>
                            <?php if (!empty($isOnline)): ?>
                                <small class="text-warning" style="display:block;margin-top:4px;text-align:center;">Disconnect your account to switch the active warehouse.</small>
                            <?php endif; ?>
                        </form>
                    <?php endif; ?>

                    <?php if (!empty($warehouseDestinations)): ?>
                        <hr class="mu-vault-divider">
                        <div class="mu-vault-actions">
                            <?php if (isset($warehouseDestinations['itemmarket'])): ?>
                                <a href="<?php echo $esc($warehouseDestinations['itemmarket']); ?>" class="btn btn-default btn-block">
                                    <i class="fa-solid fa-tags" aria-hidden="true"></i> Sell Items from Your Warehouse
                                </a>
                            <?php endif; ?>
                            <?php if (isset($warehouseDestinations['workshop'])): ?>
                                <a href="<?php echo $esc($warehouseDestinations['workshop']); ?>" class="btn btn-default btn-block">
                                    <i class="fa-solid fa-hammer" aria-hidden="true"></i> Use Your Warehouse in Workshop
                                </a>
                            <?php endif; ?>
                            <?php if (isset($warehouseDestinations['webshop'])): ?>
                                <a href="<?php echo $esc($warehouseDestinations['webshop']); ?>" class="btn btn-default btn-block">
                                    <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i> Deliver Webshop Purchases to Your Warehouse
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Interactive Warehouse Client Script -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    var items = document.querySelectorAll('.mu-warehouse-grid .mu-grid-item');
    var emptyBox = document.getElementById('muInspectorEmpty');
    var contentBox = document.getElementById('muInspectorContent');
    var nameEl = document.getElementById('muInspectorName');
    var imgBox = document.getElementById('muInspectorImgBox');
    var imgEl = document.getElementById('muInspectorImg');
    var slotBadge = document.getElementById('muInspectorSlotBadge');
    var sizeBadge = document.getElementById('muInspectorSizeBadge');
    var serialBadge = document.getElementById('muInspectorSerialBadge');
    var tooltipBox = document.getElementById('muInspectorTooltipBox');
    var marketBtn = document.getElementById('muInspectMarketBtn');
    var workshopBtn = document.getElementById('muInspectWorkshopBtn');

    var currentVault = <?php echo (int)$currentVault; ?>;
    // A destination whose module is disabled carries no address: the page
    // offers no link to it.
    var baseMarketUrl = <?php echo json_encode($warehouseDestinations['itemmarket'] ?? ''); ?>;
    var baseWorkshopUrl = <?php echo json_encode($warehouseDestinations['workshop'] ?? ''); ?>;

    items.forEach(function (el) {
        el.addEventListener('click', function () {
            items.forEach(function (i) { i.classList.remove('selected'); });
            el.classList.add('selected');

            var slot = el.dataset.slot || '0';
            var name = el.dataset.name || 'Item';
            var serial = el.dataset.serial || 'N/A';
            var w = el.dataset.width || '1';
            var h = el.dataset.height || '1';
            var x = el.dataset.x || '0';
            var y = el.dataset.y || '0';
            var quality = el.dataset.quality || 'normal';
            var img = el.dataset.image || '';

            if (emptyBox) emptyBox.style.display = 'none';
            if (contentBox) contentBox.style.display = 'block';

            if (nameEl) {
                nameEl.textContent = name;
                nameEl.className = 'quality-' + quality;
            }
            if (slotBadge) slotBadge.textContent = 'Slot #' + slot + ' (Col ' + (parseInt(x, 10) + 1) + ', Row ' + (parseInt(y, 10) + 1) + ')';
            if (sizeBadge) sizeBadge.textContent = w + 'x' + h;
            if (serialBadge) serialBadge.textContent = 'Serial: ' + serial;

            if (imgEl && imgBox) {
                if (img) {
                    imgEl.src = img;
                    imgBox.style.display = 'flex';
                } else {
                    imgBox.style.display = 'none';
                }
            }

            var tt = el.querySelector('.mu-item-tooltip');
            if (tooltipBox && tt) {
                tooltipBox.innerHTML = tt.outerHTML;
                var childTt = tooltipBox.querySelector('.mu-item-tooltip');
                if (childTt) {
                    childTt.style.display = 'block';
                    childTt.style.position = 'static';
                    childTt.style.opacity = '1';
                    childTt.style.visibility = 'visible';
                    childTt.style.transform = 'none';
                    childTt.style.pointerEvents = 'auto';
                }
            }

            if (marketBtn) marketBtn.href = baseMarketUrl + '&slot=' + encodeURIComponent(slot);
            if (workshopBtn) workshopBtn.href = baseWorkshopUrl + '&slot=' + encodeURIComponent(slot);
        });
    });
});
</script>
<script src="<?php echo $esc($marketJs); ?>" defer></script>
