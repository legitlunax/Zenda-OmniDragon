<?php
/**
 * The player item marketplace.
 *
 * A listing holds the seller's item in escrow. Cancelling one returns the
 * item to the seller, so the decision is confirmed before it is carried out.
 */
if (!defined('access') || access !== 'admincp' || !isset($commerceData)) return;

$marketListingData = (array)($commerceData['listings'] ?? []);
$marketListings = (array)($marketListingData['items'] ?? []);
$marketTotal = (int)($marketListingData['total'] ?? count($marketListings));
$marketSettings = (array)($commerceData['market_settings'] ?? ['active' => '1']);
$isMarketActive = in_array($marketSettings['active'] ?? '1', ['1', 1, true, 'true'], true);

echo '<section class="commerce-market-workspace" aria-label="Player item marketplace">';
echo '<div class="server-mode-panel">';
echo '<div class="commerce-recipe-section-head"><h4>Player Item Marketplace</h4></div>';
echo '<p class="commerce-recipe-help">The marketplace holds ' . $marketTotal . ' listing(s). A listed item stays in escrow until it is sold, and a cancelled listing returns the item to its seller.</p>';

echo '<form method="post" action="' . admincfg_escape($commerceUrl('market')) . '" class="admin-market-settings-form" style="margin-bottom: 24px;">';
echo csrf_field();
echo '<input type="hidden" name="commerce_complete" value="1">';
echo '<input type="hidden" name="commerce_action" value="save_market_settings">';
echo '<div class="card admin-config-card" style="margin-bottom:20px; background:var(--gb-panel, #1e293b); border:1px solid var(--gb-line, #334155); border-radius:8px; padding:16px;">';
echo '<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">';
echo '<div>';
echo '<h4 style="margin:0 0 4px 0; font-size:1.1rem; color:var(--gb-cyan, #38bdf8);">';
echo '<i class="fas fa-store" aria-hidden="true"></i> Player Item Market Status';
echo '</h4>';
echo '<p class="text-muted" style="margin:0; font-size:0.9rem;">';
echo 'Controls player access to the marketplace at /usercp/itemmarket and listing escrow.';
echo '</p>';
echo '</div>';
echo '<div style="display:flex; align-items:center; gap:12px;">';
echo '<select name="active" class="form-control" style="width:auto; display:inline-block;">';
echo '<option value="1"' . ($isMarketActive ? ' selected' : '') . '>Enabled</option>';
echo '<option value="0"' . (!$isMarketActive ? ' selected' : '') . '>Disabled</option>';
echo '</select>';
echo '<button type="submit" class="btn btn-primary btn-sm">';
echo '<i class="fas fa-save" aria-hidden="true"></i> Save Status';
echo '</button>';
echo '</div>';
echo '</div>';
echo '</div>';
echo '</form>';
if ($marketListings === []) {
    echo '<p class="text-muted mb-0">No listing is on the marketplace.</p>';
} else {
    echo '<div class="table-responsive"><table class="table table-hover">';
    echo '<thead><tr><th>Id</th><th>Seller</th><th>Item</th><th>Price</th><th>Currency</th><th>Status</th><th>Created</th><th>Actions</th></tr></thead><tbody>';
    foreach ($marketListings as $marketListing) {
        if (!is_array($marketListing)) continue;
        $marketListingId = (int)($marketListing['id'] ?? 0);
        echo '<tr>';
        echo '<td>#' . $marketListingId . '</td>';
        echo '<td>' . admincfg_escape((string)($marketListing['seller_account'] ?? '')) . '</td>';
        echo '<td>' . (int)($marketListing['item_group'] ?? 0) . ':' . (int)($marketListing['item_index'] ?? 0) . ' +' . (int)($marketListing['item_level'] ?? 0) . '</td>';
        echo '<td>' . (int)($marketListing['price'] ?? 0) . '</td>';
        echo '<td>' . admincfg_escape((string)($marketListing['currency_code'] ?? '')) . '</td>';
        echo '<td>' . admincfg_escape((string)($marketListing['status'] ?? '')) . '</td>';
        echo '<td>' . admincfg_escape((string)($marketListing['created_at'] ?? '')) . '</td>';
        echo '<td>';
        echo '<form method="post" action="' . admincfg_escape($commerceUrl('market')) . '" class="d-inline">';
        echo csrf_field();
        echo '<input type="hidden" name="commerce_action" value="cancel_market_listing">';
        echo '<input type="hidden" name="commerce_complete" value="1">';
        echo '<input type="hidden" name="listing_id" value="' . $marketListingId . '">';
        echo '<input type="hidden" name="confirm" value="1">';
        echo '<button type="submit" class="btn btn-sm btn-outline-danger">Cancel listing &amp; restore item</button>';
        echo '</form>';
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
echo '</section>';
