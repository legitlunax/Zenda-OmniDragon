<?php
declare(strict_types=1);
namespace WebEngine\Backend;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Http\Router;
use WebEngine\Backend\Modules\Registry;
use WebEngine\Backend\Security\RateLimiter;
use WebEngine\Backend\Security\SessionIdentity;
use WebEngine\Backend\Support\Logger;
use WebEngine\Backend\Support\RequestContext;
use WebEngine\Backend\Support\SafePath;

/**
 * Modular Backend Service Kernel & Container Orchestrator.
 *
 * @author Gonzalo Ciocca <gonzalo.ciocca@hotmail.com>
 */
final class Kernel
{
    private static array $instances = [];
    private static ?array $defaultSettings = null;
    private string $root;
    private Repository $configuration;
    private Container $container;
    private Router $router;
    private Events $events;
    private ?Registry $registry = null;
    private ?array $cachedSettings = null;
    private int $cachedSettingsGeneration = -1;
    private bool $booted = false;
    public static function instance(string $root): self { $key = realpath($root) ?: $root; return self::$instances[$key] ?? (self::$instances[$key] = new self($key)); }
    public function __construct(string $root, ?Repository $config = null)
    {
        $this->root = $root; $this->configuration = $config ?? new Repository($root . '/includes/config');
        $this->container = new Container(); $this->router = new Router(); $this->events = new Events();
        $this->container->set('connections', function (): ConnectionProvider { return new ConnectionProvider($this->config(), $this->settings()['database']['shared_connections']); });
        $this->container->set('identity', function (): SessionIdentity { return new SessionIdentity($this->config()); });
        $this->container->set('control_center', function (): ControlCenter\ControlCenter {
            return new ControlCenter\ControlCenter($this->config(), $this->identity(), new ControlCenter\WorkspaceCatalog($this->root.'/admincp/modules'), $this->root.'/admincp/views/control-center.php', new ControlCenter\OverviewSummary(), function(): Omniversal\OmniversalSdkInterface { return $this->omniversalSdk(); });
        });
        Commerce\ItemCommerceRuntime::register($this);
        $this->container->set('localization.catalog', function (): Localization\Catalog { return new Localization\Catalog($this->root.'/includes/languages'); });
        $this->container->set('localization.editor', function (): Localization\Editor { return new Localization\Editor($this->container->get('localization.catalog')); });
        $this->container->set('localization.visitor', function (): Localization\VisitorLanguage { return new Localization\VisitorLanguage($this->container->get('localization.catalog'),new Localization\CountryLookup($this->root.'/includes/cache/localization'),$this->settings()['security']['trusted_proxies']); });
        $this->container->set('logger', function (): Logger {
            $development = false;
            try { $development = $this->settings()['diagnostics']['mode'] === 'development'; } catch (\Throwable $ignored) {}
            return new Logger($this->root . '/includes/logs/backend.jsonl', null, $development);
        });
        $this->container->set('rate_limiter', function (): RateLimiter { return new RateLimiter($this->root . '/includes/cache/backend-rate-limits'); });
        $this->container->set('universal.manager', function (): Database\Universal\UniversalDatabaseManager {
            // The evidence cache belongs to the configuration the manager
            // serves, so it is resolved from that configuration.
            return new Database\Universal\UniversalDatabaseManager($this->connections(), $this->config(), $this->config()->cacheFile('universal-schema.cache.json'));
        });
        $this->container->set('universal.db', function (): Database\Universal\UniversalDataAccess {
            return $this->universal()->dataAccess();
        });
        $this->container->set('omniversal.sdk', function (): Omniversal\OmniversalSdkInterface {
            return new Omniversal\OmniversalSdk(
                function(): Database\Universal\UniversalDataAccessInterface { return $this->universalDb(); },
                function(): Database\Universal\ConnectionHistoryReaderInterface { return $this->universalDb(); },
                function(): Database\Universal\GameDataInterface { return new Database\Universal\GameData($this->universalDb()->storage()); },
                function(): Database\Universal\WorldDataInterface { return new Database\Universal\WorldData($this->connections(), $this->universalDb()->mapping(), $this->universalDb()->capabilities()); },
                function(): Database\Universal\CommandGatewayInterface { return new Database\Universal\CommandGateway($this->router(), $this->identity()); },
                function(): Database\Universal\TaskGatewayInterface { return $this->container->get('universal.tasks'); },
                function(): Modules\Registry { return $this->modules(); },
                function(): Omniversal\ApiPolicyInterface { return new Omniversal\ApiPolicy($this->config(), $this->logger()); },
                function(): Omniversal\OverviewCountsInterface { return $this->container->get('omniversal.overview'); },
                function(): Omniversal\OverviewDirectoryInterface { return $this->container->get('omniversal.overview'); },
                function(): Omniversal\NewsSettingsInterface { return new Omniversal\NewsSettings($this->config(), $this->logger(), $this->root . '/includes/config/modules/news.xml'); },
                function(): Omniversal\DownloadSettingsInterface { return new Omniversal\DownloadSettings($this->config(), $this->logger(), $this->root . '/includes/config/modules/downloads.xml'); },
                function(): Omniversal\RankingSettingsInterface { return new Omniversal\RankingSettings($this->config(), $this->logger(), $this->root . '/includes/config/modules/newrankings.xml'); },
                function(): Omniversal\EmailSettingsInterface { return new Omniversal\EmailSettings($this->config(), $this->logger(), $this->root . '/includes/config/email.xml'); },
                function(): Omniversal\WebsiteSettingsInterface { return new Omniversal\WebsiteSettings($this->config(), $this->logger()); },
                function(): Omniversal\PlayerStorageInterface {
                    // One vocabulary for every game container: the editor, the
                    // player pages and every other consumer ask the SDK, and
                    // the SDK asks the reviewed storage authority. The
                    // catalogue only answers an item's footprint, which the 2D
                    // grid needs to place it.
                    // Reads need only the storage authority. Resolve commerce
                    // evidence only when an operation asks for item dimensions.
                    return new Omniversal\PlayerStorage($this->universalDb()->storage(),function(array $item):array{
                        $catalog=$this->omniversalSdk()->itemCommerce()->catalog();
                        $dimensions=$catalog->dimensions((int)($item['group']??0),(int)($item['index']??0));
                        return ['w'=>(int)$dimensions['width'],'h'=>(int)$dimensions['height']];
                    },$this->universalDb()->capabilities());
                },
                function(): Omniversal\PlayerDirectoryInterface {
                    return new Omniversal\PlayerDirectory($this->connections()->get('MuOnline'),$this->connections()->get('Me_MuOnline'),$this->omniversalSdk()->playerStorage());
                },
                function(): Omniversal\PlayerModerationInterface {
                    return new Omniversal\PlayerModeration($this->connections()->get('Me_MuOnline'),null,
                        function():void { $this->omniversalSdk()->tasks()->invalidate(); },
                        static function(array $ips):void {
                            $encoded=encodeCache($ips);
                            if($encoded===false||!updateCacheFile('blocked_ip.cache',$encoded))throw new \RuntimeException('Could not save the website IP block cache.');
                        });
                },
                function(): Omniversal\PlayerCurrencyAdjustmentInterface {
                    // A single game session owns the balance and qualified account/web log transaction.
                    return new Omniversal\PlayerCurrencyAdjustment($this->connections()->get('MuOnline')->db,$this->config()->legacy());
                },
                function(): Omniversal\PlayerEditorInterface {
                    global $custom;
                    $db=$this->connections()->get('MuOnline');$web=$this->config()->legacy();
                    return new Omniversal\PlayerEditor($db->db,$web,$this->config()->json('vipshop',[]),$this->config()->json('characterpanel',[]),$custom['character_class']??[],new Commerce\CreditCurrencies($db,$web),$this->serverModes()->adapter());
                },
                function(): Omniversal\PlayerCurrencyDirectoryInterface {
                    return new Omniversal\PlayerCurrencyDirectory($this->connections()->get('ZendaWeb'),
                        defined('ZendaWeb_CREDITS_CONFIG')?(string)constant('ZendaWeb_CREDITS_CONFIG'):'ZendaWeb_CREDITS_CONFIG',
                        defined('ZendaWeb_CREDITS_LOGS')?(string)constant('ZendaWeb_CREDITS_LOGS'):'ZendaWeb_CREDITS_LOGS');
                },
                function(): Omniversal\CurrencyDefinitionsInterface {
                    $settings=$this->config()->legacy();
                    return new Omniversal\CurrencyDefinitions($this->connections()->get('ZendaWeb'),
                        function($database,int $id,?array $replacement)use($settings):void {
                            // Fresh policy instance on the exact writer session: no stale definition cache.
                            (new Commerce\CreditCurrencies($database,$settings,'ZendaWeb',function(string $name):array{return $this->config()->json($name,[]);}))->assertDefinitionChangeAllowed($id,$replacement);
                        },defined('ZendaWeb_CREDITS_CONFIG')?(string)constant('ZendaWeb_CREDITS_CONFIG'):'ZendaWeb_CREDITS_CONFIG');
                },
                function(): Omniversal\SchemaCatalogInterface {
                    return new Omniversal\SchemaCatalog(function(string $connection) { return $this->connections()->get($connection); });
                },
                function(): Omniversal\VipSettingsInterface {
                    return new Omniversal\VipSettings($this->config(), function(string $connection) { return $this->connections()->get($connection); });
                },
                function(): Omniversal\PlayerVisualInterface {
                    // The SDK owns the visual reads. Commerce only presents an
                    // item and never authorizes the inspection.
                    return new Omniversal\PlayerVisual($this->omniversalSdk(), function () {
                        return $this->omniversalSdk()->itemCommerce();
                    }, function (): bool {
                        return Security\AdminPolicy::isOwner((array)($this->config()->legacy()['admins'] ?? []), (string)($_SESSION['username'] ?? ''));
                    });
                },
                function(): Omniversal\AccountsInterface {
                    // The account mechanism keeps its own composition: the legacy
                    // facade owns the credential helpers, its connection and the
                    // password codec, so the gateway never rebuilds them.
                    $legacy = $this->config()->legacy();
                    $account = new \Account();
                    $workflows = $this->container->get('account.workflows')->forAccount(
                        $account, $account->memuonline,
                        \WebEngine\Backend\Game\PasswordCodec::fromConfig($legacy),
                        (bool)($legacy['error_reporting'] ?? false), '1111111111111');
                    return new Omniversal\Accounts($workflows,
                        new Account\LoginCredentials(new Account\LegacyLoginRepository($account)),
                        $this->container->get('account.dashboard'));
                },
                function(): Omniversal\CharactersInterface {
                    return new Omniversal\Characters($this->container->get('legacy.character_panel'), $this->container->get('character.market'));
                },
                function(): Omniversal\CommerceInterface {
                    return new Omniversal\Commerce(new Commerce\CreditCurrencies($this->connections()->get('MuOnline'), $this->config()->legacy()), function(): Commerce\CreditCurrencies {
                        // Preserve the administration usage reader's account connection, not the wallet's game connection.
                        return new Commerce\CreditCurrencies($this->connections()->get('Me_MuOnline'), $this->config()->legacy(), 'Me_MuOnline',
                            function(string $name):array{return $this->config()->json($name,[]);});
                    });
                },
                function(): Omniversal\EventsInterface {
                    return new Omniversal\Events($this->container->get('calendar'));
                },
                function(): Omniversal\GuildsInterface {
                    return new Omniversal\Guilds($this->container->get('legacy.guilds'));
                },
                function(): Omniversal\LotteryInterface {
                    return new Omniversal\Lottery($this->container->get('account.lottery'));
                },
                function(): Omniversal\SocialSharingInterface {
                    return new Omniversal\SocialSharing($this->container->get('social.campaigns'), $this->container->get('social.rewards'));
                },
                function(): Omniversal\DiscordInterface {
                    return new Omniversal\Discord($this->container->get('discord.settings'), $this->container->get('discord.links'), $this->container->get('discord.flow'));
                },
                function(): Omniversal\SupportInterface {
                    return new Omniversal\Support($this->container->get('legacy.support'));
                },
                function(): Omniversal\CastleSiegeInterface {
                    return new Omniversal\CastleSiege($this->container->get('castle.siege'));
                },
                function(): Omniversal\PaymentsInterface {
                    return new Omniversal\Payments($this->container->get('payments.shop'));
                },
                function(): Omniversal\PublicSiteInterface {
                    return new Omniversal\PublicSite($this->container->get('public.content'),
                        new PublicSite\Branding($this->config(), new PublicSite\BrandAssets($this->root.'/assets/brand')),
                        $this->container->get('public.home-rankings'), $this->container->get('public.ticker'));
                },
                function(): Omniversal\ServerModesInterface {
                    return new Omniversal\ServerModes($this->serverModes(), $this->autoDraft(),
                        new Database\Universal\Commerce\CommerceSetup($this->config(), function(): Database\Universal\Commerce\Contracts\SqlConnectionInterface {
                            return new Database\Universal\Commerce\PdoMssqlConnection($this->connections()->get('ZendaWeb'));
                        }, Database\Universal\Commerce\TrustedItemContracts::serialAllocators(), function(): ?Database\Universal\CapabilityRegistry {
                            // The measurement the authority published, read from
                            // the schema cache. It is evidence about this
                            // deployment, so a candidate carries it instead of
                            // the profile geometry.
                            return $this->universal()->cachedRegistry();
                        }));
                },
                function(): Omniversal\RankingsInterface {
                    return new Omniversal\Rankings($this->container->get('rankings.reader'),
                        new Rankings\Visibility((array)$this->config()->json('halloffame',[]), (array)$this->config()->json('hallofhonor',[]), (array)$this->config()->json('guilds',[])));
                },
                function(): Omniversal\ItemCommerceInterface {
                    return $this->services()->get('omniversal.item-commerce-runtime');
                }
            );
        });
        $this->container->set('universal.sdk', function (): Omniversal\OmniversalSdkInterface {
            // Historical service ID delegates inward; it cannot own SDK composition.
            return $this->omniversalSdk();
        });
        $this->container->set('omniversal.overview', function (): Omniversal\MappedOverviewReads {
            return new Omniversal\MappedOverviewReads($this->connections(),$this->config(),
                function(): Database\Universal\UniversalDataAccess { return $this->universalDb(); });
        });
        $this->container->set('game', function (): Game\ReadService { return new Game\ReadService($this->connections(), $this->universalDb()); });
        $this->container->set('tasks', function (): Database\Universal\TaskGatewayInterface { return $this->omniversalSdk()->tasks(); });
        $this->container->set('universal.tasks', function (): Database\Universal\TaskGatewayInterface {
            return new Database\Universal\Tasks\Scheduler(
                function(){return $this->connections()->get('ZendaWeb');},
                $this->root.'/includes/cron', $this->root.'/includes/cache',
                static function(string $path){
                    $previous = RequestContext::scope('tasks', 'run-task');
                    try { return (static function(string $task){return include $task;})($path); }
                    finally { RequestContext::restore($previous); }
                },
                null,
                function(\Throwable $error):void{
                    $context = RequestContext::current();
                    $this->logger()->error($context !== null ? $context->id() : bin2hex(random_bytes(8)), $error,
                        ['module'=>'tasks','operation'=>'run-due','error_id'=>'TASK_EXECUTION_FAILED']);
                }
            );
        });
        $this->container->set('calendar', function (): \EventCalendar { return new \EventCalendar($this->root . '/includes/config/events.json'); });
        $this->container->set('rankings.reader', static function (): \NewRankings { return new \NewRankings(); });
        $this->container->set('public.content', function (): PublicSite\Content { return new PublicSite\Content($this->config(), $this->root, static function(int $limit){ return (new PublicSite\HomeNews(__PATH_NEWS_CACHE__,__BASE_URL__,__PATH_TEMPLATE_IMG__))->prepare(array_slice((array)loadCache('news.cache'),0,$limit)); }); });
        $this->container->set('public.profiles', function (): PublicSite\Profiles { return new PublicSite\Profiles($this->connections(), $this->config(), function(){ return $this->container->get('discord.links'); }); });
        $this->container->set('public.dataset', function (): PublicSite\Dataset { return PublicSite\Dataset::instance($this->root); });
        $this->container->set('public.presentation', function (): PublicSite\Presentation { return PublicSite\Presentation::instance($this->root); });
        $this->container->set('commerce.buyzen', function (): Commerce\BuyZen {
            // The exchange asks the gateway; it never opens a connection itself.
            return new Commerce\BuyZen($this->services()->get('commerce.api')->currencies(), $this->config()->xml('usercp.buyzen') ?? []);
        });
        // ItemCommerceRuntime owns API construction and feature binding. The
        // historical commerce.api registration delegates to that same instance.
        $this->container->set('public.shell', static function (): PublicSite\Shell {
            return new PublicSite\Shell(static function(){ return (new \Account())->getOnlineAccountCount(); });
        });
        $this->container->set('public.ticker', function (): PublicSite\RankingTicker {
            return new PublicSite\RankingTicker(
                function(){ return $this->config()->xml('newrankings'); },
                function(){ return $this->container->get('rankings.reader'); },
                function(){ return $this->container->get('rankings.honor'); },
                function():bool { return (new Rankings\Visibility([],$this->config()->json('hallofhonor',[])))->hallShown('hallofhonor'); }
            );
        });
        $this->container->set('public.home-events', function (): PublicSite\HomeEvents {
            return new PublicSite\HomeEvents(function(){ return new \EventCalendar($this->root . '/includes/config/events.json'); });
        });
        $this->container->set('public.home-rankings', function (): PublicSite\HomeRankings {
            return new PublicSite\HomeRankings(function(){ return $this->container->get('rankings.reader'); });
        });
        $this->container->set('social.campaigns', function (): SocialSharing\Campaigns { return new SocialSharing\Campaigns($this->config()->json('socialshares')); });
        $this->container->set('discord.settings',function():Discord\Settings{return new Discord\Settings($this->config()->json('discordlink',Discord\Settings::defaults()));});
        $this->container->set('discord.client',function():Discord\Client{return new Discord\Client($this->container->get('discord.settings'));});
        $this->container->set('discord.links',function():Discord\Links{
            $db=$this->connections()->get('ZendaWeb');$cfg=$this->config()->json('voteshop',[]);
            return new Discord\Links($db,$this->container->get('discord.settings'),null,'dbo.ZendaWeb_DISCORD_LINKS','dbo.ZendaWeb_VOTESHOP_POINTS',new Commerce\CreditCurrencies($db,$this->config()->legacy(),'ZendaWeb'),(string)($cfg['points_credit_config']??''),(string)($cfg['points_name']??'Vote Points'));
        });
        $this->container->set('discord.flow',function():Discord\LinkFlow{return new Discord\LinkFlow($this->container->get('discord.settings'),$this->container->get('discord.client'),$this->container->get('discord.links'));});
        $this->container->set('social.rewards', function (): SocialSharing\Rewards {
            $db=$this->connections()->get('ZendaWeb');$cfg=$this->config()->json('voteshop',[]);
            return new SocialSharing\Rewards($db,$this->container->get('social.campaigns'),!empty($cfg['active']),null,'dbo.ZendaWeb_SOCIAL_SHARES','dbo.ZendaWeb_VOTESHOP_POINTS',new Commerce\CreditCurrencies($db,$this->config()->legacy(),'ZendaWeb'),(string)($cfg['points_credit_config']??''),(string)($cfg['points_name']??'Vote Points'));
        });
        // Community Rewards owns one shared VoteShop per request instead of each controller building its own.
        $this->container->set('community.rewards', function (): \VoteShop { return new \VoteShop(); });
        $this->container->set('payments.shop', function (): \VIPShop { return new \VIPShop($this->connections()->get('MuOnline'), $this->config()->json('vipshop')); });
        $this->container->set('account.dashboard', function (): Account\Dashboard {
            return Account\Dashboard::fromRepositories(
                new Account\LegacyAccountReadRepository(new \common()),
                function(){return $this->container->get('payments.shop');},
                // The wallet belongs to the SDK commerce gateway, so the
                // overview reads the configured currencies and their balances
                // through it instead of through a second wallet service.
                function(){return new Account\UniversalCreditReadRepository($this->omniversalSdk()->commerce());},
                new Account\UniversalConnectionHistoryReadRepository($this->universalSdk())
            );
        });
        $this->container->set('account.workflows', static function (): Account\WorkflowFactory {
            return new Account\WorkflowFactory();
        });
        $this->container->set('admin.player_editor', function (): Omniversal\PlayerEditorInterface {
            // Historical service ID delegates inward; it cannot compose a second writer.
            return $this->omniversalSdk()->playerEditor();
        });
        // The handles are resolved on demand: a cached Hall of Honor list needs no connection.
        $this->container->set('rankings.honor', function (): Payments\HallOfHonor { return new Payments\HallOfHonor(
            function(){ return $this->connections()->get('MuOnline'); },
            function(){ return $this->connections()->get('Me_MuOnline'); },
            $this->config()->json('hallofhonor'),$this->root.'/includes/cache/hall-of-honor.cache'); });
        $this->container->set('legacy.support', function (): \SupportTickets { return new \SupportTickets($this->connections()->get('ZendaWeb'), $this->config()->json('supporttickets')); });
        $this->container->set('legacy.character_panel', function (): \CharacterPanel {
            global $custom;
            return new \CharacterPanel($this->connections()->get('MuOnline'), $this->config()->json('characterpanel'), $custom['character_class'] ?? [], $this->config()->legacy(), $this->serverModes()->adapter());
        });
        $this->container->set('legacy.guilds', function (): \Guilds { return new \Guilds($this->connections()->get('MuOnline')->db, $this->config()->json('guilds'), $this->config()->legacy()); });
        $this->container->set('account.gift_codes', function (): Account\GiftCodes {
            $db=$this->connections()->get('MuOnline');
            return new Account\GiftCodes($db,new Commerce\CreditCurrencies($db,$this->config()->legacy()),$this->config()->json('giftcode',[]),Commerce\VipConfiguration::resolve($this->config()->json('vipshop',[]),$this->config()->json('vip',[])));
        });
        $this->container->set('account.lottery', function (): Lottery\Service {
            $db=$this->connections()->get('MuOnline');$wallet=new Commerce\CreditCurrencies($db,$this->config()->legacy());
            $shop=$this->config()->json('vipshop',[]);$vip=Commerce\VipConfiguration::resolve($shop,$this->config()->json('vip',[]));
            return new Lottery\Service(new Lottery\SqlRepository($db,$wallet),new Lottery\ConfiguredRewards($db,$wallet,$vip,$shop),!empty($this->config()->json('lottery',['active'=>true])['active']));
        });
        $this->container->set('castle.siege', function (): CastleSiege\Service {
            $db=$this->connections()->get('MuOnline');$wallet=new Commerce\CreditCurrencies($db,$this->config()->legacy());
            $shop=$this->config()->json('vipshop',[]);$vip=$this->config()->json('vip',[]);
            $settings=$this->config()->json('castlesiege',[]);if(!isset($settings['timezone']))$settings['timezone']=date_default_timezone_get();
            return new CastleSiege\Service(new CastleSiege\SqlRepository($db,$wallet),new CastleSiege\ConfiguredRewards($db,$wallet,$vip,$shop),$settings,
                function(array $changed):void{$this->config()->update('castlesiege',static function(array $stored)use($changed):array{return array_replace($stored,$changed);});},null,
                static function(\Throwable $error):void{\WebEngine\Backend\Support\ErrorHandler::report($error,'castle.siege','settings.audit','CASTLE_SIEGE_AUDIT_FAILED');},
                function():bool{return $this->legacyEnabled('castlesiege')&&$this->serverModes()->supports('castle_siege');});
        });
        $this->container->set('character.market', function (): Character\Market {
            $db=$this->connections()->get('MuOnline');
            return new Character\Market($db,new Commerce\CreditCurrencies($db,$this->config()->legacy()),$this->config()->xml('marketchar',true)??[],$this->serverModes()->adapter(),function():array{
                // The configured CommerceCore contract is also used by public equipment.
                // Do not depend on an optional/stale universal discovery cache for sales.
                return Character\Armory::commerceMetadata($this->omniversalSdk()->itemCommerce()->settings());
            });
        });
        foreach(glob($this->root . '/includes/backend/providers/*.php') as $file) {
            $provider = require $file;
            if(!is_callable($provider)) throw new \LogicException('Service provider must return a callable.');
            $provider($this);
        }
    }
    /**
     * Attach the commerce features a module may reach through the gateway.
     *
     * Commerce Core owns the payload and the error boundary; the kernel owns
     * the services that own persistence. Each factory is resolved on first use,
     * so a page that never opens the lottery never builds one.
     */

