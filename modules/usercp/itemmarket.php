<?php
if (!isLoggedIn()) {
    \WebEngine\Backend\PublicSite\VisitorMode::render('itemmarket');
    return;
}

$marketActive = true;
if (function_exists('mconfig') && mconfig('active') !== null) {
    $marketActive = in_array(mconfig('active'), ['1', 1, true, 'true'], true);
} elseif (function_exists('backend') && method_exists(backend(), 'config')) {
    $marketXml = backend()->config()->xml('usercp.itemmarket');
    if ($marketXml !== null && isset($marketXml['active'])) {
        $marketActive = in_array($marketXml['active'], ['1', 1, true, 'true'], true);
    }
}
if (!$marketActive) {
    message('error', function_exists('lang') ? lang('error_47', true) : 'The player item market is currently disabled. Please check back later.');
    return;
}

$username = (string)$_SESSION['username'];
$marketError = null;
$marketNotice = null;

try {
    $itemCommerce = backend()->omniversalSdk()->itemCommerce();
    // The page reads the shared application contract from the container, so
    // its request vocabulary, bounds and offline guard are the ones the HTTP
    // adapter uses, and a deployment that replaces the contract replaces it
    // for the page as well.
    $marketApplication = backend()->omniversalSdk()->itemCommerce()->marketApplication();
    $marketConfig = $marketApplication->limits();
    $tooltipService = $itemCommerce->tooltip();

    // POST Actions
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['market_action'])) {
        try {
            if (!csrf_validate()) {
                throw new DomainException('Invalid security token. Please reload the page.');
            }

            $action = is_string($_POST['market_action']) ? $_POST['market_action'] : '';
            $actorIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');
            // The contract owns the request vocabulary, so the page hands it
            // the request as it arrived. A rule of the page's own here made
            // the same request mean two different things: the page read the
            // vault from the address and ignored the one the request named,
            // while the HTTP adapter read the request alone.
            $marketInput = $_POST;

            switch ($action) {
                case 'list':
                    $result = $marketApplication->listItem($marketInput, $username, $actorIp);
                    $_SESSION['market_flash'] = ['success', 'Item listed successfully on the marketplace (from Vault #' . (int)($result['vault_number'] ?? 0) . ').'];
                    header('Location: ' . __BASE_URL__ . 'usercp/itemmarket/?tab=my_listings', true, 303);
                    exit;

                case 'buy':
                    $buyResult = $marketApplication->purchase($marketInput, $username, $actorIp);
                    $_SESSION['market_flash'] = ['success', 'Item purchased successfully! Delivered to your warehouse Vault #' . (int)($buyResult['vault_number'] ?? 0) . ' (slot ' . (int)($buyResult['delivered_slot'] ?? 0) . ').'];
                    header('Location: ' . __BASE_URL__ . 'usercp/itemmarket/?tab=browse', true, 303);
                    exit;

                case 'cancel':
                    $marketApplication->cancelListing($marketInput, $username, $actorIp);
                    $_SESSION['market_flash'] = ['success', 'Listing cancelled. The item has been safely returned to your warehouse.'];
                    header('Location: ' . __BASE_URL__ . 'usercp/itemmarket/?tab=my_listings', true, 303);
                    exit;

                case 'reclaim':
                    $reclaimResult = $marketApplication->reclaimListing($marketInput, $username, $actorIp);
                    $_SESSION['market_flash'] = ['success', 'Expired item reclaimed! Returned to your warehouse (slot ' . (int)($reclaimResult['restored_slot'] ?? 0) . ').'];
                    header('Location: ' . __BASE_URL__ . 'usercp/itemmarket/?tab=my_listings', true, 303);
                    exit;

                default:
                    throw new DomainException('Unknown market action.');
            }
        } catch (\Throwable $actionEx) {
            // The failure is read through the shared rule, so a refusal the
            // service wrote for the player keeps its sentence and an outage
            // keeps nothing at all.
            $failure = \WebEngine\Backend\Commerce\Api\CommerceFailure::classify($actionEx);
            $sentence = \WebEngine\Backend\Commerce\Api\CommerceFailure::playerMessage($failure);
            if ($sentence !== null) {
                $_SESSION['market_flash'] = ['error', $sentence];
            } else {
                $reference = \WebEngine\Backend\Support\ErrorHandler::report($failure->getPrevious() ?? $failure, 'commerce.market', 'action', 'MARKET_ACTION_FAILED');
                $_SESSION['market_flash'] = ['error', 'The marketplace could not process your request. Contact support. Reference: ' . $reference];
            }
            $returnTab = \WebEngine\Backend\Commerce\Application\StorefrontTabs::market($_POST['return_tab'] ?? null);
            header('Location: ' . __BASE_URL__ . 'usercp/itemmarket/?tab=' . rawurlencode($returnTab), true, 303);
            exit;
        }
    }

    // Active tab
    $activeTab = \WebEngine\Backend\Commerce\Application\StorefrontTabs::market($_GET['tab'] ?? null);

    // View data
    $browseData = null;
    $storageGrid = null;
    // The vault a page asks for is read by the one owner of the vault
    // vocabulary, so a link that names it the way every form in the
    // platform names it still shows that vault.
    $selectedVault = \WebEngine\Backend\Commerce\Application\VaultSummary::requestedNumber($_GET) ?? 0;
    $vaultSummary = null;
    $myActiveListings = [];
    $myExpiredListings = [];
    $mySoldListings = [];
    $myPurchases = [];
    // The vocabulary comes from the contract the page was given, so the page
    // never names a concrete class to read an item name.
    $categories = $marketApplication->categories();
    $excDefinitions = $marketApplication->excellentOptions();

    if ($activeTab === 'browse') {
        $browseData = $marketApplication->browse($_GET);
    } elseif ($activeTab === 'sell') {
        try {
            $vaultSummary = $marketApplication->vaultSummary($username);
        } catch (\Throwable $ignoreVaultEx) {
            $vaultSummary = null;
        }
        if ($vaultSummary === null) {
            message('error', 'The vault list is unavailable right now. Your items are safe; please try again.');
        }
        $storageGrid = $marketApplication->storageGrid($username, ['vault_number' => $selectedVault]);
    } elseif ($activeTab === 'my_listings') {
        $myActiveListings = $marketApplication->sellerListings($username, 'ACTIVE');
        $myExpiredListings = $marketApplication->sellerListings($username, 'EXPIRED');
        $mySoldListings = $marketApplication->sellerListings($username, 'SOLD');
        $myPurchases = $marketApplication->purchaseHistory($username);
    }

    if (isset($_SESSION['market_flash'])) {
        list($flashType, $flashMsg) = $_SESSION['market_flash'];
        unset($_SESSION['market_flash']);
        message($flashType, htmlspecialchars($flashMsg, ENT_QUOTES, 'UTF-8'));
    }

    require __PATH_TEMPLATE_ROOT__ . 'inc/item-market.php';

} catch (\Throwable $e) {
    // A page never shows the message of an unexpected failure. A driver
    // message, a table name or a credential does not belong in a browser.
    $failure = \WebEngine\Backend\Commerce\Api\CommerceFailure::classify($e);
    $sentence = \WebEngine\Backend\Commerce\Api\CommerceFailure::playerMessage($failure);
    if ($sentence === null) {
        \WebEngine\Backend\Support\ErrorHandler::report($failure->getPrevious() ?? $failure, 'commerce.market', 'usercp', 'MARKET_PAGE_FAILED');
        $sentence = 'The marketplace is temporarily unavailable. Your items are safe; please try again.';
    }
    message('error', htmlspecialchars($sentence, ENT_QUOTES, 'UTF-8'));
}

