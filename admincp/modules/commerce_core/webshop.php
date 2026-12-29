<?php
/**
 * Webshop tab of Commerce Core.
 *
 * Commerce Core prepared this data in Admin\Workspace::view(); this file only
 * renders it. Store forms post webshop_action back to the Commerce Core request,
 * which routes them through Admin\WebshopWorkspace.
 */
if (!defined('access') || access !== 'admincp') return;

$webshopWorkspace = new \WebEngine\Backend\Commerce\Admin\WebshopWorkspace($commerceCore);
$webshopSettings = $webshopWorkspace->settings();
$webshopView = is_array($commerceData['webshop'] ?? null) ? $commerceData['webshop'] : [];
$activeTab = (string)($commerceData['webshop_tab'] ?? 'overview');
$cfg = $webshopSettings;
$currChoices = (array)($webshopView['currencies'] ?? []);
$categoriesData = (array)($webshopView['categories'] ?? []);
$categoriesFlat = (array)($categoriesData['flat'] ?? []);
// The picture every category shows in the webshop catalog.
$categoryIconMap = \WebEngine\Backend\Commerce\Domain\Webshop\CategoryIcon::mapFor($categoriesFlat);
$stats = (array)($webshopView['stats'] ?? []);
$isWebshopActive = (bool)($webshopView['is_active'] ?? false);
$webshopService = $commerceCore->webshop();
$catalogService = $commerceCore->webshopCatalog();
$packageService = $commerceCore->itemPackages();
$catalogService->ensureInitialized();

$webshopBase = admincp_base('backend_commerce');
$tabUrl = static function (string $tab) use ($webshopBase): string {
    return $webshopBase . '&tab=webshop&webshop_tab=' . rawurlencode($tab);
};

try {

?>
<style>
.admin-ws-navbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    padding: 8px;
    background: #090d16;
    border: 1px solid #1e293b;
    border-radius: 12px;
    margin-bottom: 20px;
}
.admin-ws-nav-link {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 16px;
    background: #0f172a;
    border: 1px solid #334155;
    border-radius: 8px;
    color: #94a3b8 !important;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none !important;
    transition: all 0.2s ease-in-out;
    cursor: pointer;
}
.admin-ws-nav-link:hover {
    background: #1e293b;
    border-color: #475569;
    color: #f8fafc !important;
    transform: translateY(-1px);
}
.admin-ws-nav-link.active {
    background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);
    border-color: #38bdf8;
    color: #ffffff !important;
    box-shadow: 0 4px 14px rgba(2, 132, 199, 0.35);
}
.admin-ws-nav-link i {
    font-size: 13px;
    opacity: 0.9;
}
.admin-ws-nav-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: rgba(255, 255, 255, 0.2);
    color: inherit;
    font-size: 11px;
    font-weight: 700;
    padding: 2px 7px;
    border-radius: 9999px;
    line-height: 1;
    margin-left: 2px;
}
.admin-ws-nav-link:not(.active) .admin-ws-nav-badge {
    background: #1e293b;
    border: 1px solid #334155;
    color: #cbd5e1;
}
</style>

