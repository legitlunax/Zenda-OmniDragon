<?php
$isPublicRoute = !empty($isPublicWebshopRoute);
if (!isLoggedIn()) {
    if (!$isPublicRoute || $_SERVER['REQUEST_METHOD'] === 'POST' || (isset($_GET['tab']) && $_GET['tab'] === 'orders')) {
        redirect(1, 'login');
        return;
    }
    $username = null;
} else {
    $username = (string)$_SESSION['username'];
}

try {
    $itemCommerce = backend()->omniversalSdk()->itemCommerce();
    // The page reads the shared application contract from the container, so
    // its request vocabulary, field coercion and checkout shape are the ones
    // the HTTP adapter uses, and a deployment that replaces the contract
    // replaces it for the page as well.
    $webshopApplication = backend()->omniversalSdk()->itemCommerce()->webshopApplication();
    $tooltipService = $itemCommerce->tooltip();
    $isOnline = $username !== null ? $webshopApplication->isOnline($username) : false;

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['webshop_action'])) {
        try {
            if (!csrf_validate()) {
                throw new \DomainException('Invalid security token. Please reload the page.');
            }

            $action = is_string($_POST['webshop_action']) ? $_POST['webshop_action'] : '';
            $actorIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');
            // The checkout contract owns the order type, the vault choice, the
            // currency, the character and the idempotency key.
            $checkoutInput = $_POST;

            if ($action === 'buy_single') {
                $checkoutInput['order_type'] = 'single';
                $result = $webshopApplication->checkout($checkoutInput, $username, $actorIp);

                $_SESSION['webshop_flash'] = [
                    'success',
                    'Order #' . $result['order_uuid'] . ' completed! Delivered to Vault #' . $result['vault_number'] . ' (Slots: ' . implode(', ', array_column($result['items'], 'slot')) . ').',
                ];
                $targetBase = !empty($isPublicRoute) ? (__BASE_URL__ . 'webshop/') : (__BASE_URL__ . 'usercp/webshop/');
                header('Location: ' . $targetBase . '?tab=orders', true, 303);
                exit;
            } elseif ($action === 'buy_package') {
                $checkoutInput['order_type'] = 'package';
                $result = $webshopApplication->checkout($checkoutInput, $username, $actorIp);

                $_SESSION['webshop_flash'] = [
                    'success',
                    'Bundle Order #' . $result['order_uuid'] . ' completed! All ' . $result['items_delivered'] . ' items delivered to Vault #' . $result['vault_number'] . '.',
                ];
                $targetBase = !empty($isPublicRoute) ? (__BASE_URL__ . 'webshop/') : (__BASE_URL__ . 'usercp/webshop/');
                header('Location: ' . $targetBase . '?tab=orders', true, 303);
                exit;
            } elseif ($action === 'buy_custom') {
                $checkoutInput['order_type'] = 'custom';
                $result = $webshopApplication->checkout($checkoutInput, $username, $actorIp);

                $_SESSION['webshop_flash'] = [
                    'success',
                    'Custom Item Order #' . $result['order_uuid'] . ' forged and delivered to Vault #' . $result['vault_number'] . ' (Slot ' . ($result['items'][0]['slot'] ?? 0) . ')!',
                ];
                $targetBase = !empty($isPublicRoute) ? (__BASE_URL__ . 'webshop/') : (__BASE_URL__ . 'usercp/webshop/');
                header('Location: ' . $targetBase . '?tab=orders', true, 303);
                exit;
            } else {
                throw new \DomainException('Unknown webshop action.');
            }
        } catch (\Throwable $actionEx) {
            // The failure is read through the shared rule, so a refusal the
            // service wrote for the player keeps its sentence and an outage
            // keeps nothing at all.
            $failure = \WebEngine\Backend\Commerce\Api\CommerceFailure::classify($actionEx);
            $sentence = \WebEngine\Backend\Commerce\Api\CommerceFailure::playerMessage($failure);
            if ($sentence !== null) {
                $_SESSION['webshop_flash'] = ['error', $sentence];
            } else {
                $reference = \WebEngine\Backend\Support\ErrorHandler::report($failure->getPrevious() ?? $failure, 'commerce.webshop', 'checkout', 'WEBSHOP_CHECKOUT_FAILED');
                $_SESSION['webshop_flash'] = ['error', 'The webshop could not complete your order. Contact support. Reference: ' . $reference];
            }
            $retTab = \WebEngine\Backend\Commerce\Application\StorefrontTabs::select($_POST['return_tab'] ?? null, ['catalog', 'packages', 'custom', 'orders'], 'catalog');
            $targetBase = !empty($isPublicRoute) ? (__BASE_URL__ . 'webshop/') : (__BASE_URL__ . 'usercp/webshop/');
            header('Location: ' . $targetBase . '?tab=' . rawurlencode($retTab), true, 303);
            exit;
        }
    }

    $viewModel = $webshopApplication->viewModel($username ?? '');
    $activeCurrencies = $viewModel['currencies'];
    $webshopSettings = $viewModel['settings'];
    $activeTab = \WebEngine\Backend\Commerce\Application\StorefrontTabs::webshop($_GET['tab'] ?? null, $webshopSettings, $username !== null);
    if ($activeTab === null) {
        message('error', 'The webshop is temporarily unavailable. Please try again later.');
        return;
    }
    $playerBalances = $viewModel['balances'];
    $vaultSummary = null;
    $vaultLookupFailed = false;
    if ($username !== null) {
        try {
            $vaultSummary = $webshopApplication->vaultSummary($username);
        } catch (\Throwable $ignoreVaultEx) {
            // A vault lookup that fails does not mean the player owns a
            // primary vault. The page reports no vaults instead of presenting
            // invented ones.
            $vaultSummary = null;
            $vaultLookupFailed = true;
        }
    }

    // The vault a page asks for is read by the one owner of the vault
    // vocabulary, so a link that names it the way every form in the
    // platform names it still shows that vault.
    $requestedVault = \WebEngine\Backend\Commerce\Application\VaultSummary::requestedNumber($_GET);
    $preferredVault = $requestedVault === null ? 'auto' : (string)$requestedVault;
    $categoriesData = $webshopApplication->categories(true);
    // The item groups a custom order names, loaded only when forging custom items.
    $itemGroups = $activeTab === 'custom' ? $webshopApplication->itemGroups() : [];

    $catalogData = ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => 24, 'total_pages' => 1];
    $packagesList = [];
    $customPreview = null;
    $ordersList = [];

    if ($activeTab === 'catalog') {
        $catalogData = $webshopApplication->browse($_GET);
        $catalogData['page'] = (int)($catalogData['pagination']['page'] ?? 1);
        $catalogData['per_page'] = (int)($catalogData['pagination']['per_page'] ?? 24);
        $catalogData['total'] = (int)($catalogData['pagination']['total'] ?? count($catalogData['items']));
        $catalogData['total_pages'] = (int)($catalogData['pagination']['total_pages'] ?? 1);
    } elseif ($activeTab === 'packages') {
        $packagesList = $webshopApplication->packages($_GET);
    } elseif ($activeTab === 'custom') {
        try {
            $customPreview = $webshopApplication->customPreview($_GET);
        } catch (\Throwable $ignorePreviewEx) {
            $customPreview = null;
        }
    } elseif ($activeTab === 'orders') {
        $ordersList = $username !== null ? $webshopApplication->orders($username, 50) : [];
    }

    if (isset($_SESSION['webshop_flash'])) {
        list($flashType, $flashMsg) = $_SESSION['webshop_flash'];
        unset($_SESSION['webshop_flash']);
        message($flashType, htmlspecialchars($flashMsg, ENT_QUOTES, 'UTF-8'));
    }
    if ($vaultLookupFailed) {
        message('error', 'The vault list is unavailable right now. Your items are safe; please try again.');
    }

    $webshopTemplate = __PATH_TEMPLATE_ROOT__ . 'inc/webshop.php';
    if (!is_file($webshopTemplate)) {
        $webshopTemplate = backend()->root() . '/templates/default/inc/webshop.php';
    }
    require $webshopTemplate;
} catch (\Throwable $e) {
    // A page never shows the message of an unexpected failure. A driver
    // message, a table name or a credential does not belong in a browser.
    $failure = \WebEngine\Backend\Commerce\Api\CommerceFailure::classify($e);
    $sentence = \WebEngine\Backend\Commerce\Api\CommerceFailure::playerMessage($failure);
    if ($sentence === null) {
        \WebEngine\Backend\Support\ErrorHandler::report($failure->getPrevious() ?? $failure, 'commerce.webshop', 'usercp', 'WEBSHOP_PAGE_FAILED');
        $sentence = 'The webshop is temporarily unavailable. Your items are safe; please try again.';
    }
    message('error', htmlspecialchars($sentence, ENT_QUOTES, 'UTF-8'));
}

