<?php
declare(strict_types=1);
namespace WebEngine\Backend\Modules;

use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Commerce\Api\CommerceFailure;
use WebEngine\Backend\Commerce\Application\VaultSummary;
final class CommerceModule implements ModuleInterface
{
    /**
     * The one way this module answers a failure.
     *
     * Every route used to catch a domain exception and decide the status by
     * looking for words in the message, so a sentence that happened to contain
     * "online" became a conflict and a conflict could be phrased in a way the
     * words missed. The rule now follows the failure itself: a refusal the
     * player has to act on keeps its identifier, a refusal is a rejected
     * request, and anything else is an outage that keeps no message.
     */
    private static function fail(\Throwable $error): void
    {
        $failure = CommerceFailure::classify($error);
        throw new Exception(CommerceFailure::status($failure), CommerceFailure::playerMessage($failure) ?? CommerceFailure::OUTAGE_MESSAGE, [], $failure);
    }

    /**
     * The market contract this deployment serves.
     *
     * The route reads the contract from the container instead of asking the
     * core for it, so a deployment that replaces the contract replaces it
     * for the page and the API together. A replacement that does not
     * satisfy the contract is refused where it is handed over.
     */
    private static function marketApplication(Kernel $k): \WebEngine\Backend\Commerce\Contracts\MarketApplicationInterface
    {
        return $k->omniversalSdk()->itemCommerce()->marketApplication();
    }

    /**
     * The webshop contract this deployment serves.
     */
    private static function webshopApplication(Kernel $k): \WebEngine\Backend\Commerce\Contracts\WebshopApplicationInterface
    {
        return $k->omniversalSdk()->itemCommerce()->webshopApplication();
    }

    /**
     * The workshop contract this deployment serves.
     */
    private static function workshopApplication(Kernel $k): \WebEngine\Backend\Commerce\Contracts\WorkshopApplicationInterface
    {
        return $k->omniversalSdk()->itemCommerce()->workshopApplication();
    }

    public function manifest(): array
    {
        return [
            'id' => 'commerce',
            'name' => 'Commerce Core & Player Market',
            'version' => '1.0.0',
            'api_version' => 1,
            'required' => false,
            'depends' => ['system'],
            'description' => 'Player item marketplace, warehouse inspection, transactions and delivery queue status.',
        ];
    }

    public function register(Kernel $k): void
    {
        $r = $k->router();

        // 1. Market categories list
        $r->add('GET', '/market/categories', static function () use ($k): Response {
            // The item vocabulary is structural, so this listing needs no
            // deployment state and no connection.
            return Response::data($k->services()->get('commerce.vocabulary')->groups());
        });

        // 2. Market public configuration
        $r->add('GET', '/market/config', static function () use ($k): Response {
            $cfg = self::marketApplication($k)->limits();
            return Response::data([
                'enabled' => !empty($cfg['enabled']),
                'fee_percent' => (int)$cfg['fee_percent'],
                'min_price' => (int)$cfg['min_price'],
                'max_price' => (int)$cfg['max_price'],
                'min_duration_days' => (int)$cfg['min_duration_days'],
                'max_duration_days' => (int)$cfg['max_duration_days'],
                'default_duration_days' => (int)$cfg['default_duration_days'],
                // The market prices in the Commerce Core currency registry, so
                // this endpoint never publishes a hardcoded currency list.
                'allowed_currencies' => array_values($cfg['allowed_currencies']),
                'pin_enabled' => !empty($cfg['pin_enabled']),
                // The slot range comes from the deployment's own warehouse, so
                // a client never offers a slot the deployment does not have.
                'slot_min' => (int)$cfg['slot_min'],
                'slot_max' => (int)$cfg['slot_max'],
            ]);
        });

        // 3. Browse active listings
        $r->add('GET', '/market/browse', static function (Request $req) use ($k): Response {
            try {
                return Response::data(self::marketApplication($k)->browse($req->query));
            } catch (\Throwable $e) {
                self::fail($e);
            }
        });

        // 4. Single listing inspection
        $r->add('GET', '/market/listings/{id}', static function (Request $req, array $params) use ($k): Response {
            $id = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                throw new Exception(422, 'Invalid listing ID.');
            }
            try {
                $listing = self::marketApplication($k)->listing($id);
                if (!$listing) {
                    throw new Exception(404, 'Listing not found.');
                }
                return Response::data($listing);
            } catch (\Throwable $e) {
                self::fail($e);
            }
        });