    public function root(): string { return $this->root; }
    public function config(): Repository { return $this->configuration; }
    public function services(): Container { return $this->container; }
    public function router(): Router { return $this->router; }
    public function events(): Events { return $this->events; }
    public function logger(): Logger { return $this->container->get('logger'); }
    public function connections(): ConnectionProvider { return $this->container->get('connections'); }
    public function universal(): Database\Universal\UniversalDatabaseManager { return $this->container->get('universal.manager'); }
    public function universalDb(): Database\Universal\UniversalDataAccess { return $this->container->get('universal.db'); }
    public function universalSdk(): Omniversal\OmniversalSdkInterface { return $this->omniversalSdk(); }
    public function omniversalSdk(): Omniversal\OmniversalSdkInterface { return $this->container->get('omniversal.sdk'); }
    public function identity(): SessionIdentity { return $this->container->get('identity'); }
    public function controlCenter(): ControlCenter\ControlCenter { return $this->container->get('control_center'); }
    public function settings(): array
    {
        $generation = $this->configuration->generation();
        if ($this->cachedSettings !== null && $this->cachedSettingsGeneration === $generation) {
            return $this->cachedSettings;
        }
        $defaults = self::$defaultSettings ?? (self::$defaultSettings = require dirname(__DIR__) . '/defaults.php');
        $stored = $this->config()->json('backend', []);
        $settings = array_replace_recursive($defaults, $stored);
        // Retired module lifecycle lists are never read: a stored deployment keeps them harmless.
        unset($settings['modules']['disabled'], $settings['modules']['legacy_disabled']);
        foreach (['enabled' => 'api', 'shared_connections' => 'database'] as $key => $section) if (!is_bool($settings[$section][$key])) throw new \RuntimeException('Invalid backend boolean setting.');
        foreach (['max_body_bytes','requests_per_minute'] as $key) if (!is_int($settings['api'][$key]) || $settings['api'][$key] < 1) throw new \RuntimeException('Invalid API limit.');
        if (!is_array($settings['security']['trusted_proxies'])) throw new \RuntimeException('Invalid trusted proxy list.');
        if (!in_array($settings['diagnostics']['mode'] ?? null, ['production', 'development'], true)) throw new \RuntimeException('Invalid diagnostics mode.');
        $this->cachedSettingsGeneration = $generation;
        return $this->cachedSettings = $settings;
    }
    public function normalizeProxy(array $server): array
    {
        // Only explicitly trusted direct peer addresses may provide forwarding headers.
        $trusted=(array)$this->settings()['security']['trusted_proxies'];
        if (!in_array($server['REMOTE_ADDR'] ?? '', $trusted, true)) return $server;
        $client = $server['HTTP_CF_CONNECTING_IP'] ?? '';
        if (!filter_var($client, FILTER_VALIDATE_IP)) {
            // A reverse proxy that is not Cloudflare reports the client in the
            // standard forwarded header, as a chain of addresses. The chain is
            // read from the right, and the first address that is not one of our
            // own trusted proxies is the client: a client cannot forge it,
            // because every proxy in front of it appends to the chain.
            $chain=array_reverse(array_map('trim',explode(',',(string)($server['HTTP_X_FORWARDED_FOR']??''))));
            foreach ($chain as $candidate) {
                if ($candidate===''||in_array($candidate,$trusted,true)) continue;
                if (filter_var($candidate,FILTER_VALIDATE_IP)) { $client=$candidate; break; }
            }
        }
        if (filter_var($client, FILTER_VALIDATE_IP)) $server['REMOTE_ADDR'] = $client;
        $proto = strtolower($server['HTTP_X_FORWARDED_PROTO'] ?? '');
        if ($proto === 'https' || $proto === 'http') $server['HTTPS'] = $proto === 'https' ? 'on' : 'off';
        return $server;
    }
    public function profiles(array $legacy): array
    {
        return (new Game\ServerModes($this->root, $this->config(), $this->registeredProfiles($legacy)))->profiles();
    }
    private function registeredProfiles(array $legacy): array
    {
        foreach ($this->settings()['game_profiles'] as $id => $profile) {
            if (!preg_match('/^[a-z][a-z0-9-]*$/D', (string)$id) || !is_array($profile) || !is_string($profile['name'] ?? null) || !is_string($profile['file'] ?? null)) throw new \RuntimeException('Invalid game profile registration.');
            SafePath::name($profile['file']);
            if (!SafePath::file($this->root . '/includes/config', $profile['file'])) throw new \RuntimeException('Game profile mapping file is missing.');
            $legacy[$id] = $profile;
        }
        return $legacy;
    }
    public function serverModes(): Game\ServerModes
    {
        $webengine = [];
        $file = $this->root.'/includes/config/compatibility.php';
        if (is_file($file)) require $file;
        return new Game\ServerModes($this->root, $this->config(), $this->registeredProfiles($webengine['file_compatibility'] ?? []));
    }
    public function autoDraft(): Game\AutoDraftRuntime { return new Game\AutoDraftRuntime($this->config()); }
    /** Prefer the standalone contract; the legacy branch remains an explicit rollback path. */
    public function loadGameConfiguration(): array
    {
        $draft = $this->autoDraft();
        if ($draft->enabled()) return $draft->load();
        $modes = $this->serverModes();
        return $modes->load($modes->active());
    }
    public function modules(): Registry
    {
        if ($this->registry) return $this->registry;
        $registry = new Registry($this);
        foreach ([new Modules\SystemModule(), new Modules\GameModule(), new Modules\StorageModule(), new Modules\EventsModule(), new Modules\SocialSharingModule(), new Modules\DiscordLinkModule(), new Modules\CommerceModule(), new Modules\ContentModule(), new Modules\SiteModule()] as $module) $registry->add($module);
        // Extensions are trusted deployment code, never uploaded/executed from an API body.
        foreach (glob($this->root . '/includes/backend/extensions/*.php') as $file) { $factory = require $file; $module = $factory($this); $registry->add($module); }
        return $this->registry = $registry;
    }
    public function bootApi(): void { if (!$this->booted) { $this->registerOmniversalRoutes(); $this->modules()->boot(); $this->booted = true; } }