<div class="admin-webshop-workspace" style="display:grid;gap:20px;">
    <!-- Navigation Tabs -->
    <nav class="admin-ws-navbar" role="tablist">
        <a href="<?php echo admincfg_escape($tabUrl('overview')); ?>" class="admin-ws-nav-link <?php echo $activeTab === 'overview' ? 'active' : ''; ?>">
            <i class="fas fa-chart-pie" aria-hidden="true"></i>
            <span>Overview</span>
        </a>
        <a href="<?php echo admincfg_escape($tabUrl('items')); ?>" class="admin-ws-nav-link <?php echo $activeTab === 'items' ? 'active' : ''; ?>">
            <i class="fas fa-tags" aria-hidden="true"></i>
            <span>Catalog Items</span>
            <span class="admin-ws-nav-badge"><?php echo (int)$stats['items']; ?></span>
        </a>
        <a href="<?php echo admincfg_escape($tabUrl('maker')); ?>" class="admin-ws-nav-link <?php echo $activeTab === 'maker' ? 'active' : ''; ?>">
            <i class="fas fa-wand-magic-sparkles" aria-hidden="true"></i>
            <span>Custom Maker Workbench</span>
        </a>
        <a href="<?php echo admincfg_escape($tabUrl('packages')); ?>" class="admin-ws-nav-link <?php echo $activeTab === 'packages' ? 'active' : ''; ?>">
            <i class="fas fa-boxes-packing" aria-hidden="true"></i>
            <span>Packages</span>
            <span class="admin-ws-nav-badge"><?php echo (int)$stats['packages']; ?></span>
        </a>
        <a href="<?php echo admincfg_escape($tabUrl('categories')); ?>" class="admin-ws-nav-link <?php echo $activeTab === 'categories' ? 'active' : ''; ?>">
            <i class="fas fa-folder-tree" aria-hidden="true"></i>
            <span>Categories</span>
            <span class="admin-ws-nav-badge"><?php echo count($categoriesFlat); ?></span>
        </a>
        <a href="<?php echo admincfg_escape($tabUrl('orders')); ?>" class="admin-ws-nav-link <?php echo $activeTab === 'orders' ? 'active' : ''; ?>">
            <i class="fas fa-receipt" aria-hidden="true"></i>
            <span>Orders Log</span>
            <span class="admin-ws-nav-badge"><?php echo (int)$stats['orders']; ?></span>
        </a>
        <a href="<?php echo admincfg_escape($tabUrl('settings')); ?>" class="admin-ws-nav-link <?php echo $activeTab === 'settings' ? 'active' : ''; ?>">
            <i class="fas fa-sliders" aria-hidden="true"></i>
            <span>Settings &amp; Limits</span>
        </a>
    </nav>

    <?php if ($activeTab === 'overview'): ?>
        <!-- KPI Summary Cards -->
        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(200px, 1fr));gap:15px;">
            <div class="card admin-config-card" style="padding:15px;background:#1e293b;border-left:4px solid #38bdf8;">
                <span class="text-muted" style="font-size:0.8rem;text-transform:uppercase;">Catalog Items</span>
                <h3 style="margin:5px 0 0;font-size:1.8rem;color:#f8fafc;"><?php echo (int)$stats['items']; ?></h3>
            </div>
            <div class="card admin-config-card" style="padding:15px;background:#1e293b;border-left:4px solid #a855f7;">
                <span class="text-muted" style="font-size:0.8rem;text-transform:uppercase;">Active Categories</span>
                <h3 style="margin:5px 0 0;font-size:1.8rem;color:#f8fafc;"><?php echo (int)$stats['categories']; ?></h3>
            </div>
            <div class="card admin-config-card" style="padding:15px;background:#1e293b;border-left:4px solid #f59e0b;">
                <span class="text-muted" style="font-size:0.8rem;text-transform:uppercase;">Equipment Bundles</span>
                <h3 style="margin:5px 0 0;font-size:1.8rem;color:#f8fafc;"><?php echo (int)$stats['packages']; ?></h3>
            </div>
            <div class="card admin-config-card" style="padding:15px;background:#1e293b;border-left:4px solid #22c55e;">
                <span class="text-muted" style="font-size:0.8rem;text-transform:uppercase;">Orders Delivered</span>
                <h3 style="margin:5px 0 0;font-size:1.8rem;color:#f8fafc;"><?php echo (int)$stats['orders']; ?></h3>
            </div>
        </div>

        <!-- Revenue Summary by Dynamic Currency -->
        <div class="card admin-config-card">
            <div class="card-body" style="padding:20px;">
                <h3 style="margin-top:0;font-size:1.2rem;"><i class="fas fa-coins" aria-hidden="true"></i> Revenue by Dynamic Currency</h3>
                <?php if (empty($stats['revenue'])): ?>
                    <p class="text-muted">No orders processed yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Currency</th>
                                    <th>Total Revenue</th>
                                    <th>Orders Count</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($stats['revenue'] as $rev): ?>
                                    <tr>
                                        <td><span class="badge" style="background:#0284c7;color:#fff;"><?php echo admincfg_escape($rev['currency_code']); ?></span></td>
                                        <td><strong><?php echo number_format((int)$rev['total_revenue']); ?></strong></td>
                                        <td><?php echo number_format((int)$rev['order_count']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Module Status & General Settings -->
        <form method="post" action="<?php echo admincfg_escape($tabUrl('overview')); ?>" class="card admin-config-card">
            <div class="card-body" style="padding:20px;">
                <?php echo csrf_field(); ?>
                        <input type="hidden" name="commerce_complete" value="1">
                <input type="hidden" name="webshop_action" value="save_status">
                <h3 style="margin-top:0;font-size:1.2rem;"><i class="fas fa-toggle-on" aria-hidden="true"></i> Webshop Module Availability</h3>
                <p class="text-muted">Controls whether the player-facing Webshop is accessible via <code>/webshop</code> and <code>/usercp/webshop</code>.</p>
                <?php
                echo admincfg_field(
                    'active',
                    'Webshop Status',
                    'When disabled, visitors and players will see a module disabled notification.',
                    admincfg_select('active', ['1' => 'Enabled', '0' => 'Disabled'], $isWebshopActive ? '1' : '0', false)
                );
                ?>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save" aria-hidden="true"></i> Save Status</button>
            </div>
        </form>

        <!-- Catalog definitions have one owner; ordinary reads never seed. -->
        <div class="card admin-config-card">
            <div class="card-body" style="padding:20px;">
                <h3 style="margin-top:0;font-size:1.2rem;"><i class="fas fa-tags" aria-hidden="true"></i> Global catalog &amp; Webshop listings</h3>
                <p class="text-muted">Create definitions in Products &amp; packages, then select the Webshop channel and set its prices. Existing legacy data requires an explicit inventory and reviewed adoption; visiting this screen never creates products.</p>
                <a class="btn btn-default" href="<?php echo admincfg_escape($webshopBase . '&tab=products&products_tab=listings&channel=webshop'); ?>">Manage Webshop listings</a>
            </div>
        </div>

    <?php elseif ($activeTab === 'categories'): ?>
        <!-- Categories Management -->
        <div class="card admin-config-card">
            <div class="card-body" style="padding:20px;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px;">
                    <h3 style="margin:0;font-size:1.2rem;"><i class="fas fa-folder-tree" aria-hidden="true"></i> Webshop Categories</h3>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Icon</th>
                                <th>Name</th>
                                <th>Slug</th>
                                <th>Slot Type</th>
                                <th>Class Filter</th>
                                <th>Tier</th>
                                <th>Order</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($categoriesFlat as $cat): ?>
                                <tr>
                                    <td>#<?php echo (int)$cat['id']; ?></td>
                                    <td>
                                        <?php $catIcon = $categoryIconMap[(int)$cat['id']] ?? 'fa-solid fa-tag'; ?>
                                        <i class="<?php echo admincfg_escape($catIcon); ?>" style="color:#38bdf8;font-size:1.05rem;" title="<?php echo admincfg_escape((string)($cat['icon'] ?? '') ?: $catIcon); ?>"></i>
                                    </td>
                                    <td><strong><?php echo admincfg_escape($cat['name']); ?></strong></td>
                                    <td><code><?php echo admincfg_escape($cat['slug']); ?></code></td>
                                    <td><?php echo $cat['slot_type'] !== null ? 'Slot ' . (int)$cat['slot_type'] : 'All / Generic'; ?></td>
                                    <td><?php echo (int)$cat['class_filter'] === 0 ? 'All Classes' : 'Mask ' . (int)$cat['class_filter']; ?></td>
                                    <td>Tier <?php echo (int)$cat['tier']; ?></td>
                                    <td><?php echo (int)$cat['sort_order']; ?></td>
                                    <td>
                                        <span class="badge" style="background:<?php echo !empty($cat['is_enabled']) ? '#22c55e' : '#64748b'; ?>;color:#fff;">
                                            <?php echo !empty($cat['is_enabled']) ? 'Active' : 'Disabled'; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <form method="post" action="<?php echo admincfg_escape($tabUrl('categories')); ?>" style="display:inline-block;">
                                            <?php echo csrf_field(); ?>
                        <input type="hidden" name="commerce_complete" value="1">
                                            <input type="hidden" name="webshop_action" value="toggle_category">
                                            <input type="hidden" name="category_id" value="<?php echo (int)$cat['id']; ?>">
                                            <input type="hidden" name="enabled" value="<?php echo !empty($cat['is_enabled']) ? '0' : '1'; ?>">
                                            <button type="submit" class="btn btn-xs btn-default">
                                                <?php echo !empty($cat['is_enabled']) ? 'Disable' : 'Enable'; ?>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Add / Edit Category Form -->
        <form method="post" action="<?php echo admincfg_escape($tabUrl('categories')); ?>" class="card admin-config-card">
            <div class="card-body" style="padding:20px;">
                <?php echo csrf_field(); ?>
                        <input type="hidden" name="commerce_complete" value="1">
                <input type="hidden" name="webshop_action" value="save_category">
                <h3 style="margin-top:0;font-size:1.2rem;"><i class="fas fa-plus-circle" aria-hidden="true"></i> Create New Webshop Category</h3>
                <div class="admin-config-grid" style="display:grid;grid-template-columns:repeat(auto-fit, minmax(240px, 1fr));gap:15px;">
                    <?php
                    $wsCategoryIcons = [
                        'fa-khanda' => 'Weapon',
                        'fa-hammer' => 'Axe or mace',
                        'fa-crosshairs' => 'Bow',
                        'fa-wand-magic-sparkles' => 'Staff',
                        'fa-shield-halved' => 'Shield',
                        'fa-helmet-safety' => 'Helm',
                        'fa-vest' => 'Armour',
                        'fa-socks' => 'Pants',
                        'fa-mitten' => 'Gloves',
                        'fa-shoe-prints' => 'Boots',
                        'fa-feather' => 'Wings',
                        'fa-crown' => 'Cape',
                        'fa-ring' => 'Ring',
                        'fa-gem' => 'Jewel',
                        'fa-boxes-stacked' => 'Bundle',
                        'fa-layer-group' => 'Equipment set',
                        'fa-flask' => 'Potion',
                        'fa-scroll' => 'Scroll',
                        'fa-medal' => 'Medal',
                        'fa-star' => 'Event',
                        'fa-fire' => 'Fire',
                        'fa-snowflake' => 'Ice',
                        'fa-bolt' => 'Lightning',
                        'fa-dragon' => 'Dragon',
                        'fa-tag' => 'Generic',
                    ];
                    echo admincfg_field('name', 'Category Name', 'Visible name for players.', admincfg_input('name', '', 'text', ['required' => true, 'maxlength' => 80]));
                    echo admincfg_field('slug', 'Slug (optional)', 'Leave empty to auto-generate from name.', admincfg_input('slug', '', 'text', ['maxlength' => 80]));
                    echo '<div class="admin-config-field">'
                        . '<label for="wsCategoryIcon">Icon</label>'
                        . '<div style="display:flex;align-items:center;gap:8px;">'
                        . '<span id="wsIconPreview" style="flex:none;width:38px;height:38px;display:inline-flex;align-items:center;justify-content:center;border:1px solid #334155;border-radius:8px;background:#0f172a;color:#38bdf8;"><i class="fa-solid fa-tag" aria-hidden="true"></i></span>'
                        . '<input type="text" class="form-control" name="icon" id="wsCategoryIcon" list="wsCategoryIconList" maxlength="64" placeholder="fa-khanda" autocomplete="off">'
                        . '</div>'
                        . '<datalist id="wsCategoryIconList">'
                        . implode('', array_map(static function (string $icon, string $label): string {
                            return '<option value="' . admincfg_escape($icon) . '">' . admincfg_escape($label) . '</option>';
                        }, array_keys($wsCategoryIcons), array_values($wsCategoryIcons)))
                        . '</datalist>'
                        . '<p class="setting-description">The Font Awesome class the webshop catalog shows for this category. Leave it empty to derive the icon from the category itself.</p>'
                        . '</div>';
                    echo admincfg_field('tier', 'Tier', 'Category display tier level (1-5).', admincfg_input('tier', '1', 'number', ['min' => 1, 'max' => 10]));
                    echo admincfg_field('sort_order', 'Sort Order', 'Lower values appear first.', admincfg_input('sort_order', '0', 'number', ['min' => 0, 'max' => 9999]));
                    echo admincfg_field('is_enabled', 'Status', '', admincfg_select('is_enabled', ['1' => 'Enabled', '0' => 'Disabled'], '1', false));
                    ?>
                </div>
                <button type="submit" class="btn btn-primary" style="margin-top:15px;"><i class="fas fa-save" aria-hidden="true"></i> Save Category</button>
            </div>
        </form>
        <script>
        (function () {
            'use strict';
            var input = document.getElementById('wsCategoryIcon');
            var preview = document.getElementById('wsIconPreview');
            if (!input || !preview) return;
            function render() {
                var value = (input.value || '').trim().toLowerCase().replace(/[^a-z0-9\s-]/g, '');
                if (value !== '' && value.indexOf(' ') === -1) value = 'fa-solid ' + value;
                preview.innerHTML = '<i class="' + (value || 'fa-solid fa-tag') + '" aria-hidden="true"></i>';
            }
            input.addEventListener('input', render);
            input.addEventListener('change', render);
            render();
        })();
        </script>

    <?php elseif ($activeTab === 'items'): ?>
        <div class="card admin-config-card"><div class="card-body" style="padding:20px;">
            <h3>Catalog Items ? global Commerce Core catalog</h3>
            <p>Definitions and package members are managed once in Products &amp; packages. Webshop sells the same channel listings, prices and stock shown there. Removing a listing disables it; re-enabling preserves its identity and sales history.</p>
            <a class="btn btn-primary" href="<?php echo admincfg_escape($webshopBase . '&tab=products&products_tab=products'); ?>">Manage global products</a>
            <a class="btn btn-default" href="<?php echo admincfg_escape($webshopBase . '&tab=products&products_tab=listings&channel=webshop'); ?>">Manage Webshop listings</a>
        </div></div>
    <?php elseif ($activeTab === 'maker'): ?>
        <?php
        $makerGroup = isset($_GET['group']) ? max(0, min(15, (int)$_GET['group'])) : 0;
        $makerIndex = isset($_GET['index']) ? max(0, min(511, (int)$_GET['index'])) : 16;
        $makerLevel = isset($_GET['level']) ? max(0, min(15, (int)$_GET['level'])) : 13;
        $makerOption = isset($_GET['option']) ? max(0, min(28, (int)$_GET['option'])) : 16;
        $makerSkill = isset($_GET['skill']) ? (int)$_GET['skill'] : 1;
        $makerLuck = isset($_GET['luck']) ? (int)$_GET['luck'] : 1;
        $makerExc = isset($_GET['excellent']) ? (int)$_GET['excellent'] : 7;
        $makerAncient = isset($_GET['ancient']) ? (int)$_GET['ancient'] : 0;
        $makerHarmType = isset($_GET['harmony_type']) ? (int)$_GET['harmony_type'] : 0;
        $makerHarmLvl = isset($_GET['harmony_level']) ? (int)$_GET['harmony_level'] : 0;
        $maker380 = isset($_GET['option380']) ? (int)$_GET['option380'] : 0;
        $makerSockets = isset($_GET['sockets']) ? max(0, min(5, (int)$_GET['sockets'])) : 0;
        $makerPrice = isset($_GET['price']) ? max(0, (int)$_GET['price']) : 100;
        $makerCurr = (string)($_GET['currency'] ?? $catalogService->defaultCurrencyCode());

        try {
            $makerInitialPreview = $webshopService->previewTooltip([
                'custom_maker' => true,
                'group' => $makerGroup,
                'index' => $makerIndex,
                'level' => $makerLevel,
                'option' => $makerOption,
                'skill' => $makerSkill,
                'luck' => $makerLuck,
                'excellent' => $makerExc,
                'ancient' => $makerAncient,
                'harmony' => ['type' => $makerHarmType, 'level' => $makerHarmLvl],
                'option380' => $maker380,
                'sockets' => array_fill(0, $makerSockets, 254),
                'base_price' => $makerPrice,
                'currency_code' => $makerCurr,
            ]);
            $makerInitialTooltipHtml = $makerInitialPreview['tooltip_html'] ?? ($makerInitialPreview['html'] ?? '');
            $makerInitialPricing = $makerInitialPreview['pricing'] ?? [];
        } catch (\Throwable $e) {
            $makerInitialTooltipHtml = '<p class="text-muted" style="margin:0;">Preview not available for item (' . $makerGroup . ', ' . $makerIndex . ').</p>';
            $makerInitialPricing = ['total_price' => $makerPrice, 'currency_code' => $makerCurr];
        }

        $sectionLabels = [
            0 => 'Swords (Group 0)',
            1 => 'Axes (Group 1)',
            2 => 'Maces & Scepters (Group 2)',
            3 => 'Spears (Group 3)',
            4 => 'Bows & Crossbows (Group 4)',
            5 => 'Staffs (Group 5)',
            6 => 'Shields (Group 6)',
            7 => 'Helms (Group 7)',
            8 => 'Armor (Group 8)',
            9 => 'Pants (Group 9)',
            10 => 'Gloves (Group 10)',
            11 => 'Boots (Group 11)',
            12 => 'Wings & Jewels (Group 12)',
            13 => 'Misc & Consumables (Group 13)',
            14 => 'Rings & Pendants (Group 14)',
            15 => 'Event Items & Scrolls (Group 15)',
        ];
        ?>
        <div class="card admin-config-card" style="border:1px solid #334155;">
            <div class="card-body" style="padding:24px;">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px;border-bottom:1px solid #334155;padding-bottom:12px;">
                    <div>
                        <h3 style="margin:0;font-size:1.25rem;color:#f8fafc;">
                            <i class="fas fa-wand-magic-sparkles" style="color:#a855f7;"></i> Custom Item Maker Workbench &amp; Simulator
                        </h3>
                        <p class="text-muted" style="margin:4px 0 0;font-size:12px;">Simulate and test custom item upgrade combinations, verify Season tooltip formatting, and calculate live dynamic pricing weights.</p>
                    </div>
                </div>

                <div style="display:grid;grid-template-columns:minmax(0, 1fr) 360px;gap:24px;align-items:start;">
                    <!-- Workbench Form Controls -->
                    <form id="adminMakerWorkbenchForm" data-api-base="<?php echo admincfg_escape(__BASE_URL__ . 'api/v1/webshop'); ?>" data-default-currency="<?php echo admincfg_escape($catalogService->defaultCurrencyCode()); ?>" onsubmit="return false;">
                        <input type="hidden" name="custom_maker" value="1">
                        <div class="admin-config-grid" style="display:grid;grid-template-columns:repeat(auto-fit, minmax(200px, 1fr));gap:16px;">
                            <?php
                            $lvlOptions = [];
                            for ($l = 0; $l <= 15; $l++) { $lvlOptions[(string)$l] = '+' . $l; }
                            echo admincfg_field('group', 'Item Section (Group)', 'Select Season item section.', admincfg_select('group', $sectionLabels, (string)$makerGroup, false));
                            echo admincfg_field('index', 'Item Index', '0 to 511 index within the section.', admincfg_input('index', (string)$makerIndex, 'number', ['min' => 0, 'max' => 511, 'required' => true]));
                            echo admincfg_field('level', 'Upgrade Level', 'Level from +0 to +15.', admincfg_select('level', $lvlOptions, (string)$makerLevel, false));
                            echo admincfg_field('option', 'Additional Option', 'Additional option (+0 to +28).', admincfg_select('option', ['0' => '+0', '4' => '+4', '8' => '+8', '12' => '+12', '16' => '+16', '20' => '+20', '24' => '+24', '28' => '+28'], (string)$makerOption, false));
                            echo admincfg_field('skill', 'Weapon Skill', '', admincfg_select('skill', ['1' => 'Yes (Skill)', '0' => 'No (No Skill)'], (string)$makerSkill, false));
                            echo admincfg_field('luck', 'Luck Option', '', admincfg_select('luck', ['1' => 'Yes (+Luck)', '0' => 'No (No Luck)'], (string)$makerLuck, false));
                            echo admincfg_field('ancient', 'Ancient Type', '', admincfg_select('ancient', \WebEngine\Backend\Commerce\Domain\Items\AncientType::choices(), (string)$makerAncient, false));
                            echo admincfg_field('option380', '380 PvP Option', '', admincfg_select('option380', ['1' => 'Yes (PvP Pink)', '0' => 'No'], (string)$maker380, false));
                            echo admincfg_field('harmony_type', 'Harmony Type', '0 = None, 1..15 = Harmony opt.', admincfg_input('harmony_type', (string)$makerHarmType, 'number', ['min' => 0, 'max' => 15]));
                            echo admincfg_field('harmony_level', 'Harmony Level', '0 = None, 1..13 = Harmony lvl.', admincfg_input('harmony_level', (string)$makerHarmLvl, 'number', ['min' => 0, 'max' => 13]));
                            echo admincfg_field('sockets', 'Socket Slots', 'Number of socket slots (0-5).', admincfg_select('sockets', ['0' => 'No Sockets', '1' => '1 Socket Slot', '2' => '2 Socket Slots', '3' => '3 Socket Slots', '4' => '4 Socket Slots', '5' => '5 Socket Slots'], (string)$makerSockets, false));
                            echo admincfg_field('base_price', 'Base Item Price', 'Base price before upgrade multipliers.', admincfg_input('base_price', (string)$makerPrice, 'number', ['min' => 0, 'max' => 2000000000]));
                            echo admincfg_field('currency_code', 'Payment Currency', 'Currency for price calculation.', admincfg_select('currency_code', $currChoices, $makerCurr, false));
                            ?>
                        </div>

                        <!-- Excellent Options -->
                        <h4 style="margin:24px 0 12px;font-size:1.05rem;color:#22c55e;border-bottom:1px solid #1e293b;padding-bottom:6px;">
                            <i class="fas fa-star" aria-hidden="true"></i> Excellent Options Simulator
                        </h4>
                        <div class="panel panel-default" style="background:#0f172a;border:1px solid #1e293b;padding:12px 16px;border-radius:6px;">
                            <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(260px, 1fr));gap:8px;">
                                <label style="font-weight:normal;color:#94a3b8;cursor:pointer;">
                                    <input type="checkbox" name="exc_bits[]" value="1" <?php echo ($makerExc & 1) ? 'checked' : ''; ?>>
                                    <strong>Opt 1 (Bit 1):</strong> Mana Recovery +Mana/8 / Zen +40%
                                </label>
                                <label style="font-weight:normal;color:#94a3b8;cursor:pointer;">
                                    <input type="checkbox" name="exc_bits[]" value="2" <?php echo ($makerExc & 2) ? 'checked' : ''; ?>>
                                    <strong>Opt 2 (Bit 2):</strong> Life Recovery +Life/8 / Def Success Rate +10%
                                </label>
                                <label style="font-weight:normal;color:#94a3b8;cursor:pointer;">
                                    <input type="checkbox" name="exc_bits[]" value="4" <?php echo ($makerExc & 4) ? 'checked' : ''; ?>>
                                    <strong>Opt 3 (Bit 4):</strong> Attacking Speed +7 / Reflect Damage +5%
                                </label>
                                <label style="font-weight:normal;color:#94a3b8;cursor:pointer;">
                                    <input type="checkbox" name="exc_bits[]" value="8" <?php echo ($makerExc & 8) ? 'checked' : ''; ?>>
                                    <strong>Opt 4 (Bit 8):</strong> Increase Damage +2% / Damage Decrease +4%
                                </label>
                                <label style="font-weight:normal;color:#94a3b8;cursor:pointer;">
                                    <input type="checkbox" name="exc_bits[]" value="16" <?php echo ($makerExc & 16) ? 'checked' : ''; ?>>
                                    <strong>Opt 5 (Bit 16):</strong> Increase Damage +lvl/20 / Increase Mana +4%
                                </label>
                                <label style="font-weight:normal;color:#94a3b8;cursor:pointer;">
                                    <input type="checkbox" name="exc_bits[]" value="32" <?php echo ($makerExc & 32) ? 'checked' : ''; ?>>
                                    <strong>Opt 6 (Bit 32):</strong> Excellent Damage Rate +10% / Increase HP +4%
                                </label>
                            </div>
                        </div>

                        <div style="margin-top:20px;">
                            <button type="button" id="adminMakerSendToCatalogBtn" class="btn btn-success btn-lg">
                                <i class="fas fa-plus-circle" aria-hidden="true"></i> Add Configured Item to Webshop Catalog
                            </button>
                        </div>
                    </form>

                    <!-- Right Column: Sticky Live Tooltip & Pricing Breakdown -->
                    <div style="position:sticky;top:20px;">
                        <div class="panel panel-default" style="background:#0f172a;border:1px solid #334155;border-radius:8px;padding:18px;">
                            <h4 style="margin:0 0 10px;font-size:1.1rem;color:#f8fafc;display:flex;align-items:center;gap:8px;">
                                <i class="fas fa-eye" style="color:#a855f7;"></i> Workbench Season Tooltip
                            </h4>
                            <p class="text-muted" style="font-size:12px;margin-bottom:12px;">Live authentic MU Online tooltip rendered via server parser.</p>

                            <div style="text-align:center;margin-bottom:10px;"><img id="adminMakerItemImage" alt="Item" style="max-width:64px;max-height:64px;image-rendering:auto;"<?php echo ($makerInitialPreview['tooltip']['image'] ?? '') !== '' ? ' src="' . admincfg_escape((string)$makerInitialPreview['tooltip']['image']) . '"' : ''; ?>></div>
                            <div id="adminMakerTooltipContainer" class="admin-tooltip-preview" style="min-height:220px;background:#020617;border:1px solid #1e293b;border-radius:6px;padding:16px;display:flex;align-items:center;justify-content:center;margin-bottom:14px;">
                                <?php echo $makerInitialTooltipHtml; ?>
                            </div>

                            <div style="background:#1e293b;border-radius:6px;padding:14px;display:flex;flex-direction:column;gap:10px;">
                                <div style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #334155;padding-bottom:8px;">
                                    <span class="text-muted" style="font-size:12px;">Formula Pricing:</span>
                                    <strong id="adminMakerTotalPriceBadge" style="font-size:1.2rem;color:#38bdf8;">
                                        <?php echo number_format((int)($makerInitialPricing['total_price'] ?? $makerPrice)) . ' ' . admincfg_escape($makerCurr); ?>
                                    </strong>
                                </div>
                                <div style="display:flex;justify-content:space-between;align-items:center;">
                                    <span class="text-muted" style="font-size:12px;">Base Item Price:</span>
                                    <span id="adminMakerBasePriceBadge" style="font-size:12px;color:#94a3b8;"><?php echo number_format($makerPrice) . ' ' . admincfg_escape($makerCurr); ?></span>
                                </div>
                                <div style="display:flex;justify-content:space-between;align-items:center;">
                                    <span class="text-muted" style="font-size:12px;">Validation Status:</span>
                                    <span id="adminMakerValidBadge" class="badge" style="background:<?php echo !empty($makerInitialPreview['valid']) ? '#22c55e' : '#ef4444'; ?>;color:#fff;">
                                        <?php echo !empty($makerInitialPreview['valid']) ? 'Valid Season Config' : 'Invalid Config'; ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    <?php elseif ($activeTab === 'packages'): ?>
        <div class="card admin-config-card"><div class="card-body" style="padding:20px;">
            <h3>Packages ? global Commerce Core catalog</h3>
            <p>Definitions and package members are managed once in Products &amp; packages. Webshop sells the same channel listings, prices and stock shown there. Removing a listing disables it; re-enabling preserves its identity and sales history.</p>
            <a class="btn btn-primary" href="<?php echo admincfg_escape($webshopBase . '&tab=products&products_tab=packages'); ?>">Manage global packages</a>
            <a class="btn btn-default" href="<?php echo admincfg_escape($webshopBase . '&tab=products&products_tab=listings&channel=webshop'); ?>">Manage Webshop listings</a>
        </div></div>
    <?php elseif ($activeTab === 'orders'): ?>
        <!-- Orders Audit Log -->
        <?php
        $filterAcc = isset($_GET['account']) ? trim((string)$_GET['account']) : null;
        $orders = $webshopService->orderHistory($filterAcc, 50);
        ?>
        <div class="card admin-config-card">
            <div class="card-body" style="padding:20px;">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:15px;">
                    <h3 style="margin:0;font-size:1.2rem;"><i class="fas fa-receipt" aria-hidden="true"></i> Webshop Orders Audit Log</h3>
                    <form method="get" action="<?php echo admincfg_escape(__BASE_URL__ . 'admincp/'); ?>" style="display:flex;gap:8px;align-items:center;">
                        <input type="hidden" name="module" value="backend_commerce">
                        <input type="hidden" name="tab" value="webshop">
                        <input type="hidden" name="webshop_tab" value="orders">
                        <input type="text" name="account" value="<?php echo admincfg_escape($filterAcc ?? ''); ?>" placeholder="Filter by Account ID..." class="form-control" style="width:180px;">
                        <button type="submit" class="btn btn-default btn-sm">Filter</button>
                    </form>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Order UUID</th>
                                <th>Account</th>
                                <th>Character</th>
                                <th>Type</th>
                                <th>Price</th>
                                <th>Vault</th>
                                <th>Items</th>
                                <th>Status</th>
                                <th>Date (UTC)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $ord): ?>
                                <tr>
                                    <td><code><?php echo admincfg_escape(substr((string)$ord['order_uuid'], 0, 16)); ?>...</code></td>
                                    <td><strong><?php echo admincfg_escape($ord['account_id']); ?></strong></td>
                                    <td><?php echo admincfg_escape($ord['character_name'] ?? 'N/A'); ?></td>
                                    <td><span class="badge" style="background:#6366f1;color:#fff;"><?php echo admincfg_escape(strtoupper((string)$ord['order_type'])); ?></span></td>
                                    <td>
                                        <strong><?php echo number_format((int)$ord['total_price']); ?></strong>
                                        <span class="badge" style="background:#0284c7;color:#fff;"><?php echo admincfg_escape($ord['currency_code']); ?></span>
                                    </td>
                                    <td>Vault #<?php echo (int)$ord['vault_number']; ?></td>
                                    <td><?php echo (int)$ord['items_delivered']; ?> item(s)</td>
                                    <td><span class="badge" style="background:#22c55e;color:#fff;"><?php echo admincfg_escape($ord['status']); ?></span></td>
                                    <td><small class="text-muted"><?php echo admincfg_escape($ord['created_at']); ?></small></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php elseif ($activeTab === 'settings'): ?>