        // 5. Authenticated player's active and historical listings
        $r->add('GET', '/me/market/listings', static function (Request $req) use ($k): Response {
            $user = $k->identity()->user();
            $status = !empty($req->query['status']) && is_string($req->query['status']) ? strtoupper(trim($req->query['status'])) : null;
            try {
                return Response::data(self::marketApplication($k)->sellerListings($user['username'], $status));
            } catch (\Throwable $e) {
                self::fail($e);
            }
        }, 'session');

        // 6. Authenticated player's purchase history
        $r->add('GET', '/me/market/history', static function () use ($k): Response {
            $user = $k->identity()->user();
            try {
                return Response::data(self::marketApplication($k)->purchaseHistory($user['username']));
            } catch (\Throwable $e) {
                self::fail($e);
            }
        }, 'session');

        // 7. Authenticated player's warehouse inspection grid
        $r->add('GET', '/me/market/warehouse', static function (Request $req) use ($k): Response {
            $user = $k->identity()->user();
            $vault = max(0, (int)($req->query['vault'] ?? 0));
            try {
                $market = self::marketApplication($k);
                $isOnline = $market->isOnline($user['username']);
                $grid = $market->storageGrid($user['username'], ['vault' => $vault]);
                return Response::data([
                    'is_online' => $isOnline,
                    'offline_required' => true,
                    'warehouse' => $grid,
                ]);
            } catch (\Throwable $e) {
                self::fail($e);
            }
        }, 'session');

        // 8. List item from storage
        $r->add('POST', '/me/market/list', static function (Request $req) use ($k): Response {
            $user = $k->identity()->user();
            try {
                return Response::data(self::marketApplication($k)->listItem($req->data, $user['username'], $req->ip));
            } catch (\Throwable $e) {
                self::fail($e);
            }
        }, 'session', ['slot' => 'integer', 'currency' => 'string', 'price' => 'integer']);

        // 9. Buy listing
        $r->add('POST', '/me/market/buy', static function (Request $req) use ($k): Response {
            $user = $k->identity()->user();
            try {
                return Response::data(self::marketApplication($k)->purchase($req->data, $user['username'], $req->ip));
            } catch (\Throwable $e) {
                self::fail($e);
            }
        }, 'session', ['listing_id' => 'integer']);

        // 10. Cancel active listing
        $r->add('POST', '/me/market/cancel', static function (Request $req) use ($k): Response {
            $user = $k->identity()->user();
            try {
                return Response::data(self::marketApplication($k)->cancelListing($req->data, $user['username'], $req->ip));
            } catch (\Throwable $e) {
                self::fail($e);
            }
        }, 'session', ['listing_id' => 'integer']);

        // 11. Reclaim expired listing
        $r->add('POST', '/me/market/reclaim', static function (Request $req) use ($k): Response {
            $user = $k->identity()->user();
            try {
                return Response::data(self::marketApplication($k)->reclaimListing($req->data, $user['username'], $req->ip));
            } catch (\Throwable $e) {
                self::fail($e);
            }
        }, 'session', ['listing_id' => 'integer']);

