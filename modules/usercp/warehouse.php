<?php
if (!isLoggedIn()) {
    redirect(1, 'login');
    return;
}

$username = (string)$_SESSION['username'];

try {
    // The SDK composes the existing gateway; the page owns no storage writer.
    $commerceApi = backend()->omniversalSdk()->itemCommerce()->api();
    $inventory = $commerceApi->inventory();
    $itemApi = $commerceApi->items();

    // The page shows the main warehouse and nothing else. The extended
    // warehouse is a different container, so a summary that carries it would
    // offer the player several vaults where one belongs. The one owner of
    // the vault summary is asked for the main warehouse alone, and a request
    // that names another vault does not move the page off it.
    $vaultSummary = \WebEngine\Backend\Commerce\Application\VaultSummary::mainWarehouseOnly(
        $inventory->vaultSummary($username)
    );
    $mainWarehouse = \WebEngine\Backend\Commerce\Application\VaultSummary::mainWarehouse($vaultSummary);
    $mainVaultNumber = (int)($mainWarehouse['vault_number'] ?? 0);

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['warehouse_action'])) {
        try {
            if (!csrf_validate()) {
                throw new \DomainException('Invalid security token. Please reload the page.');
            }
            $action = (string)$_POST['warehouse_action'];
            if ($action === 'switch_vault') {
                $targetVault = filter_var($_POST['vault_number'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000]]);
                if ($targetVault === false) {
                    throw new \DomainException('Invalid warehouse vault number.');
                }
                // Only the main warehouse is presented, so only the main
                // warehouse can be made the active in-game one.
                if ((int)$targetVault !== $mainVaultNumber) {
                    throw new \DomainException('This page presents your main warehouse only.');
                }
                $inventory->switchVault($username, $mainVaultNumber);
                $_SESSION['warehouse_flash'] = ['success', 'Switched the active in-game warehouse to your main warehouse.'];
                header('Location: ' . __BASE_URL__ . 'usercp/warehouse/', true, 303);
                exit;
            }
        } catch (\Throwable $actionEx) {
            // The failure is read through the shared rule, so a deployment
            // that is not configured shows the player nothing about itself.
            $failure = \WebEngine\Backend\Commerce\Api\CommerceFailure::classify($actionEx);
            $sentence = \WebEngine\Backend\Commerce\Api\CommerceFailure::playerMessage($failure);
            if ($sentence === null) {
                \WebEngine\Backend\Support\ErrorHandler::report($failure->getPrevious() ?? $failure, 'commerce.warehouse', 'usercp');
                $sentence = 'The warehouse is temporarily unavailable. Your items are safe; please try again.';
            }
            $_SESSION['warehouse_flash'] = ['error', $sentence];
            header('Location: ' . __BASE_URL__ . 'usercp/warehouse/', true, 303);
            exit;
        }
    }

    $isOnline = $commerceApi->account($username)['online'];
    $selectedVault = $mainVaultNumber;

    // A destination whose module is disabled is not offered: the player would
    // only find an error page behind the link. The one owner of the module
    // activation answers for every destination.
    $activation = new \WebEngine\Backend\Commerce\Config\ModuleActivation(backend()->config());
    $warehouseDestinations = [];
    if ($activation->enabled('itemmarket')) {
        $warehouseDestinations['itemmarket'] = __BASE_URL__ . 'usercp/itemmarket/?tab=sell&vault=' . $selectedVault;
    }
    if ($activation->enabled('workshop')) {
        $warehouseDestinations['workshop'] = __BASE_URL__ . 'usercp/workshop/?tab=workbench&vault=' . $selectedVault;
    }
    if ($activation->enabled('webshop')) {
        $warehouseDestinations['webshop'] = __BASE_URL__ . 'usercp/webshop/?vault=' . $selectedVault;
    }

    $vaultInspection = $inventory->inspectVault($username, $selectedVault);

    if (isset($_SESSION['warehouse_flash'])) {
        list($flashType, $flashMsg) = $_SESSION['warehouse_flash'];
        unset($_SESSION['warehouse_flash']);
        message($flashType, htmlspecialchars($flashMsg, ENT_QUOTES, 'UTF-8'));
    }

    $warehouseTemplate = __PATH_TEMPLATE_ROOT__ . 'inc/warehouse.php';
    if (!is_file($warehouseTemplate)) {
        $warehouseTemplate = backend()->root() . '/templates/default/inc/warehouse.php';
    }
    require $warehouseTemplate;
} catch (\Throwable $e) {
    // The failure is read through the shared rule, so a deployment that is
    // not configured shows the player nothing about itself.
    $failure = \WebEngine\Backend\Commerce\Api\CommerceFailure::classify($e);
    $sentence = \WebEngine\Backend\Commerce\Api\CommerceFailure::playerMessage($failure);
    if ($sentence === null) {
        \WebEngine\Backend\Support\ErrorHandler::report($failure->getPrevious() ?? $failure, 'commerce.warehouse', 'usercp');
        $sentence = 'The warehouse is temporarily unavailable. Your items are safe; please try again.';
    }
    message('error', htmlspecialchars($sentence, ENT_QUOTES, 'UTF-8'));
}

