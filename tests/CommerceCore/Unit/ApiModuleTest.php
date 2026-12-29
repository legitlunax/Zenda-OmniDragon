<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Modules\CommerceModule;
use ZendaMod\CommerceCore\Bootstrap;
use ZendaMod\CommerceCore\Domain\Market\MarketService;

return static function (callable $check, callable $throws): void {
    $module = new CommerceModule();
    $manifest = $module->manifest();

    $check($manifest['id'] === 'commerce', 'Commerce module manifest ID is commerce');
    $check($manifest['api_version'] === 1, 'Commerce module targets API v1');
    $check($manifest['required'] === false, 'Commerce module can be administratively toggled');
    $check($manifest['depends'] === ['system'], 'Commerce module depends on system');

    $tempDir = sys_get_temp_dir() . '/zm-api-module-test-' . bin2hex(random_bytes(8));
    mkdir($tempDir . '/includes/config', 0700, true);
    mkdir($tempDir . '/includes/logs', 0700, true);
    mkdir($tempDir . '/includes/cache', 0700, true);

    try {
        $repo = new Repository($tempDir . '/includes/config');
        $repo->save('webengine', [
            'webengine_cms_installed' => true,
            'system_active' => true,
            'ip_block_system_enable' => false,
            'admins' => ['root' => 100],
        ]);
        $repo->save('backend', [
            'api' => ['enabled' => true, 'requests_per_minute' => 1000, 'max_body_bytes' => 1048576],
        ]);

        $kernel = new Kernel($tempDir, $repo);

        // Verify module registration in Kernel::modules()
        $modules = $kernel->modules()->all();
        $commerceManifest = null;
        foreach ($modules as $m) {
            if ($m['id'] === 'commerce') {
                $commerceManifest = $m;
                break;
            }
        }
        $check($commerceManifest !== null, 'Kernel automatically loads CommerceModule');
        $check($commerceManifest['enabled'] === true, 'CommerceModule is enabled by default');

        // Boot API and verify routes
        $kernel->bootApi();
        $routes = $kernel->router()->describe();
        $routeMap = [];
        foreach ($routes as $route) {
            $routeMap[$route['method'] . ' ' . $route['path']] = $route;
        }

        $expectedRoutes = [
            'GET /market/categories' => 'public',
            'GET /market/config' => 'public',
            'GET /market/browse' => 'public',
            'GET /market/listings/{id}' => 'public',
            'GET /me/market/listings' => 'session',
            'GET /me/market/history' => 'session',
            'GET /me/market/warehouse' => 'session',
            'POST /me/market/list' => 'session',
            'POST /me/market/buy' => 'session',
            'POST /me/market/cancel' => 'session',
            'POST /me/market/reclaim' => 'session',
            'POST /admin/market/listings/{id}/cancel' => 'admin',
            'GET /admin/commerce/queue' => 'admin',
            'GET /admin/commerce/transactions' => 'admin',
            'POST /admin/commerce/queue/{id}/retry' => 'admin',
            'POST /admin/commerce/transactions/{id}/refund' => 'admin',
            'GET /admin/commerce/settings' => 'admin',
            'POST /admin/commerce/settings/validate' => 'admin',
            'POST /admin/commerce/settings' => 'admin',
        ];

        foreach ($expectedRoutes as $routeKey => $expectedAccess) {
            $check(isset($routeMap[$routeKey]), 'Route registered: ' . $routeKey);
            $check($routeMap[$routeKey]['access'] === $expectedAccess, 'Route access policy matches: ' . $routeKey . ' => ' . $expectedAccess);
        }

        // Test OpenAPI generation with the new commerce routes
        $openApi = \WebEngine\Backend\Http\OpenApi::generate($kernel->router());
        $check(isset($openApi['paths']['/market/categories']['get']), 'OpenAPI includes /market/categories');
        $check(isset($openApi['paths']['/me/market/list']['post']), 'OpenAPI includes /me/market/list POST');
        $check(isset($openApi['paths']['/admin/commerce/queue']['get']), 'OpenAPI includes /admin/commerce/queue GET');

        // Test public endpoint: /market/categories
        $catReq = new Request('GET', '/market/categories');
        $catResp = $kernel->handle($catReq);
        $check($catResp->status === 200, 'GET /market/categories returns HTTP 200');
        $check(is_array($catResp->payload['data']) && count($catResp->payload['data']) === 16, 'Categories returns 16 item categories');
        $check($catResp->payload['data'][0] === 'Swords', 'Category 0 is Swords');
        // The route serves the vocabulary the container provides, so the item
        // names are not read from a class the route names. The service is
        // replaced before it is resolved, on a kernel of its own.
        $namedKernel = new Kernel($tempDir, $repo);
        $namedKernel->services()->replace('commerce.vocabulary',static function():object{
            return new class implements \ZendaMod\CommerceCore\Contracts\ItemVocabularyInterface {
                public function groups():array{return [0=>'Deployment Blades'];}
                public function excellentOptions():array{return [];}
                public function excellentOptionMap():array{return [];}
            };
        });
        $namedResp=$namedKernel->handle(new Request('GET','/market/categories'));
        $check($namedResp->status===200&&($namedResp->payload['data'][0]??'')==='Deployment Blades','The market categories route serves the vocabulary the container provides');

        // The market contract is replaceable: a deployment can serve its own
        // implementation and the route reads it. The substitute below is not
        // the market application - it is an outside implementation of the
        // named contract - and the route answers from it. The kernel of its
        // own never resolves the core, so the route needs no deployment
        // state and no connection.
        $marketContract=static function(int $fee):object{
            return new class($fee) implements \ZendaMod\CommerceCore\Contracts\MarketApplicationInterface {
                private int $fee;
                public function __construct(int $fee){$this->fee=$fee;}
                public function limits():array{return ['enabled'=>true,'fee_percent'=>$this->fee,'min_price'=>25,'max_price'=>5000000,'min_duration_days'=>2,'max_duration_days'=>14,'default_duration_days'=>5,'allowed_currencies'=>['WCOIN'],'pin_enabled'=>true,'slot_min'=>0,'slot_max'=>239];}
                public function categories():array{return [0=>'Deployment Blades'];}
                public function excellentOptions():array{return [];}
                public function formatItemDetails(array $item):array{return ['full_name'=>'Deployment Item'];}
                public function isOnline(string $account):bool{return false;}
                public function browseRequest(array $input):array{return ['filters'=>[],'page'=>1,'limit'=>20];}
                public function browse(array $input):array{return ['items'=>[],'total'=>0];}
                public function sellerListings(string $account,?string $status=null):array{return [];}
                public function purchaseHistory(string $account):array{return [];}
                public function listing(int $listingId):?array{return null;}
                public function storageGrid(string $account,array $input=[]):array{return [];}
                public function listItem(array $input,string $account,string $actorIp):array{return [];}
                public function purchase(array $input,string $account,string $actorIp):array{return [];}
                public function cancelListing(array $input,string $account,string $actorIp,?string $actorId=null):array{return [];}
                public function reclaimListing(array $input,string $account,string $actorIp,?string $actorId=null):array{return [];}
                public function vaultSummary(string $account):array{return ['vaults'=>[],'selected'=>0];}
                public function assertOffline(string $account,string $action):void{}
                public function idempotencyKey(array $input,string $prefix):string{return 'market-deployment-fixed';}
                public function newIdempotencyKey(string $prefix='market'):string{return 'market-deployment-fixed';}
            };
        };
        $marketKernel = new Kernel($tempDir, $repo);
        // The core is stubbed as well, so a route that reached into it would
        // answer with the other contract and never resolve a connection.
        $marketKernel->services()->replace('commerce.core',static function()use($marketContract):object{
            return new class($marketContract(22)) {
                private object $contract;
                public function __construct(object $contract){$this->contract=$contract;}
                public function marketApplication():object{return $this->contract;}
            };
        });
        $marketKernel->services()->replace('commerce.market-application',static fn():object=>$marketContract(11));
        $marketResp=$marketKernel->handle(new Request('GET','/market/config'));
        $check($marketResp->status===200&&(int)($marketResp->payload['data']['fee_percent']??0)===11,
            'The market configuration route answers from the contract the container provides');

        // The route reads the contract entry and not the core. Both are
        // replaced with different contracts, so the answer says which one
        // the route asked for: a route that reached into the core would
        // answer with the other fee.
        $splitKernel = new Kernel($tempDir, $repo);
        $splitKernel->services()->replace('commerce.core',static function()use($marketContract):object{
            return new class($marketContract(22)) {
                private object $contract;
                public function __construct(object $contract){$this->contract=$contract;}
                public function marketApplication():object{return $this->contract;}
            };
        });
        $splitKernel->services()->replace('commerce.market-application',static fn():object=>$marketContract(11));
        $splitResp=$splitKernel->handle(new Request('GET','/market/config'));
        $check((int)($splitResp->payload['data']['fee_percent']??0)===11,
            'The market route reads the contract the container provides and not the one the core holds');

        // The webshop contract is replaceable in the same way.
        $webshopKernel = new Kernel($tempDir, $repo);
        $webshopKernel->services()->replace('commerce.webshop-application',static function():object{
            return new class implements \ZendaMod\CommerceCore\Contracts\WebshopApplicationInterface {
                public function categories(bool $onlyEnabled=true):array{return [0=>['id'=>0,'name'=>'Deployment Shop']];}
                public function itemGroups():array{return [0=>'Deployment Blades'];}
                public function isOnline(string $account):bool{return false;}
                public function browseRequest(array $input):array{return ['filters'=>[],'page'=>1,'limit'=>24];}
                public function browse(array $input):array{return ['items'=>[],'total'=>0];}
                public function packageRequest(array $input):array{return [];}
                public function packages(array $input=[]):array{return [];}
                public function package(int $packageId,?string $account=null,array $input=[]):?array{return null;}
                public function customOverrides(array $input):array{return [];}
                public function customConfig(array $input):array{return [];}
                public function customPreviewRequest(array $input):array{return [];}
                public function customPreview(array $input,?array $characterStats=null):array{return [];}
                public function validateCustom(array $input):array{return ['ok'=>true];}
                public function checkoutRequest(array $input):array{return [];}
                public function checkout(array $input,string $account,string $actorIp):array{return [];}
                public function orders(string $account,int $limit=50):array{return [];}
                public function viewModel(string $account):array{return [];}
                public function vaultSummary(string $account):array{return ['vaults'=>[],'selected'=>0];}
                public function idempotencyKey(array $input,string $prefix):string{return 'webshop-deployment-fixed';}
                public function newIdempotencyKey(string $prefix='webshop'):string{return 'webshop-deployment-fixed';}
            };
        });
        $webshopResp=$webshopKernel->handle(new Request('GET','/webshop/categories'));
        $check($webshopResp->status===200&&($webshopResp->payload['data'][0]['name']??'')==='Deployment Shop',
            'The webshop categories route answers from the contract the container provides');

        // The Workshop contract is served on its own too. The Workshop has
        // no HTTP route, so this proves the container hands a deployment's
        // own implementation to the page that asks for it.
        $workshopContract = new class implements \ZendaMod\CommerceCore\Contracts\WorkshopApplicationInterface {
            public function vocabulary():\ZendaMod\CommerceCore\Contracts\ItemVocabularyInterface{return new \ZendaMod\CommerceCore\Domain\Market\ItemVocabulary();}
            public function limits():array{return ['slot_min'=>0,'slot_max'=>239,'max_selected_slots'=>240,'max_bindings'=>128,'max_vault_number'=>1000];}
            public function submission(array $input):array{return [];}
            public function mixKey():string{return 'workshop-'.str_repeat('b',32);}
            public function vaults(string $account):array{return ['vaults'=>[],'selected'=>0];}
            public function recipes():array{return [];}
            public function characters(string $account):array{return [];}
            public function warehouse(string $account,int $vaultNumber=0):array{return ['items'=>[],'width'=>8,'height'=>15];}
            public function itemDefinition(int $group,int $index):?array{return null;}
            public function results(string $account,int $transaction):array{return [];}
            public function deliver(string $account,int $transaction):array{return [];}
            public function execute(string $key,string $account,int $recipeId,array $slots,string $character='',array $bindings=[],int $vaultNumber=0):array{return ['id'=>1,'outcome'=>['success'=>true]];}
        };
        $workshopKernel = new Kernel($tempDir, $repo);
        $workshopKernel->services()->replace('commerce.workshop-application',static fn():object=>$workshopContract);
        $check($workshopKernel->services()->get('commerce.workshop-application')===$workshopContract,
            'The container serves the Workshop contract a deployment provides');

        // -- The warehouse route asks for what it advertises --
        //
        // The route published include_items and inspect as the way to ask for
        // the contents of a vault, and handed the answer to a service method
        // that took one argument, so the question was discarded and every
        // response carried every item of every vault.
        $wsWarehouseAsked = new stdClass();
        $wsWarehouseAsked->includeItems = null;
        $wsWarehouseAsked->inspected = null;
        $wsWarehouseAsked->switched = null;
        $wsWarehouseCore = new class($wsWarehouseAsked) {
            public stdClass $asked;
            public function __construct(stdClass $asked) { $this->asked = $asked; }
            public function multiWarehouse(): object
            {
                $asked = $this->asked;
                return new class($asked) implements \WebEngine\Backend\Omniversal\ItemVaultsInterface {
                    public stdClass $asked;
                    public function __construct(stdClass $asked) { $this->asked = $asked; }
                    public function listVaults(string $account, bool $includeItems = false): array
                    {
                        $this->asked->includeItems = $includeItems;
                        return ['account'=>$account,'model'=>'split_table','active_vault'=>0,'active_vault_id'=>0,'vaults'=>[]];
                    }
                    public function inspectVault(string $account, int $vaultId = 0, bool $isActive = false): array
                    {
                        $this->asked->inspected = $vaultId;
                        return ['vault_id'=>$vaultId,'items'=>[]];
                    }
                    public function switchActiveVault(string $account, int $vaultNumber = 0): array
                    {
                        $this->asked->switched = $vaultNumber;
                        return ['account'=>$account,'active_vault'=>$vaultNumber];
                    }
                };
            }
        };
        $wsWarehouseKernel = new Kernel($tempDir, $repo);
        $wsWarehouseKernel->services()->replace('omniversal.item-vaults', static fn():object => $wsWarehouseCore->multiWarehouse());
        $_SESSION = [
            'valid' => true,
            'userid' => 10,
            'username' => 'regularplayer',
            'timeout' => time(),
            'csrf_token' => bin2hex(random_bytes(32)),
        ];
        $wsWarehouseResp = $wsWarehouseKernel->handle(new Request('GET','/user/warehouses'));
        $check($wsWarehouseResp->status===200, 'The warehouse route answers a signed-in player.');
        $check($wsWarehouseAsked->includeItems===false,
            'A warehouse list asks for no items unless the request asks for them.');
        $wsWarehouseAsked->includeItems = null;
        $wsWarehouseItemsResp = $wsWarehouseKernel->handle(new Request('GET','/user/warehouses',[],[],['include_items'=>'1']));
        $check($wsWarehouseItemsResp->status===200, 'The warehouse route answers a request that asks for the items.');
        $check($wsWarehouseAsked->includeItems===true,
            'A request that asks for the items is asked of the service, instead of being answered with every item of every vault anyway.');

        // -- The route answers the vault the request names --
        //
        // The route read only `vault`, so a request that named a vault the
        // way every form in the platform names it was answered as if it had
        // named none at all: the response carried no vault at all, and the
        // caller could not tell that from a request that named no vault.
        $wsWarehouseNamedResp = $wsWarehouseKernel->handle(new Request('GET','/user/warehouses',[],[],['vault_number'=>'2']));
        $check($wsWarehouseNamedResp->status===200, 'The warehouse route answers a request that names a vault.');
        $check($wsWarehouseAsked->inspected===2,
            'A request that names a vault the way every form in the platform names it is answered with that vault.');
        $check(isset($wsWarehouseNamedResp->payload['data']['selected_vault']),
            'The answered vault is presented under the name the route publishes.');
        $wsWarehouseAsked->inspected = null;
        $wsWarehouseLegacyResp = $wsWarehouseKernel->handle(new Request('GET','/user/warehouses',[],[],['vault'=>'3']));
        $check($wsWarehouseAsked->inspected===3,
            'A request that names a vault the way the in-game links name it is still answered with that vault.');
        $wsWarehouseAsked->inspected = null;
        $wsWarehouseUnusableResp = $wsWarehouseKernel->handle(new Request('GET','/user/warehouses',[],[],['vault_number'=>'abc']));
        $check($wsWarehouseUnusableResp->status===200, 'A request that names a vault that is not a number is still answered.');
        $check($wsWarehouseAsked->inspected===null,
            'A request that names no usable vault is answered without one, instead of with the primary one.');
        $check(!isset($wsWarehouseUnusableResp->payload['data']['selected_vault']),
            'No vault is presented when the request names none.');

        // A read may accept the older name. A change of state may not: the
        // write route still demands the name the contract declares, so a
        // caller that spelled it the old way is refused instead of having
        // its intent guessed.
        $wsWarehouseCsrf = $_SESSION['csrf_token'];
        $wsSwitchResp = $wsWarehouseKernel->handle(new Request('POST','/user/warehouses/switch',['vault_number'=>'2'],['X-CSRF-Token'=>$wsWarehouseCsrf]));
        $check($wsSwitchResp->status===200 && $wsWarehouseAsked->switched===2,
            'A vault switch that names the vault the way the contract declares it still switches that vault.');
        $wsWarehouseAsked->switched = null;
        $wsSwitchAliasResp = $wsWarehouseKernel->handle(new Request('POST','/user/warehouses/switch',['vault'=>'2'],['X-CSRF-Token'=>$wsWarehouseCsrf]));
        $check($wsSwitchAliasResp->status===422,
            'A vault switch that names the vault the old way is refused, instead of being guessed at.');
        $check($wsWarehouseAsked->switched===null,
            'A refused vault switch changes nothing.');

        // Test unauthenticated access to /me/market/listings returns 401
        $_SESSION = [];
        $meReq = new Request('GET', '/me/market/listings');
        $meResp = $kernel->handle($meReq);
        $check($meResp->status === 401, 'Unauthenticated /me/market/listings rejected with 401');

        // Test unauthenticated access to /admin/commerce/queue returns 401
        $adminReq = new Request('GET', '/admin/commerce/queue');
        $adminResp = $kernel->handle($adminReq);
        $check($adminResp->status === 401, 'Unauthenticated /admin/commerce/queue rejected with 401');

        // Test non-admin session access to /admin/commerce/queue returns 403
        $_SESSION = [
            'valid' => true,
            'userid' => 10,
            'username' => 'regularplayer',
            'timeout' => time(),
            'csrf_token' => bin2hex(random_bytes(32)),
        ];
        $playerAdminResp = $kernel->handle($adminReq);
        $check($playerAdminResp->status === 403, 'Non-admin session to /admin/commerce/queue rejected with 403');

        // Test Request helper methods
        $reqData = new Request('POST', '/test', [
            'slot' => 5,
            'price' => '1000',
            'invalid_int' => 'abc',
            'str' => '  hello  ',
        ]);
        $check($reqData->int('slot') === 5, 'Request::int parses int directly');
        $check($reqData->int('price') === 1000, 'Request::int parses numeric string');
        $check($reqData->optionalInt('slot') === 5, 'Request::optionalInt parses present int');
        $check($reqData->optionalInt('missing', 42) === 42, 'Request::optionalInt returns default for missing');
        $check($reqData->optionalString('str') === 'hello', 'Request::optionalString trims present string');
        $check($reqData->optionalString('missing', 'def') === 'def', 'Request::optionalString returns default for missing');

        $throws(static function () use ($reqData) {
            $reqData->int('invalid_int');
        }, 'Request::int throws on non-numeric string', Exception::class);

        $throws(static function () use ($reqData) {
            $reqData->int('slot', 10, 20);
        }, 'Request::int throws when value below minimum', Exception::class);

    } finally {
        // Cleanup tempDir
        if (is_dir($tempDir)) {
            $it = new RecursiveDirectoryIterator($tempDir, RecursiveDirectoryIterator::SKIP_DOTS);
            $files = new RecursiveIteratorIterator($it, RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($files as $file) {
                if ($file->isDir()) {
                    rmdir($file->getRealPath());
                } else {
                    unlink($file->getRealPath());
                }
            }
            rmdir($tempDir);
        }
    }
};