        // 12. Admin moderation: cancel market listing
        $r->add('POST', '/admin/market/listings/{id}/cancel', static function (Request $req, array $params) use ($k): Response {
            $id = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                throw new Exception(422, 'Invalid listing ID.');
            }
            $user = $k->identity()->user();
            $core = $k->omniversalSdk()->itemCommerce();
            $market = self::marketApplication($k);
            $listing = $market->listing($id);
            if (!$listing) {
                throw new Exception(404, 'Listing not found.');
            }
            try {
                $result = $market->cancelListing(['listing_id' => $listing['id']], (string)$listing['seller'], $req->ip, $user['username']);
                return Response::data($result);
            } catch (\Throwable $e) {
                self::fail($e);
            }
        }, 'admin');

        // 13. Admin: outbox delivery queue
        $r->add('GET', '/admin/commerce/queue', static function () use ($k): Response {
            $core = $k->omniversalSdk()->itemCommerce();
            return Response::data($core->economy()->queue());
        }, 'admin');

        // 14. Admin: recent transactions history
        $r->add('GET', '/admin/commerce/transactions', static function () use ($k): Response {
            $core = $k->omniversalSdk()->itemCommerce();
            return Response::data($core->economy()->history());
        }, 'admin');

        // 15. Admin: retry outbox delivery queue entry
        $r->add('POST', '/admin/commerce/queue/{id}/retry', static function (Request $req, array $params) use ($k): Response {
            $id = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                throw new Exception(422, 'Invalid delivery ID.');
            }
            $user = $k->identity()->user();
            $core = $k->omniversalSdk()->itemCommerce();
            try {
                $result = $core->economy()->retry($id, $user['username'], $req->ip);
                return Response::data($result);
            } catch (\Throwable $e) {
                self::fail($e);
            }
        }, 'admin');

        // 16. Admin: refund transaction
        $r->add('POST', '/admin/commerce/transactions/{id}/refund', static function (Request $req, array $params) use ($k): Response {
            $id = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                throw new Exception(422, 'Invalid transaction ID.');
            }
            $user = $k->identity()->user();
            $core = $k->omniversalSdk()->itemCommerce();
            try {
                $result = $core->economy()->refund($id, $user['username'], $req->ip);
                return Response::data($result);
            } catch (\Throwable $e) {
                self::fail($e);
            }
        }, 'admin');

        // 17. Admin: get settings and database compatibility report
        $r->add('GET', '/admin/commerce/settings', static function () use ($k): Response {
            $core = $k->omniversalSdk()->itemCommerce();
            $settings = $core->settings();
            $validation = $core->validateCompatibility();
            return Response::data([
                'settings' => $settings,
                'compatibility' => [
                    'ok' => $validation['ok'],
                    'compatible' => $validation['compatible'],
                    'subsystems' => $validation['subsystems'],
                    'errors' => $validation['errors'],
                    'warnings' => $validation['warnings'],
                ],
            ]);
        }, 'admin');

        // 18. Admin: validate mapping and subsystem settings against database
        $r->add('POST', '/admin/commerce/settings/validate', static function (Request $req) use ($k): Response {
            $body = $req->body ?? $req->data;
            if (!is_array($body)) {
                throw new Exception(422, 'Invalid settings payload.');
            }
            $core = $k->omniversalSdk()->itemCommerce();
            try {
                $validation = $core->validateCompatibility($body);
                return Response::data($validation);
            } catch (\Throwable $e) {
                self::fail($e);
            }
        }, 'admin');

        // 19. Admin: save mapping and subsystem settings with database compatibility validation
        $r->add('POST', '/admin/commerce/settings', static function (Request $req) use ($k): Response {
            $body = $req->body ?? $req->data;
            if (!is_array($body)) {
                throw new Exception(422, 'Invalid settings payload.');
            }
            $user = $k->identity()->user();
            $core = $k->omniversalSdk()->itemCommerce();
            try {
                $core->saveSettings($body, $user['username'], $req->ip);
                return Response::data([
                    'saved' => true,
                    'settings' => $core->settings(),
                ]);
            } catch (\Throwable $e) {
                self::fail($e);
            }
        }, 'admin');

        // 20. Multi-Warehouse: list user warehouses & inspect selected vault
        $listWarehousesHandler = static function (Request $req) use ($k): Response {
            $user = $k->identity()->user();
            $core = $k->omniversalSdk()->itemCommerce();
            $includeItems = !empty($req->query['include_items']) || !empty($req->query['inspect']);
            try {
                $mw = $core->vaults();
                $result = $mw->listVaults($user['username'], $includeItems);
                // The vault is named the way every form in the platform names
                // it. The older alias is read as well, because the in-game
                // links still carry it, but the canonical name is the one a
                // request that uses both is read under.
                $vaultIdx = VaultSummary::requestedNumber($req->query);
                if ($vaultIdx !== null) {
                    $result['selected_vault'] = $mw->inspectVault($user['username'], $vaultIdx);
                }
                return Response::data($result);
            } catch (\Throwable $e) {
                self::fail($e);
            }
        };
        $r->add('GET', '/user/warehouses', $listWarehousesHandler, 'session');
        $r->add('GET', '/me/warehouses', $listWarehousesHandler, 'session');

        // 21. Multi-Warehouse: switch active in-game vault
        $switchWarehouseHandler = static function (Request $req) use ($k): Response {
            $user = $k->identity()->user();
            $core = $k->omniversalSdk()->itemCommerce();
            $vaultNumber = $req->int('vault_number', 0, 1000);
            try {
                return Response::data($core->vaults()->switchActiveVault($user['username'], $vaultNumber));
            } catch (\Throwable $e) {
                self::fail($e);
            }
        };
        $r->add('POST', '/user/warehouses/switch', $switchWarehouseHandler, 'session', ['vault_number' => 'integer']);
        $r->add('POST', '/me/warehouses/switch', $switchWarehouseHandler, 'session', ['vault_number' => 'integer']);

        // 22. Webshop: hierarchical categories
        $r->add('GET', '/webshop/categories', static function (Request $req) use ($k): Response {
            try {
                return Response::data(self::webshopApplication($k)->categories(empty($req->query['include_inactive'])));
            } catch (\Throwable $e) {
                self::fail($e);
            }
        });

        // 23. Webshop: dynamic faceted item catalog search
        $r->add('GET', '/webshop/items', static function (Request $req) use ($k): Response {
            try {
                return Response::data(self::webshopApplication($k)->browse($req->query));
            } catch (\Throwable $e) {
                self::fail($e);
            }
        });

        // 24. Webshop: packages & bundles with per-item tooltips
        $r->add('GET', '/webshop/packages', static function (Request $req) use ($k): Response {
            try {
                $webshop = self::webshopApplication($k);
                $request = $webshop->packageRequest($req->query);
                $packages = $webshop->packages($req->query);
                if ($request['package_id'] !== null) {
                    $user = $k->identity()->optionalUser();
                    $pkg = $webshop->package($request['package_id'], $user !== null ? $user['username'] : null, $req->query);
                    if (!$pkg) {
                        throw new Exception(404, 'Package not found.');
                    }
                    return Response::data($pkg);
                }
                return Response::data(['items' => $packages, 'total' => count($packages)]);
            } catch (\Throwable $e) {
                self::fail($e);
            }
        });

        // 25. Webshop: live MU-style tooltip & dynamic pricing preview
        $r->add('POST', '/webshop/preview-tooltip', static function (Request $req) use ($k): Response {
            $payload = $req->data;
            $charStats = isset($payload['character_stats']) && is_array($payload['character_stats']) ? $payload['character_stats'] : null;
            try {
                if (!empty($payload['package_id']) && is_numeric($payload['package_id'])) {
                    $pkg = self::webshopApplication($k)->package((int)$payload['package_id'], null, $payload);
                    if (!$pkg) {
                        throw new Exception(404, 'Package not found.');
                    }
                    return Response::data($pkg);
                }
                $itemConfig = isset($payload['item']) && is_array($payload['item']) ? $payload['item'] : $payload;
                return Response::data(self::webshopApplication($k)->customPreview($itemConfig, $charStats));
            } catch (\Throwable $e) {
                self::fail($e);
            }
        });

        // 26. Webshop: validate custom item configuration against Season & item rules
        $r->add('POST', '/webshop/validate-custom', static function (Request $req) use ($k): Response {
            $payload = $req->data;
            $itemConfig = isset($payload['item']) && is_array($payload['item']) ? $payload['item'] : $payload;
            try {
                return Response::data(self::webshopApplication($k)->validateCustom($itemConfig));
            } catch (\Throwable $e) {
                self::fail($e);
            }
        });

        // 27. Webshop: atomic multi-vault checkout
        $r->add('POST', '/webshop/buy', static function (Request $req) use ($k): Response {
            $user = $k->identity()->user();
            try {
                $result = self::webshopApplication($k)->checkout($req->data, $user['username'], $req->ip);
                return Response::data($result);
            } catch (\Throwable $e) {
                self::fail($e);
            }
        }, 'session');

        // 28. Workshop: recipes catalog
        $r->add('GET', '/workshop/recipes', static function (Request $req) use ($k): Response {
            try {
                $workshop = self::workshopApplication($k);
                $recipes = $workshop->recipes();
                $presenter = new \WebEngine\Backend\Commerce\WorkshopPresenter(
                    [$workshop, 'itemDefinition'],
                    $workshop->vocabulary()
                );
                $formatted = [];
                foreach ($recipes as $recipe) {
                    $formatted[] = $presenter->recipe($recipe);
                }
                return Response::data(['recipes' => $formatted, 'total' => count($formatted)]);
            } catch (\Throwable $e) {
                self::fail($e);
            }
        });

        // 29. Workshop: inspect player warehouse & available characters
        $r->add('GET', '/me/workshop/warehouse', static function (Request $req) use ($k): Response {
            $user = $k->identity()->user();
            $vault = max(0, (int)($req->query['vault'] ?? 0));
            try {
                $workshop = self::workshopApplication($k);
                $wh = $workshop->warehouse($user['username'], $vault);
                $vaults = $workshop->vaults($user['username']);
                $chars = $workshop->characters($user['username']);
                return Response::data([
                    'warehouse' => $wh,
                    'vaults' => $vaults,
                    'characters' => $chars,
                ]);
            } catch (\Throwable $e) {
                self::fail($e);
            }
        }, 'session');

        // 30. Workshop: atomic Chaos Machine mix
        $r->add('POST', '/me/workshop/mix', static function (Request $req) use ($k): Response {
            $user = $k->identity()->user();
            try {
                $workshop = self::workshopApplication($k);
                $submission = $workshop->submission($req->data);
                $character = (string)($submission['character'] ?? '');
                if ($character === '') {
                    $chars = $workshop->characters($user['username']);
                    foreach ($chars as $c) {
                        $cName = trim((string)($c['name'] ?? $c['Name'] ?? ''));
                        if (empty($c['blocked']) && $cName !== '') {
                            $character = $cName;
                            break;
                        }
                    }
                }
                $vaultNum = (int)($submission['vault_number'] ?? 0);
                $key = !empty($req->data['key']) && is_string($req->data['key']) ? $req->data['key'] : $workshop->mixKey();
                $result = $workshop->execute(
                    $key,
                    $user['username'],
                    (int)$submission['recipe_id'],
                    $submission['slots'],
                    $character,
                    $submission['bindings'],
                    $vaultNum
                );
                $delivery = null;
                try {
                    $delivery = $workshop->deliver($user['username'], (int)$result['id']);
                } catch (\Throwable $delErr) {
                    $delivery = ['status' => 'PENDING', 'error' => $delErr->getMessage()];
                }
                return Response::data([
                    'result' => $result,
                    'delivery' => $delivery,
                ]);
            } catch (\Throwable $e) {
                self::fail($e);
            }
        }, 'session');

        // 31. Workshop: retry pending mix delivery
        $r->add('POST', '/me/workshop/deliver/{id}', static function (Request $req, array $params) use ($k): Response {
            $id = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                throw new Exception(422, 'Invalid transaction ID.');
            }
            $user = $k->identity()->user();
            try {
                $workshop = self::workshopApplication($k);
                $delivery = $workshop->deliver($user['username'], $id);
                return Response::data($delivery);
            } catch (\Throwable $e) {
                self::fail($e);
            }
        }, 'session');
    }
}

