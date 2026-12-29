<?php
/**
 * The transactional outbox delivery queue.
 *
 * A purchase that cannot deliver its item leaves the queue an entry. The
 * entry is retried through the transaction engine, and every retry is a
 * confirmed decision rather than a silent one.
 */
if (!defined('access') || access !== 'admincp' || !isset($commerceData)) return;

$deliveryRows = (array)($commerceData['queue'] ?? []);

echo '<section class="commerce-queue-workspace" aria-label="Transactional outbox and delivery queue">';
echo '<div class="server-mode-panel">';
echo '<div class="commerce-recipe-section-head"><h4>Transactional Outbox &amp; Delivery Queue</h4></div>';
echo '<p class="commerce-recipe-help">A delivery that could not be completed stays here with the reason it failed. A retry asks the transaction engine to deliver it again.</p>';
if ($deliveryRows === []) {
    echo '<p class="text-muted mb-0">The delivery queue is empty.</p>';
} else {
    echo '<div class="table-responsive"><table class="table table-hover">';
    echo '<thead><tr><th>Id</th><th>Transaction</th><th>Account</th><th>Target</th><th>Delivery</th><th>Status</th><th>Attempts</th><th>Actions</th></tr></thead><tbody>';
    foreach ($deliveryRows as $deliveryRow) {
        if (!is_array($deliveryRow)) continue;
        $deliveryId = (int)($deliveryRow['id'] ?? 0);
        echo '<tr>';
        echo '<td>#' . $deliveryId . '</td>';
        echo '<td>#' . (int)($deliveryRow['transaction_id'] ?? 0) . '</td>';
        echo '<td>' . admincfg_escape((string)($deliveryRow['account_id'] ?? '')) . '</td>';
        echo '<td>' . admincfg_escape((string)($deliveryRow['target_container'] ?? '')) . '</td>';
        echo '<td>' . admincfg_escape((string)($deliveryRow['delivery_type'] ?? '')) . '</td>';
        echo '<td>' . admincfg_escape((string)($deliveryRow['status'] ?? '')) . '</td>';
        echo '<td>' . (int)($deliveryRow['attempts'] ?? 0) . '</td>';
        echo '<td>';
        echo '<form method="post" action="' . admincfg_escape($commerceUrl('queue')) . '" class="d-inline">';
        echo csrf_field();
        echo '<input type="hidden" name="commerce_action" value="retry">';
        echo '<input type="hidden" name="commerce_complete" value="1">';
        echo '<input type="hidden" name="id" value="' . $deliveryId . '">';
        echo '<input type="hidden" name="confirm" value="1">';
        echo '<button type="submit" class="btn btn-sm btn-outline-primary">Retry delivery</button>';
        echo '</form>';
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
echo '</section>';