<?php $cfg = $webshopSettings; ?>
        <form method="post" action="<?php echo admincfg_escape($tabUrl('settings')); ?>" class="admin-webshop-settings-form">
            <?php echo csrf_field(); ?>
                        <input type="hidden" name="commerce_complete" value="1">
            <input type="hidden" name="webshop_action" value="save_settings">

            <!-- Card 1: General & Display Settings -->
            <div class="card admin-config-card" style="margin-bottom:20px;">
                <div class="card-body" style="padding:20px;">
                    <h3 style="margin-top:0;font-size:1.2rem;color:#38bdf8;"><i class="fas fa-sliders" aria-hidden="true"></i> General &amp; Display Settings</h3>
                    <p class="text-muted">Module availability, navigation toggles, page titles, and item pagination.</p>
                    <div class="admin-config-grid" style="display:grid;grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));gap:16px;">
                        <?php
                        echo admincfg_field('active', 'Webshop Public Status', 'Enables public /webshop route.', admincfg_select('active', ['1' => 'Enabled', '0' => 'Disabled'], (string)($cfg['active'] ?? '1'), false));
                        echo admincfg_field('usercp_active', 'UserCP Webshop Status', 'Enables /usercp/webshop menu and dashboard.', admincfg_select('usercp_active', ['1' => 'Enabled', '0' => 'Disabled'], (string)($cfg['usercp_active'] ?? '1'), false));
                        echo admincfg_field('shop_title', 'Webshop Title', 'Header title shown in hero banner.', admincfg_input('shop_title', (string)($cfg['shop_title'] ?? 'Webshop'), 'text', ['maxlength' => 80]));
                        echo admincfg_field('items_per_page', 'Catalog Items Per Page', 'Items per catalog page (6-100).', admincfg_input('items_per_page', (string)($cfg['items_per_page'] ?? '24'), 'number', ['min' => 6, 'max' => 100]));
                        foreach (['enable_catalog' => 'Item Catalog', 'enable_packages' => 'Item Sets & Bundles', 'enable_custom_maker' => 'Custom Item Maker'] as $featureKey => $featureLabel) {
                            $featureButtons = '<div class="btn-group" role="group" aria-label="' . admincfg_escape($featureLabel) . '">';
                            foreach (['1' => 'Enable', '0' => 'Disable'] as $featureValue => $featureAction) {
                                $selected = (string)($cfg[$featureKey] ?? '1') === (string)$featureValue;
                                $featureButtons .= '<label class="btn btn-' . ($selected ? 'primary' : 'default') . '"><input type="radio" name="' . $featureKey . '" value="' . $featureValue . '"' . ($selected ? ' checked' : '') . '> ' . $featureAction . '</label>';
                            }
                            $featureButtons .= '</div>';
                            echo admincfg_field($featureKey, $featureLabel, 'Controls visibility and access. Apply with Save Settings.', $featureButtons);
                        }
                        echo admincfg_field('highlight_featured', 'Spotlight Featured Items', 'Highlight featured items in catalog banner.', admincfg_select('highlight_featured', ['1' => 'Enabled', '0' => 'Disabled'], (string)($cfg['highlight_featured'] ?? '1'), false));
                        ?>
                    </div>
                    <div style="margin-top:14px;">
                        <?php
                        echo admincfg_field('shop_banner_text', 'Webshop Welcome Banner Text', 'Description text shown in webshop hero header.', admincfg_input('shop_banner_text', (string)($cfg['shop_banner_text'] ?? ''), 'text', ['maxlength' => 255]));
                        ?>
                    </div>
                </div>
            </div>

            <!-- Card 2: Currency source (Commerce Core owns the registry) -->
            <div class="card admin-config-card" style="margin-bottom:20px;">
                <div class="card-body" style="padding:20px;">
                    <h3 style="margin-top:0;font-size:1.2rem;color:#f59e0b;"><i class="fas fa-coins" aria-hidden="true"></i> Payment Currencies</h3>
                    <p class="text-muted">
                        Currencies are declared once in <strong>Commerce Core &rarr; Currencies</strong>, which registers every
                        native value and custom shop coin against the database and marks the store default. The Webshop
                        reads that registry, so it can never offer a currency the deployment has not registered.
                    </p>
                    <div class="admin-config-grid" style="display:grid;grid-template-columns:repeat(auto-fit, minmax(260px, 1fr));gap:16px;">
                        <?php
                        $commerceCurrenciesUrl = admincp_base('backend_commerce') . '&tab=currencies';
                        echo admincfg_field(
                            'commerce_currencies',
                            'Registered Currencies',
                            'Open the Commerce Core Currencies page to add, activate or change the store default.',
                            '<a class="btn btn-outline-warning btn-sm" href="' . admincfg_escape($commerceCurrenciesUrl) . '">'
                            . '<i class="fas fa-coins me-1" aria-hidden="true"></i> Manage currencies in Commerce Core</a>'
                        );
                        echo admincfg_field(
                            'commerce_active_currencies',
                            'Available to this store',
                            'Every currency below is active in Commerce Core and can price items, packages and the custom maker.',
                            $currChoices === []
                                ? '<span class="badge badge-secondary">No active currency is registered in Commerce Core yet.</span>'
                                : '<div>' . implode(' ', array_map(
                                    static function (string $label): string {
                                        return '<span class="badge badge-warning">' . admincfg_escape($label) . '</span>';
                                    },
                                    array_values($currChoices)
                                )) . '</div>'
                        );
                        ?>
                    </div>
                </div>
            </div>

            <!-- Card 3: Multi-Vault Delivery & Anti-Fraud Safety Policies -->
            <div class="card admin-config-card" style="margin-bottom:20px;">
                <div class="card-body" style="padding:20px;">
                    <h3 style="margin-top:0;font-size:1.2rem;color:#22c55e;"><i class="fas fa-shield-halved" aria-hidden="true"></i> Vault Delivery &amp; Anti-Fraud Safety Policies</h3>
                    <p class="text-muted">Delivery policies protect game server consistency and prevent duplicate charges or item loss.</p>
                    <div class="admin-config-grid" style="display:grid;grid-template-columns:repeat(auto-fit, minmax(240px, 1fr));gap:16px;">
                        <?php
                        echo admincfg_field('delivery_vault_mode', 'Vault Delivery Strategy', 'Smart multi-vault checks across all player vaults (0, 1, 2...) for free slots.', admincfg_select('delivery_vault_mode', ['smart_auto' => 'Smart Auto (Multi-Vault Discovery)', 'active_only' => 'Active Vault Only'], (string)($cfg['delivery_vault_mode'] ?? 'smart_auto'), false));
                        echo admincfg_field('require_offline', 'Require Account Offline', 'Block checkout when player is currently logged into the game server.', admincfg_select('require_offline', ['1' => 'Yes (Strict Offline Required)', '0' => 'No (Allow Live Atomic Delivery)'], (string)($cfg['require_offline'] ?? '0'), false));
                        echo admincfg_field('disconnect_grace_seconds', 'Disconnect Grace Seconds', 'Safety wait time after player disconnects before vault write.', admincfg_input('disconnect_grace_seconds', (string)($cfg['disconnect_grace_seconds'] ?? '60'), 'number', ['min' => 0, 'max' => 600]));
                        echo admincfg_field('max_orders_per_hour', 'Max Orders Per Hour (Rate Limit)', 'Anti-flood protection per player account.', admincfg_input('max_orders_per_hour', (string)($cfg['max_orders_per_hour'] ?? '30'), 'number', ['min' => 1, 'max' => 500]));
                        echo admincfg_field('idempotency_ttl_minutes', 'Idempotency Replay Window (Minutes)', 'Time window to prevent duplicate charges on retry.', admincfg_input('idempotency_ttl_minutes', (string)($cfg['idempotency_ttl_minutes'] ?? '15'), 'number', ['min' => 1, 'max' => 120]));
                        ?>
                    </div>
                </div>
            </div>

            <!-- Card 4: Storewide Promotions & Discounts -->
            <div class="card admin-config-card" style="margin-bottom:20px;">
                <div class="card-body" style="padding:20px;">
                    <h3 style="margin-top:0;font-size:1.2rem;color:#ec4899;"><i class="fas fa-percent" aria-hidden="true"></i> Storewide Promotions &amp; Discounts</h3>
                    <p class="text-muted">Apply a global percentage discount across all catalog and custom forged items.</p>
                    <div class="admin-config-grid" style="display:grid;grid-template-columns:repeat(auto-fit, minmax(240px, 1fr));gap:16px;">
                        <?php
                        echo admincfg_field('global_discount_percent', 'Storewide Discount Percent (%)', '0 = No discount, 10 = 10% OFF, etc.', admincfg_input('global_discount_percent', (string)($cfg['global_discount_percent'] ?? '0'), 'number', ['min' => 0, 'max' => 90]));
                        echo admincfg_field('discount_announcement', 'Promotion Announcement Banner', 'Optional banner message shown on Webshop pages.', admincfg_input('discount_announcement', (string)($cfg['discount_announcement'] ?? ''), 'text', ['maxlength' => 150]));
                        ?>
                    </div>
                </div>
            </div>

            <!-- Card 5: Custom Item Maker Option Limits -->
            <div class="card admin-config-card" style="margin-bottom:20px;border-left:4px solid #a855f7;">
                <div class="card-body" style="padding:20px;">
                    <h3 style="margin-top:0;font-size:1.2rem;color:#a855f7;"><i class="fas fa-hammer" aria-hidden="true"></i> Custom Item Maker Option Limits</h3>
                    <p class="text-muted">Global boundary limits governing what players can select in the Custom Item Maker.</p>
                    <div class="admin-config-grid" style="display:grid;grid-template-columns:repeat(auto-fit, minmax(200px, 1fr));gap:16px;">
                        <?php
                        echo admincfg_field('maker_max_level', 'Max Upgrade Level', 'Maximum upgrade level selectable (+0 to +15).', admincfg_input('maker_max_level', (string)($cfg['maker_max_level'] ?? '15'), 'number', ['min' => 0, 'max' => 15]));
                        echo admincfg_field('maker_max_additional', 'Max Additional Option', '0 = None, 4 = +4, ... 28 = +28.', admincfg_select('maker_max_additional', ['0' => '+0', '4' => '+4', '8' => '+8', '12' => '+12', '16' => '+16', '20' => '+20', '24' => '+24', '28' => '+28'], (string)($cfg['maker_max_additional'] ?? '28'), false));
                        echo admincfg_field('maker_allow_skill', 'Allow Weapon Skill', 'Permit crafting weapons with skill.', admincfg_select('maker_allow_skill', ['1' => 'Allowed', '0' => 'Forbidden'], (string)($cfg['maker_allow_skill'] ?? '1'), false));
                        echo admincfg_field('maker_allow_luck', 'Allow Luck Option', 'Permit crafting items with Luck.', admincfg_select('maker_allow_luck', ['1' => 'Allowed', '0' => 'Forbidden'], (string)($cfg['maker_allow_luck'] ?? '1'), false));
                        echo admincfg_field('maker_max_exc', 'Max Excellent Options', 'Maximum Exc options player can choose (0-6).', admincfg_input('maker_max_exc', (string)($cfg['maker_max_exc'] ?? '6'), 'number', ['min' => 0, 'max' => 6]));
                        echo admincfg_field('maker_allow_ancient', 'Allow Ancient Sets', 'Permit forging Ancient set items.', admincfg_select('maker_allow_ancient', ['1' => 'Allowed', '0' => 'Forbidden'], (string)($cfg['maker_allow_ancient'] ?? '1'), false));
                        echo admincfg_field('maker_allow_harmony', 'Allow Harmony Refinery', 'Permit Jewel of Harmony yellow options.', admincfg_select('maker_allow_harmony', ['1' => 'Allowed', '0' => 'Forbidden'], (string)($cfg['maker_allow_harmony'] ?? '1'), false));
                        echo admincfg_field('maker_allow_option380', 'Allow 380 PvP Option', 'Permit Season 380 PvP pink options.', admincfg_select('maker_allow_option380', ['1' => 'Allowed', '0' => 'Forbidden'], (string)($cfg['maker_allow_option380'] ?? '1'), false));
                        echo admincfg_field('maker_max_sockets', 'Max Socket Slots', 'Maximum socket slots allowed (0-5).', admincfg_input('maker_max_sockets', (string)($cfg['maker_max_sockets'] ?? '5'), 'number', ['min' => 0, 'max' => 5]));
                        ?>
                    </div>
                </div>
            </div>

            <!-- Card 6: Custom Maker Dynamic Pricing Formula Weights -->
            <div class="card admin-config-card" style="margin-bottom:20px;border-left:4px solid #38bdf8;">
                <div class="card-body" style="padding:20px;">
                    <h3 style="margin-top:0;font-size:1.2rem;color:#38bdf8;"><i class="fas fa-calculator" aria-hidden="true"></i> Custom Maker Dynamic Pricing Formula Weights</h3>
                    <p class="text-muted">Defines the extra currency cost added per option increment in the Custom Item Maker formula.</p>
                    <div class="admin-config-grid" style="display:grid;grid-template-columns:repeat(auto-fit, minmax(200px, 1fr));gap:16px;">
                        <?php
                        echo admincfg_field('maker_pricing_level', 'Cost Per +1 Level Upgrade', 'Added per upgrade level step.', admincfg_input('maker_pricing_level', (string)($cfg['maker_pricing_level'] ?? '15'), 'number', ['min' => 0]));
                        echo admincfg_field('maker_pricing_additional', 'Cost Per +4 Additional Step', 'Added per +4 additional step (+4, +8, etc).', admincfg_input('maker_pricing_additional', (string)($cfg['maker_pricing_additional'] ?? '20'), 'number', ['min' => 0]));
                        echo admincfg_field('maker_pricing_skill', 'Cost For Weapon Skill', 'Added when skill option is selected.', admincfg_input('maker_pricing_skill', (string)($cfg['maker_pricing_skill'] ?? '50'), 'number', ['min' => 0]));
                        echo admincfg_field('maker_pricing_luck', 'Cost For Luck Option', 'Added when luck option is selected.', admincfg_input('maker_pricing_luck', (string)($cfg['maker_pricing_luck'] ?? '75'), 'number', ['min' => 0]));
                        echo admincfg_field('maker_pricing_exc', 'Cost Per Exc Option', 'Added for each Excellent option selected.', admincfg_input('maker_pricing_exc', (string)($cfg['maker_pricing_exc'] ?? '100'), 'number', ['min' => 0]));
                        echo admincfg_field('maker_pricing_ancient_tier1', 'Cost For Ancient Tier I', 'Added for Tier I Ancient set upgrade.', admincfg_input('maker_pricing_ancient_tier1', (string)($cfg['maker_pricing_ancient_tier1'] ?? '200'), 'number', ['min' => 0]));
                        echo admincfg_field('maker_pricing_ancient_tier2', 'Cost For Ancient Tier II', 'Added for Tier II Ancient set upgrade.', admincfg_input('maker_pricing_ancient_tier2', (string)($cfg['maker_pricing_ancient_tier2'] ?? '350'), 'number', ['min' => 0]));
                        echo admincfg_field('maker_pricing_harmony', 'Cost For Harmony Option', 'Added when Harmony refinery is selected.', admincfg_input('maker_pricing_harmony', (string)($cfg['maker_pricing_harmony'] ?? '150'), 'number', ['min' => 0]));
                        echo admincfg_field('maker_pricing_option380', 'Cost For 380 PvP Option', 'Added when 380 PvP option is selected.', admincfg_input('maker_pricing_option380', (string)($cfg['maker_pricing_option380'] ?? '180'), 'number', ['min' => 0]));
                        echo admincfg_field('maker_pricing_socket', 'Cost Per Socket Slot', 'Added for each socket slot selected.', admincfg_input('maker_pricing_socket', (string)($cfg['maker_pricing_socket'] ?? '120'), 'number', ['min' => 0]));
                        ?>
                    </div>
                </div>
            </div>

            <div style="margin-top:20px;">
                <button type="submit" class="btn btn-primary btn-lg"><i class="fas fa-save" aria-hidden="true"></i> Save Webshop Settings &amp; Maker Limits</button>
            </div>
        </form>
    <?php endif; ?>