    /**
     * The Omniversal SDK owns the player visual reads. The API family only
     * adapts them, so no second module or route family owns the capability.
     */
    private function registerOmniversalRoutes(): void
    {
        foreach (['capabilities', 'search', 'directory', 'account', 'character', 'snapshot', 'catalog'] as $action) {
            $this->router->add('GET', '/admin/omniversal/player-visual/'.$action, function (Request $r) use ($action): Response {
                // Resolve lazily: registration and denied requests must not open data services.
                try { return Response::data($this->omniversalSdk()->playerVisual()->read($action, $r->query)); }
                catch (\InvalidArgumentException $e) { throw new Exception(422, $e->getMessage(), [], $e); }
                catch (\DomainException $e) { throw new Exception(409, $e->getMessage(), [], $e); }
            }, 'admin');
        }
        // The visual writes are the SDK's own: the account fields, the
        // character actions and the item writes each belong to the service
        // that owns them, and every one of them is one transaction with the
        // offline proof and the compare-and-set in force.
        foreach (['item/mutate', 'item/preview', 'account/action', 'character/action', 'draft/validate', 'draft/save', 'save'] as $action) {
            $this->router->add('POST', '/admin/omniversal/player-visual/'.$action, function (Request $r) use ($action): Response {
                // The editor's Save button posts the visual draft under the
                // short name the workspace has always used.
                $name = $action === 'save' ? 'draft/save' : $action;
                $payload = !empty($r->data) ? $r->data : ($r->body ?? []);
                try { return Response::data($this->omniversalSdk()->playerVisual()->mutate($name, $payload)); }
                catch (\InvalidArgumentException $e) { throw new Exception(422, $e->getMessage(), [], $e); }
                catch (\DomainException $e) { throw new Exception(409, $e->getMessage(), [], $e); }
            }, 'admin');
        }
        // Never revive historical persistence or simulate an atomic edit with two commits.
        foreach (['restore/plan'] as $action) {
            $this->router->add('POST', '/admin/omniversal/player-visual/'.$action, function (): Response {
                throw new Exception(409, 'This visual operation requires a verified atomic SDK contract and is not enabled.');
            }, 'admin');
        }
    }
    public function handle(Request $request, ?string $requestId = null): Response
    {
        $requestId = RequestContext::start('api.v1', 'dispatch', $requestId)->id();
        try {
            if (!$this->settings()['api']['enabled']) throw new Exception(503, 'API is disabled.');
            $legacy = $this->config()->legacy();
            if (empty($legacy['webengine_cms_installed'])) throw new Exception(503, 'Website is not installed.');
            $identity = $this->identity()->user();
            if (empty($legacy['system_active']) && !($identity['admin'] ?? false)) throw new Exception(503, 'Website is under maintenance.');
            if (!empty($legacy['ip_block_system_enable'])) {
                $blocked = $this->readBlockedIps();
                if (in_array($request->ip, $blocked, true)) throw new Exception(403, 'Access denied.');
            }
            $this->container->get('rate_limiter')->consume('api:' . $request->ip, $this->settings()['api']['requests_per_minute'], 60);
            $this->bootApi();
            $response = $this->omniversalSdk()->commands()->dispatch($request);
        } catch (Exception $e) {
            if($e->getPrevious()) { try { $this->logger()->error($requestId, $e->getPrevious(), ['error_id'=>'API_REQUEST_FAILED']); } catch(\Throwable $ignored) {} }
            $response = new Response(['error' => ['status' => $e->status, 'message' => $e->getMessage(), 'request_id' => $requestId]], $e->status, $e->headers);
        } catch (\Throwable $e) {
            try { $this->logger()->error($requestId, $e, ['error_id'=>'API_REQUEST_FAILED']); } catch (\Throwable $ignored) { }
            $response = new Response(['error' => ['status' => 500, 'message' => 'An internal error occurred.', 'request_id' => $requestId]], 500);
        }
        $response->headers['X-Request-ID'] = $requestId; return $response;
    }
    private function readBlockedIps(): array
    {
        $path = $this->root . '/includes/cache/blocked_ip.cache';
        if (!is_file($path)) return [];
        $ips = json_decode(file_get_contents($path), true); return is_array($ips) ? $ips : [];
    }
    public function legacyModules(): array
    {
        $files = array_merge(glob($this->root . '/modules/*.php'), glob($this->root . '/modules/*/*.php'));
        $result = [];
        foreach ($files as $file) {
            $id = substr(str_replace('\\', '/', $file), strlen(str_replace('\\', '/', $this->root . '/modules/')), -4);
            // Website features are always active: each feature owns its own configuration flag.
            $result[] = ['id' => $id, 'enabled' => true, 'required' => in_array($id, ['news','login','logout','usercp'], true)];
        }
        return $result;
    }
    public function legacyEnabled(string $id): bool
    {
        SafePath::module($id);
        return true;
    }
}
