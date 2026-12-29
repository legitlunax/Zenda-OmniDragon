<?php
if (!defined('access') || access !== 'admincp' || !isset($commerceActor)) return;
$bulkActions = \WebEngine\Backend\Commerce\Maintenance\BulkMaintenance::ACTIONS[$commerceTab] ?? [];
if ($bulkActions) {
    echo '<details class="server-mode-panel mt-3"><summary>Bulk content maintenance</summary><p>Applies to every record, not just this page. Delete all listings, products &amp; packages clears the entire configured shared catalog in one transaction. Individual definition cleanup retains referenced definitions. Other channel cleanup disables non-Webshop offers and gift codes. Market items are returned through escrow checks; blocked returns remain listed. Orders, balances, delivered items and earned prizes are not deleted.</p>';
    $commerceStart('bulk_clear', $commerceTab);
    echo '<input type="hidden" name="bulk_module" value="'.admincfg_escape($commerceTab).'">';
    echo admincfg_field('bulk_kind', 'Action', '', admincfg_select('bulk_kind', $bulkActions, (string)array_key_first($bulkActions), false));
    echo '<label class="commerce-check"><input type="checkbox" name="confirm" value="1" required> I understand this affects all matching content and cannot be undone here.</label><button class="btn btn-danger" type="submit">Apply bulk action</button></form></details>';
}