</div>

<style>
/* Authentic MU Online Tooltip in AdminCP */
.admin-tooltip-preview .mu-item-tooltip {
    display: block !important;
    position: static !important;
    transform: none !important;
    width: auto !important;
    max-width: 300px !important;
    margin: 0 auto !important;
    background: rgba(8, 12, 20, 0.96) !important;
    border: 1px solid #38bdf8 !important;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.8), 0 0 12px rgba(56, 189, 248, 0.3) !important;
    border-radius: 6px !important;
    padding: 12px 16px !important;
    text-align: center !important;
    pointer-events: auto !important;
}
.admin-tooltip-preview .mu-tt-title { font-size: 0.95rem; font-weight: 700; margin-bottom: 6px; line-height: 1.3; }
.admin-tooltip-preview .mu-tt-title.normal { color: #f8fafc; }
.admin-tooltip-preview .mu-tt-title.excellent { color: #00ff88; text-shadow: 0 0 8px rgba(0, 255, 136, 0.6); }
.admin-tooltip-preview .mu-tt-title.ancient { color: #38bdf8; text-shadow: 0 0 8px rgba(56, 189, 248, 0.6); }
.admin-tooltip-preview .mu-tt-durability { font-size: 0.8rem; color: #94a3b8; margin-bottom: 4px; }
.admin-tooltip-preview .mu-tt-option { font-size: 0.8rem; color: #8fe1ff; margin-bottom: 2px; }
.admin-tooltip-preview .mu-tt-excellent { font-size: 0.8rem; color: #00ff88; margin-bottom: 2px; font-weight: 600; }
.admin-tooltip-preview .mu-tt-380 { font-size: 0.8rem; color: #d946ef; margin-bottom: 2px; font-weight: 600; }
.admin-tooltip-preview .mu-tt-harmony { font-size: 0.8rem; color: #facc15; margin-bottom: 2px; font-weight: 600; }
.admin-tooltip-preview .mu-tt-sockets { margin-top: 4px; padding-top: 4px; border-top: 1px dashed rgba(148, 163, 184, 0.25); text-align: left; }
.admin-tooltip-preview .mu-tt-socket { font-size: 0.8rem; margin-bottom: 2px; display: flex; align-items: center; gap: 4px; }
.admin-tooltip-preview .mu-socket-icon { font-size: 0.85rem; flex: none; }
.admin-tooltip-preview .mu-socket-text { font-size: 0.78rem; }
.admin-tooltip-preview .mu-tt-serial { font-size: 0.75rem; color: #ffbb33; margin-top: 6px; border-top: 1px solid #1e293b; padding-top: 4px; }
</style>

<script>
(function() {
    'use strict';

    // 1. Live Preview for Catalog Item Add / Edit Form
    var catForm = document.getElementById('adminCatalogItemForm');
    if (catForm) {
        var ttContainer = document.getElementById('adminCatalogTooltipContainer');
        var priceBadge = document.getElementById('adminCatalogPriceBadge');
        var validBadge = document.getElementById('adminCatalogValidBadge');
        var catItemImage = document.getElementById('adminCatalogItemImage');
        var apiBase = catForm.getAttribute('data-api-base') || '/api/v1/webshop';
        var catDefaultCurrency = catForm.getAttribute('data-default-currency') || '';
        var catTimer = null;

        function updateCatalogPreview() {
            var fd = new FormData(catForm);
            var excMask = 0;
            var checks = catForm.querySelectorAll('input[name="exc_bits[]"]:checked');
            for (var i = 0; i < checks.length; i++) {
                excMask |= parseInt(checks[i].value, 10) || 0;
            }

            var group = parseInt(fd.get('item_group') || '0', 10) || 0;
            var index = parseInt(fd.get('item_index') || '0', 10) || 0;
            var maxLvl = parseInt(fd.get('max_level') || '15', 10) || 15;
            var minLvl = parseInt(fd.get('min_level') || '0', 10) || 0;
            var basePrice = parseInt(fd.get('base_price') || '500', 10) || 0;
            var curr = fd.get('currency_code') || catDefaultCurrency;
            var allowSkill = fd.get('allow_skill') === '1' ? 1 : 0;
            var allowLuck = fd.get('allow_luck') === '1' ? 1 : 0;
            var allowAnc = fd.get('allow_ancient') === '1' ? 1 : 0;
            var allowHarm = fd.get('allow_harmony') === '1' ? 1 : 0;
            var allow380 = fd.get('allow_option380') === '1' ? 1 : 0;
            var maxSock = parseInt(fd.get('max_sockets') || '0', 10) || 0;

            var payload = {
                custom_maker: true,
                group: group,
                index: index,
                level: maxLvl,
                min_level: minLvl,
                max_level: maxLvl,
                skill: allowSkill,
                luck: allowLuck,
                excellent: excMask,
                ancient: allowAnc ? 6 : 0,
                option380: allow380,
                max_sockets: maxSock,
                sockets: maxSock > 0 ? [254] : [],
                base_price: basePrice,
                currency_code: curr
            };

            fetch(apiBase + '/preview-tooltip', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                if (!res || !res.data) return;
                var d = res.data;
                var html = d.tooltip_html || d.html || (d.tooltip && d.tooltip.html) || '';
                if (ttContainer && html) {
                    ttContainer.innerHTML = html;
                }
                // The tooltip HTML carries no <img>; the icon ships as its own payload field.
                if (catItemImage) {
                    var catImgSrc = (d.tooltip && d.tooltip.image) || d.image || '';
                    if (catImgSrc) { catItemImage.src = catImgSrc; catItemImage.style.display = ''; }
                    else { catItemImage.removeAttribute('src'); catItemImage.style.display = 'none'; }
                    if (window.CommerceImages && d.tooltip && d.tooltip.image_asset) window.CommerceImages.apply(catItemImage, d.tooltip.image_asset);
                }
                if (validBadge) {
                    validBadge.textContent = d.valid ? 'Valid Configuration' : (d.errors && d.errors[0] ? d.errors[0] : 'Check Options');
                    validBadge.style.background = d.valid ? '#22c55e' : '#ef4444';
                }
                if (priceBadge && d.pricing) {
                    priceBadge.textContent = Number(d.pricing.total_price || basePrice).toLocaleString() + ' ' + (d.pricing.currency_code || curr);
                }
            })
            .catch(function() {});
        }

        catForm.addEventListener('change', function() {
            clearTimeout(catTimer);
            catTimer = setTimeout(updateCatalogPreview, 120);
        });
        catForm.addEventListener('input', function(e) {
            if (e.target.tagName === 'INPUT' && (e.target.type === 'number' || e.target.type === 'text')) {
                clearTimeout(catTimer);
                catTimer = setTimeout(updateCatalogPreview, 250);
            }
        });
    }

    // 2. Custom Item Maker Workbench Interactive Simulator
    var makerForm = document.getElementById('adminMakerWorkbenchForm');
    if (makerForm) {
        var mTTContainer = document.getElementById('adminMakerTooltipContainer');
        var mTotalPriceBadge = document.getElementById('adminMakerTotalPriceBadge');
        var mBasePriceBadge = document.getElementById('adminMakerBasePriceBadge');
        var mValidBadge = document.getElementById('adminMakerValidBadge');
        var mItemImage = document.getElementById('adminMakerItemImage');
        var mApiBase = makerForm.getAttribute('data-api-base') || '/api/v1/webshop';
        var mDefaultCurrency = makerForm.getAttribute('data-default-currency') || '';
        var mTimer = null;

        function gatherMakerPayload() {
            var fd = new FormData(makerForm);
            var excMask = 0;
            var checks = makerForm.querySelectorAll('input[name="exc_bits[]"]:checked');
            for (var i = 0; i < checks.length; i++) {
                excMask |= parseInt(checks[i].value, 10) || 0;
            }
            var sockCount = parseInt(fd.get('sockets') || '0', 10) || 0;
            var socketsArr = [];
            for (var si = 0; si < sockCount; si++) {
                socketsArr.push(254);
            }

            return {
                custom_maker: true,
                group: parseInt(fd.get('group') || '0', 10) || 0,
                index: parseInt(fd.get('index') || '0', 10) || 0,
                level: parseInt(fd.get('level') || '0', 10) || 0,
                option: parseInt(fd.get('option') || '0', 10) || 0,
                skill: fd.get('skill') === '1' ? 1 : 0,
                luck: fd.get('luck') === '1' ? 1 : 0,
                excellent: excMask,
                ancient: parseInt(fd.get('ancient') || '0', 10) || 0,
                harmony: {
                    type: parseInt(fd.get('harmony_type') || '0', 10) || 0,
                    level: parseInt(fd.get('harmony_level') || '0', 10) || 0
                },
                option380: fd.get('option380') === '1' ? 1 : 0,
                sockets: socketsArr,
                base_price: parseInt(fd.get('base_price') || '100', 10) || 0,
                currency_code: fd.get('currency_code') || mDefaultCurrency
            };
        }

        function updateMakerPreview() {
            var payload = gatherMakerPayload();
            fetch(mApiBase + '/preview-tooltip', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                if (!res || !res.data) return;
                var d = res.data;
                var html = d.tooltip_html || d.html || (d.tooltip && d.tooltip.html) || '';
                if (mTTContainer && html) {
                    mTTContainer.innerHTML = html;
                }
                // The tooltip HTML carries no <img>; the icon ships as its own payload field.
                if (mItemImage) {
                    var imgSrc = (d.tooltip && d.tooltip.image) || d.image || '';
                    if (imgSrc) { mItemImage.src = imgSrc; mItemImage.style.display = ''; }
                    else { mItemImage.removeAttribute('src'); mItemImage.style.display = 'none'; }
                    if (window.CommerceImages && d.tooltip && d.tooltip.image_asset) window.CommerceImages.apply(mItemImage, d.tooltip.image_asset);
                }
                if (mValidBadge) {
                    mValidBadge.textContent = d.valid ? 'Valid Season Config' : (d.errors && d.errors[0] ? d.errors[0] : 'Invalid Config');
                    mValidBadge.style.background = d.valid ? '#22c55e' : '#ef4444';
                }
                if (mTotalPriceBadge && d.pricing) {
                    mTotalPriceBadge.textContent = Number(d.pricing.total_price || payload.base_price).toLocaleString() + ' ' + (d.pricing.currency_code || payload.currency_code);
                }
                if (mBasePriceBadge) {
                    mBasePriceBadge.textContent = Number(payload.base_price).toLocaleString() + ' ' + payload.currency_code;
                }
            })
            .catch(function() {});
        }

        makerForm.addEventListener('change', function() {
            clearTimeout(mTimer);
            mTimer = setTimeout(updateMakerPreview, 120);
        });
        makerForm.addEventListener('input', function(e) {
            if (e.target.tagName === 'INPUT' && (e.target.type === 'number' || e.target.type === 'text')) {
                clearTimeout(mTimer);
                mTimer = setTimeout(updateMakerPreview, 250);
            }
        });

        // "Add Configured Item to Webshop Catalog" button handler
        var sendToCatalogBtn = document.getElementById('adminMakerSendToCatalogBtn');
        if (sendToCatalogBtn) {
            sendToCatalogBtn.addEventListener('click', function() {
                var payload = gatherMakerPayload();
                var params = new URLSearchParams();
                params.set('module', 'backend_commerce');
                params.set('tab', 'webshop');
                params.set('webshop_tab', 'items');
                params.set('new_from_maker', '1');
                params.set('group', payload.group);
                params.set('index', payload.index);
                params.set('level', payload.level);
                params.set('skill', payload.skill);
                params.set('luck', payload.luck);
                params.set('excellent', payload.excellent);
                params.set('ancient', payload.ancient);
                params.set('option380', payload.option380);
                params.set('sockets', payload.sockets.length);
                params.set('price', payload.base_price);
                params.set('currency', payload.currency_code);
                window.location.href = window.location.pathname + '?' + params.toString();
            });
        }
    }
})();
</script>
<?php
} catch (\Throwable $error) {
    if (!$error instanceof \DomainException) {
        \WebEngine\Backend\Support\ErrorHandler::report($error, 'commerce.webshop', 'admincp');
    }
    message('error', admincfg_escape($error->getMessage()));
}
