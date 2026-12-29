<?php
/**
 * Recent Commerce Core transactions.
 *
 * The ledger is the record of what the platform moved. Compensating a
 * transaction is a decision an operator takes here, and it is confirmed
 * before the transaction engine is asked to do anything.
 */
if (!defined('access') || access !== 'admincp' || !isset($commerceData)) return;

$transactionRows = (array)($commerceData['transactions'] ?? []);

echo '<section class="commerce-transactions-workspace" aria-label="Recent Core transactions">';
echo '<div class="server-mode-panel">';
echo '<div class="commerce-recipe-section-head"><h4>Recent Core Transactions</h4></div>';
echo '<p class="commerce-recipe-help">Every transaction the platform recorded, newest first. A compensated transaction keeps its ledger entry: the money is returned, the history is not rewritten.</p>';
if ($transactionRows === []) {
    echo '<p class="text-muted mb-0">No transaction has been recorded yet.</p>';
} else {
    echo '<div class="table-responsive"><table class="table table-hover">';
    echo '<thead><tr><th>Id</th><th>Account</th><th>Module</th><th>Status</th><th>Created</th><th>Actions</th></tr></thead><tbody>';
    foreach ($transactionRows as $transactionRow) {
        if (!is_array($transactionRow)) continue;
        $transactionId = (int)($transactionRow['id'] ?? 0);
        echo '<tr>';
        echo '<td>#' . $transactionId . '</td>';
        echo '<td>' . admincfg_escape((string)($transactionRow['account_id'] ?? '')) . '</td>';
        echo '<td>' . admincfg_escape((string)($transactionRow['module'] ?? '')) . '</td>';
        echo '<td>' . admincfg_escape((string)($transactionRow['status'] ?? '')) . '</td>';
        echo '<td>' . admincfg_escape((string)($transactionRow['created_at'] ?? '')) . '</td>';
        echo '<td>';
        echo '<form method="post" action="' . admincfg_escape($commerceUrl('transactions')) . '" class="d-inline">';
        echo csrf_field();
        echo '<input type="hidden" name="commerce_action" value="refund">';
        echo '<input type="hidden" name="commerce_complete" value="1">';
        echo '<input type="hidden" name="transaction_id" value="' . $transactionId . '">';
        echo '<input type="hidden" name="confirm" value="1">';
        echo '<button type="submit" class="btn btn-sm btn-outline-danger">Compensate transaction</button>';
        echo '</form>';
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
echo '</section>';
