<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Database\Universal\UniversalDataAccessInterface;
use WebEngine\Backend\Database\Universal\ConnectionHistoryReaderInterface;
use WebEngine\Backend\Database\Universal\GameDataInterface;
use WebEngine\Backend\Database\Universal\WorldDataInterface;
use WebEngine\Backend\Database\Universal\CommandGatewayInterface;
use WebEngine\Backend\Database\Universal\TaskGatewayInterface;

/** Lazy typed API composition. Resolving the SDK alone never opens a database. */
final class OmniversalSdk implements OmniversalSdkInterface
{
    private $dataFactory;
    private $historyFactory;
    private ?UniversalDataAccessInterface $data = null;
    private ?ConnectionHistoryReaderInterface $history = null;
    private $gameDataFactory;
    private ?GameDataInterface $gameData = null;
    private $worldDataFactory;
    private ?WorldDataInterface $worldData = null;
    private $commandsFactory;
    private ?CommandGatewayInterface $commands = null;
    private $tasksFactory;
    private ?TaskGatewayInterface $tasks = null;
    private $familyFactory;
    private $apiPolicyFactory;
    private ?ApiPolicyInterface $apiPolicy = null;
    private $overviewCountsFactory;
    private $overviewDirectoryFactory;
    private ?OverviewCountsInterface $overviewCounts = null;
    private ?OverviewDirectoryInterface $overviewDirectory = null;
    private $playerStorageFactory;
    private ?PlayerStorageInterface $playerStorage = null;
    private ?\WebEngine\Backend\Modules\Registry $familyRegistry = null;
    private $newsSettingsFactory;
    private ?NewsSettingsInterface $newsSettings = null;
    private $downloadSettingsFactory;
    private ?DownloadSettingsInterface $downloadSettings = null;
    private $rankingSettingsFactory;
    private ?RankingSettingsInterface $rankingSettings = null;
    private $emailSettingsFactory;
    private ?EmailSettingsInterface $emailSettings = null;
    private $websiteSettingsFactory;
    private ?WebsiteSettingsInterface $websiteSettings = null;
    private $playerDirectoryFactory;
    private ?PlayerDirectoryInterface $playerDirectory = null;
    private $playerModerationFactory;
    private ?PlayerModerationInterface $playerModeration = null;
    private $playerCurrencyAdjustmentFactory;
    private ?PlayerCurrencyAdjustmentInterface $playerCurrencyAdjustment = null;
    private $playerEditorFactory;
    private ?PlayerEditorInterface $playerEditor = null;
    private $playerCurrencyDirectoryFactory;
    private ?PlayerCurrencyDirectoryInterface $playerCurrencyDirectory = null;
    private $currencyDefinitionsFactory;
    private ?CurrencyDefinitionsInterface $currencyDefinitions = null;
    private $schemaCatalogFactory;
    private ?SchemaCatalogInterface $schemaCatalog = null;
    private $vipSettingsFactory;
    private ?VipSettingsInterface $vipSettings = null;
    private $playerVisualFactory;
    private ?PlayerVisualInterface $playerVisual = null;
    private $accountsFactory;
    private ?AccountsInterface $accounts = null;
    private $charactersFactory;
    private ?CharactersInterface $characters = null;
    private $commerceFactory;
    private ?CommerceInterface $commerce = null;
    private $eventsFactory;
    private ?EventsInterface $events = null;
    private $guildsFactory;
    private ?GuildsInterface $guilds = null;
    private $lotteryFactory;
    private ?LotteryInterface $lottery = null;
    private $socialSharingFactory;
    private ?SocialSharingInterface $socialSharing = null;
    private $discordFactory;
    private ?DiscordInterface $discord = null;
    private $supportFactory;
    private ?SupportInterface $support = null;
    private $castleSiegeFactory;
    private ?CastleSiegeInterface $castleSiege = null;
    private $paymentsFactory;
    private ?PaymentsInterface $payments = null;
    private $publicSiteFactory;
    private ?PublicSiteInterface $publicSite = null;
    private $serverModesFactory;
    private ?ServerModesInterface $serverModes = null;
    private $rankingsFactory;
    private ?RankingsInterface $rankings = null;
    private $itemCommerceFactory;
    private ?ItemCommerceInterface $itemCommerce = null;

    public function __construct(callable $dataFactory, callable $historyFactory, ?callable $gameDataFactory = null, ?callable $worldDataFactory = null, ?callable $commandsFactory = null, ?callable $tasksFactory = null, ?callable $familyFactory = null, ?callable $apiPolicyFactory = null, ?callable $overviewCountsFactory = null, ?callable $overviewDirectoryFactory = null, ?callable $newsSettingsFactory = null, ?callable $downloadSettingsFactory = null, ?callable $rankingSettingsFactory = null, ?callable $emailSettingsFactory = null, ?callable $websiteSettingsFactory = null, ?callable $playerStorageFactory = null, ?callable $playerDirectoryFactory = null, ?callable $playerModerationFactory = null, ?callable $playerCurrencyAdjustmentFactory = null, ?callable $playerEditorFactory = null, ?callable $playerCurrencyDirectoryFactory = null, ?callable $currencyDefinitionsFactory = null, ?callable $schemaCatalogFactory = null, ?callable $vipSettingsFactory = null, ?callable $playerVisualFactory = null, ?callable $accountsFactory = null, ?callable $charactersFactory = null, ?callable $commerceFactory = null, ?callable $eventsFactory = null, ?callable $guildsFactory = null, ?callable $lotteryFactory = null, ?callable $socialSharingFactory = null, ?callable $discordFactory = null, ?callable $supportFactory = null, ?callable $castleSiegeFactory = null, ?callable $paymentsFactory = null, ?callable $publicSiteFactory = null, ?callable $serverModesFactory = null, ?callable $rankingsFactory = null, ?callable $itemCommerceFactory = null)
    {
        $this->dataFactory = $dataFactory;
        $this->historyFactory = $historyFactory;
        $this->gameDataFactory = $gameDataFactory;
        $this->worldDataFactory = $worldDataFactory;
        $this->commandsFactory = $commandsFactory;
        $this->tasksFactory = $tasksFactory;
        $this->familyFactory = $familyFactory;
        $this->apiPolicyFactory = $apiPolicyFactory;
        $this->overviewCountsFactory = $overviewCountsFactory;
        $this->overviewDirectoryFactory = $overviewDirectoryFactory;
        $this->newsSettingsFactory = $newsSettingsFactory;
        $this->downloadSettingsFactory = $downloadSettingsFactory;
        $this->rankingSettingsFactory = $rankingSettingsFactory;
        $this->emailSettingsFactory = $emailSettingsFactory;
        $this->websiteSettingsFactory = $websiteSettingsFactory;
        $this->playerStorageFactory = $playerStorageFactory;
        $this->playerDirectoryFactory = $playerDirectoryFactory;
        $this->playerModerationFactory = $playerModerationFactory;
        $this->playerCurrencyAdjustmentFactory = $playerCurrencyAdjustmentFactory;
        $this->playerEditorFactory = $playerEditorFactory;
        $this->playerCurrencyDirectoryFactory = $playerCurrencyDirectoryFactory;
        $this->currencyDefinitionsFactory = $currencyDefinitionsFactory;
        $this->schemaCatalogFactory = $schemaCatalogFactory;
        $this->vipSettingsFactory = $vipSettingsFactory;
        $this->playerVisualFactory = $playerVisualFactory;
        $this->accountsFactory = $accountsFactory;
        $this->charactersFactory = $charactersFactory;
        $this->commerceFactory = $commerceFactory;
        $this->eventsFactory = $eventsFactory;
        $this->guildsFactory = $guildsFactory;
        $this->lotteryFactory = $lotteryFactory;
        $this->socialSharingFactory = $socialSharingFactory;
        $this->discordFactory = $discordFactory;
        $this->supportFactory = $supportFactory;
        $this->castleSiegeFactory = $castleSiegeFactory;
        $this->paymentsFactory = $paymentsFactory;
        $this->publicSiteFactory = $publicSiteFactory;
        $this->serverModesFactory = $serverModesFactory;
        $this->rankingsFactory = $rankingsFactory;
        $this->itemCommerceFactory = $itemCommerceFactory;
    }

    public function data(): UniversalDataAccessInterface
    {
        if ($this->data === null) {
            $data = ($this->dataFactory)();
            if (!$data instanceof UniversalDataAccessInterface) throw new \LogicException('Universal SDK data service has an invalid contract.');
            $this->data = $data;
        }
        return $this->data;
    }

    public function architecture(): array
    {
        return [
            'name'=>'Omniversal SDK',
            'codename'=>'OmniDragon',
            'parent_platform'=>'OmniDragon',
            'sdk_authority'=>'Omniversal SDK',
            'contract_version'=>1,
            // Target responsibilities, not evidence of completed replacements.
            // Keep historical gateways and identifiers compatible during migration.
            'components'=>[
                'sdk'=>['name'=>'Omniversal SDK','responsibilities'=>['data','databases','schemas','mappings','capabilities'],'migration'=>'partial'],
                'control_center'=>['name'=>'OmniDragon Control Center','replaces'=>'AdminCP','migration'=>'partial'],
                'api'=>['name'=>'OmniDragon API','replaces'=>'all_apis','migration'=>'partial'],
                'family'=>['name'=>'OmniDragon Family','replaces'=>'all_modules','migration'=>'partial','current_scope'=>'registered_backend_modules'],
            ],
            // The mechanism tree. OmniDragon is the parent; the SDK is its one
            // mechanism authority; every entry below is reached through the
            // contract above and never through a private path.
            'mechanisms'=>[
                'players'=>['name'=>'Players','gateways'=>['player_directory','player_moderation','player_editor','player_visual','player_storage','player_currency_directory','player_currency_adjustment']],
                'accounts'=>['name'=>'Accounts','gateways'=>['accounts']],
                'characters'=>['name'=>'Characters','gateways'=>['characters']],
                'guilds'=>['name'=>'Guilds','gateways'=>['guilds']],
                'events'=>['name'=>'Events','gateways'=>['events']],
                'lottery'=>['name'=>'Lottery','gateways'=>['lottery']],
                'community'=>['name'=>'Community','gateways'=>['social_sharing','discord']],
                'commerce'=>['name'=>'Commerce','gateways'=>['commerce','item_commerce','currency_definitions','vip_settings','payments']],
                'content'=>['name'=>'Content','gateways'=>['news_settings','download_settings','ranking_settings','website_settings','public_site','rankings']],
                'operations'=>['name'=>'Operations','gateways'=>['overview_counts','overview_directory','schema_catalog','api_policy','data','game_data','world_data','connection_history','commands','tasks','email_settings','support','castle_siege','server_modes']],
            ],
            'gateways'=>[
                'data'=>['configured'=>true,'resolved'=>$this->data!==null],
                'connection_history'=>['configured'=>true,'resolved'=>$this->history!==null],
                'overview_counts'=>['configured'=>$this->overviewCountsFactory!==null,'resolved'=>$this->overviewCounts!==null],
                'overview_directory'=>['configured'=>$this->overviewDirectoryFactory!==null,'resolved'=>$this->overviewDirectory!==null],
                'player_storage'=>['configured'=>$this->playerStorageFactory!==null,'resolved'=>$this->playerStorage!==null],
                'player_directory'=>['configured'=>$this->playerDirectoryFactory!==null,'resolved'=>$this->playerDirectory!==null],
                'player_moderation'=>['configured'=>$this->playerModerationFactory!==null,'resolved'=>$this->playerModeration!==null],
                'player_currency_adjustment'=>['configured'=>$this->playerCurrencyAdjustmentFactory!==null,'resolved'=>$this->playerCurrencyAdjustment!==null],
                'player_editor'=>['configured'=>$this->playerEditorFactory!==null,'resolved'=>$this->playerEditor!==null],
                'player_visual'=>['configured'=>$this->playerVisualFactory!==null,'resolved'=>$this->playerVisual!==null],
                'player_currency_directory'=>['configured'=>$this->playerCurrencyDirectoryFactory!==null,'resolved'=>$this->playerCurrencyDirectory!==null],
                'currency_definitions'=>['configured'=>$this->currencyDefinitionsFactory!==null,'resolved'=>$this->currencyDefinitions!==null],
                'schema_catalog'=>['configured'=>$this->schemaCatalogFactory!==null,'resolved'=>$this->schemaCatalog!==null],
                'vip_settings'=>['configured'=>$this->vipSettingsFactory!==null,'resolved'=>$this->vipSettings!==null],
                'game_data'=>['configured'=>$this->gameDataFactory!==null,'resolved'=>$this->gameData!==null],
                'world_data'=>['configured'=>$this->worldDataFactory!==null,'resolved'=>$this->worldData!==null],
                'commands'=>['configured'=>$this->commandsFactory!==null,'resolved'=>$this->commands!==null],
                'tasks'=>['configured'=>$this->tasksFactory!==null,'resolved'=>$this->tasks!==null],
                'news_settings'=>['configured'=>$this->newsSettingsFactory!==null,'resolved'=>$this->newsSettings!==null],
                'download_settings'=>['configured'=>$this->downloadSettingsFactory!==null,'resolved'=>$this->downloadSettings!==null],
                'ranking_settings'=>['configured'=>$this->rankingSettingsFactory!==null,'resolved'=>$this->rankingSettings!==null],
                'email_settings'=>['configured'=>$this->emailSettingsFactory!==null,'resolved'=>$this->emailSettings!==null],
                'website_settings'=>['configured'=>$this->websiteSettingsFactory!==null,'resolved'=>$this->websiteSettings!==null],
                'accounts'=>['configured'=>$this->accountsFactory!==null,'resolved'=>$this->accounts!==null],
                'characters'=>['configured'=>$this->charactersFactory!==null,'resolved'=>$this->characters!==null],
                'commerce'=>['configured'=>$this->commerceFactory!==null,'resolved'=>$this->commerce!==null],
                'events'=>['configured'=>$this->eventsFactory!==null,'resolved'=>$this->events!==null],
                'guilds'=>['configured'=>$this->guildsFactory!==null,'resolved'=>$this->guilds!==null],
                'lottery'=>['configured'=>$this->lotteryFactory!==null,'resolved'=>$this->lottery!==null],
                'social_sharing'=>['configured'=>$this->socialSharingFactory!==null,'resolved'=>$this->socialSharing!==null],
                'discord'=>['configured'=>$this->discordFactory!==null,'resolved'=>$this->discord!==null],
                'support'=>['configured'=>$this->supportFactory!==null,'resolved'=>$this->support!==null],
                'castle_siege'=>['configured'=>$this->castleSiegeFactory!==null,'resolved'=>$this->castleSiege!==null],
                'payments'=>['configured'=>$this->paymentsFactory!==null,'resolved'=>$this->payments!==null],
                'public_site'=>['configured'=>$this->publicSiteFactory!==null,'resolved'=>$this->publicSite!==null],
                'server_modes'=>['configured'=>$this->serverModesFactory!==null,'resolved'=>$this->serverModes!==null],
                'rankings'=>['configured'=>$this->rankingsFactory!==null,'resolved'=>$this->rankings!==null],
                'item_commerce'=>['configured'=>$this->itemCommerceFactory!==null,'resolved'=>$this->itemCommerce!==null],
            ],
            'evidence'=>'composition_only',
            'site_wide_exclusive_control'=>false,
            'remaining_boundaries'=>['legacy_page_commands','task_body_sql','legacy_completion_helpers','payment_callbacks','installer_flows','residual_direct_persistence'],
        ];
    }

    public function family(): array
    {
        if ($this->familyRegistry === null) {
            if ($this->familyFactory === null) throw new \LogicException('OmniDragon module family is not configured.');
            $registry = ($this->familyFactory)();
            if (!$registry instanceof \WebEngine\Backend\Modules\Registry) throw new \LogicException('OmniDragon module family has an invalid contract.');
            $this->familyRegistry = $registry;
        }
        return [
            'guardian'=>['name'=>'OmniDragon','role'=>'guardian','sdk'=>'Omniversal SDK'],
            'scope'=>'registered_backend_modules',
            'evidence'=>'registry_snapshot',
            'grants_authority'=>false,
            'members'=>$this->familyRegistry->familyMembers(),
        ];
    }

    public function commands(): CommandGatewayInterface
    {
        if ($this->commands === null) {
            if ($this->commandsFactory === null) throw new \LogicException('SDK command gateway is not configured.');
            $commands = ($this->commandsFactory)();
            if (!$commands instanceof CommandGatewayInterface) throw new \LogicException('SDK command gateway has an invalid contract.');
            $this->commands = $commands;
        }
        return $this->commands;
    }

    public function apiPolicy(): ApiPolicyInterface
    {
        if ($this->apiPolicy === null) {
            if ($this->apiPolicyFactory === null) throw new \LogicException('SDK API policy service is not configured.');
            $policy = ($this->apiPolicyFactory)();
            if (!$policy instanceof ApiPolicyInterface) throw new \LogicException('SDK API policy service has an invalid contract.');
            $this->apiPolicy = $policy;
        }
        return $this->apiPolicy;
    }

    public function overviewCounts(): OverviewCountsInterface
    {
        if ($this->overviewCounts === null) {
            if ($this->overviewCountsFactory === null) throw new \LogicException('SDK overview counts are not configured.');
            $reader = ($this->overviewCountsFactory)();
            if (!$reader instanceof OverviewCountsInterface) throw new \LogicException('SDK overview count reader has an invalid contract.');
            $this->overviewCounts = $reader;
        }
        return $this->overviewCounts;
    }

    public function overviewDirectory(): OverviewDirectoryInterface
    {
        if ($this->overviewDirectory === null) {
            if ($this->overviewDirectoryFactory === null) throw new \LogicException('SDK overview directory is not configured.');
            $reader = ($this->overviewDirectoryFactory)();
            if (!$reader instanceof OverviewDirectoryInterface) throw new \LogicException('SDK overview directory reader has an invalid contract.');
            $this->overviewDirectory = $reader;
        }
        return $this->overviewDirectory;
    }

    public function playerStorage(): PlayerStorageInterface
    {
        if ($this->playerStorage === null) {
            if ($this->playerStorageFactory === null) throw new \LogicException('SDK player storage is not configured.');
            $storage = ($this->playerStorageFactory)();
            if (!$storage instanceof PlayerStorageInterface) throw new \LogicException('SDK player storage gateway has an invalid contract.');
            $this->playerStorage = $storage;
        }
        return $this->playerStorage;
    }

    public function itemCommerce(): ItemCommerceInterface
    {
        if ($this->itemCommerce === null) {
            if ($this->itemCommerceFactory === null) throw new \LogicException('SDK item commerce is not configured.');
            $runtime = ($this->itemCommerceFactory)();
            if (!$runtime instanceof ItemCommerceInterface) throw new \LogicException('SDK item commerce runtime has an invalid contract.');
            $this->itemCommerce = $runtime;
        }
        return $this->itemCommerce;
    }

    public function connectionHistory(): ConnectionHistoryReaderInterface
    {
        if ($this->history === null) {
            $history = ($this->historyFactory)();
            if (!$history instanceof ConnectionHistoryReaderInterface) throw new \LogicException('Universal SDK history service has an invalid contract.');
            $this->history = $history;
        }
        return $this->history;
    }

    public function tasks(): TaskGatewayInterface
    {
        if ($this->tasks === null) {
            if ($this->tasksFactory === null) throw new \LogicException('SDK task gateway is not configured.');
            $tasks = ($this->tasksFactory)();
            if (!$tasks instanceof TaskGatewayInterface) throw new \LogicException('SDK task gateway has an invalid contract.');
            $this->tasks = $tasks;
        }
        return $this->tasks;
    }

    public function worldData(): WorldDataInterface
    {
        if ($this->worldData === null) {
            if ($this->worldDataFactory === null) throw new \LogicException('SDK world-data API is not configured.');
            $worldData = ($this->worldDataFactory)();
            if (!$worldData instanceof WorldDataInterface) throw new \LogicException('SDK world-data service has an invalid contract.');
            $this->worldData = $worldData;
        }
        return $this->worldData;
    }

    public function gameData(): GameDataInterface
    {
        if ($this->gameData === null) {
            if ($this->gameDataFactory === null) throw new \LogicException('SDK game-data API is not configured.');
            $gameData=($this->gameDataFactory)();
            if (!$gameData instanceof GameDataInterface) throw new \LogicException('SDK game-data service has an invalid contract.');
            $this->gameData=$gameData;
        }
        return $this->gameData;
    }

    public function playerCurrencyDirectory(): PlayerCurrencyDirectoryInterface
    {
        if ($this->playerCurrencyDirectory === null) {
            if ($this->playerCurrencyDirectoryFactory === null) throw new \LogicException('SDK player currency directory is not configured.');
            $reader = ($this->playerCurrencyDirectoryFactory)();
            if (!$reader instanceof PlayerCurrencyDirectoryInterface) throw new \LogicException('SDK player currency directory has an invalid contract.');
            $this->playerCurrencyDirectory = $reader;
        }
        return $this->playerCurrencyDirectory;
    }

    public function currencyDefinitions(): CurrencyDefinitionsInterface
    {
        if ($this->currencyDefinitions === null) {
            if ($this->currencyDefinitionsFactory === null) throw new \LogicException('SDK currency definitions are not configured.');
            $service = ($this->currencyDefinitionsFactory)();
            if (!$service instanceof CurrencyDefinitionsInterface) throw new \LogicException('SDK currency definitions have an invalid contract.');
            $this->currencyDefinitions = $service;
        }
        return $this->currencyDefinitions;
    }

    public function schemaCatalog(): SchemaCatalogInterface
    {
        if ($this->schemaCatalog === null) {
            if ($this->schemaCatalogFactory === null) throw new \LogicException('SDK schema catalog is not configured.');
            $reader = ($this->schemaCatalogFactory)();
            if (!$reader instanceof SchemaCatalogInterface) throw new \LogicException('SDK schema catalog has an invalid contract.');
            $this->schemaCatalog = $reader;
        }
        return $this->schemaCatalog;
    }

    public function vipSettings(): VipSettingsInterface
    {
        if ($this->vipSettings === null) {
            if ($this->vipSettingsFactory === null) throw new \LogicException('SDK VIP settings are not configured.');
            $settings = ($this->vipSettingsFactory)();
            if (!$settings instanceof VipSettingsInterface) throw new \LogicException('SDK VIP settings have an invalid contract.');
            $this->vipSettings = $settings;
        }
        return $this->vipSettings;
    }

    public function playerEditor(): PlayerEditorInterface
    {
        if ($this->playerEditor === null) {
            if ($this->playerEditorFactory === null) throw new \LogicException('SDK player editor is not configured.');
            $service = ($this->playerEditorFactory)();
            if (!$service instanceof PlayerEditorInterface) throw new \LogicException('SDK player editor has an invalid contract.');
            $this->playerEditor = $service;
        }
        return $this->playerEditor;
    }

    public function playerVisual(): PlayerVisualInterface
    {
        if ($this->playerVisual === null) {
            if ($this->playerVisualFactory === null) throw new \LogicException('SDK player visual gateway is not configured.');
            $gateway = ($this->playerVisualFactory)();
            if (!$gateway instanceof PlayerVisualInterface) throw new \LogicException('SDK player visual gateway has an invalid contract.');
            $this->playerVisual = $gateway;
        }
        return $this->playerVisual;
    }

    public function playerCurrencyAdjustment(): PlayerCurrencyAdjustmentInterface
    {
        if ($this->playerCurrencyAdjustment === null) {
            if ($this->playerCurrencyAdjustmentFactory === null) throw new \LogicException('SDK player currency adjustment is not configured.');
            $service = ($this->playerCurrencyAdjustmentFactory)();
            if (!$service instanceof PlayerCurrencyAdjustmentInterface) throw new \LogicException('SDK player currency adjustment has an invalid contract.');
            $this->playerCurrencyAdjustment = $service;
        }
        return $this->playerCurrencyAdjustment;
    }

    public function playerModeration(): PlayerModerationInterface
    {
        if ($this->playerModeration === null) {
            if ($this->playerModerationFactory === null) throw new \LogicException('SDK player moderation is not configured.');
            $service = ($this->playerModerationFactory)();
            if (!$service instanceof PlayerModerationInterface) throw new \LogicException('SDK player moderation has an invalid contract.');
            $this->playerModeration = $service;
        }
        return $this->playerModeration;
    }

    public function playerDirectory(): PlayerDirectoryInterface
    {
        if ($this->playerDirectory === null) {
            if ($this->playerDirectoryFactory === null) throw new \LogicException('SDK player directory is not configured.');
            $reader = ($this->playerDirectoryFactory)();
            if (!$reader instanceof PlayerDirectoryInterface) throw new \LogicException('SDK player directory has an invalid contract.');
            $this->playerDirectory = $reader;
        }
        return $this->playerDirectory;
    }

    public function newsSettings(): NewsSettingsInterface
    {
        if ($this->newsSettings === null) {
            if ($this->newsSettingsFactory === null) throw new \LogicException('SDK news settings service is not configured.');
            $settings = ($this->newsSettingsFactory)();
            if (!$settings instanceof NewsSettingsInterface) throw new \LogicException('SDK news settings service has an invalid contract.');
            $this->newsSettings = $settings;
        }
        return $this->newsSettings;
    }

    public function downloadSettings(): DownloadSettingsInterface
    {
        if ($this->downloadSettings === null) {
            if ($this->downloadSettingsFactory === null) throw new \LogicException('SDK download settings service is not configured.');
            $settings = ($this->downloadSettingsFactory)();
            if (!$settings instanceof DownloadSettingsInterface) throw new \LogicException('SDK download settings service has an invalid contract.');
            $this->downloadSettings = $settings;
        }
        return $this->downloadSettings;
    }

    public function rankingSettings(): RankingSettingsInterface
    {
        if ($this->rankingSettings === null) {
            if ($this->rankingSettingsFactory === null) throw new \LogicException('SDK ranking settings service is not configured.');
            $settings = ($this->rankingSettingsFactory)();
            if (!$settings instanceof RankingSettingsInterface) throw new \LogicException('SDK ranking settings service has an invalid contract.');
            $this->rankingSettings = $settings;
        }
        return $this->rankingSettings;
    }

    public function emailSettings(): EmailSettingsInterface
    {
        if ($this->emailSettings === null) {
            if ($this->emailSettingsFactory === null) throw new \LogicException('SDK email settings service is not configured.');
            $settings = ($this->emailSettingsFactory)();
            if (!$settings instanceof EmailSettingsInterface) throw new \LogicException('SDK email settings service has an invalid contract.');
            $this->emailSettings = $settings;
        }
        return $this->emailSettings;
    }

    public function websiteSettings(): WebsiteSettingsInterface
    {
        if ($this->websiteSettings === null) {
            if ($this->websiteSettingsFactory === null) throw new \LogicException('SDK website settings service is not configured.');
            $settings = ($this->websiteSettingsFactory)();
            if (!$settings instanceof WebsiteSettingsInterface) throw new \LogicException('SDK website settings service has an invalid contract.');
            $this->websiteSettings = $settings;
        }
        return $this->websiteSettings;
    }

    public function accounts(): AccountsInterface
    {
        if ($this->accounts === null) {
            if ($this->accountsFactory === null) throw new \LogicException('SDK accounts service is not configured.');
            $accounts = ($this->accountsFactory)();
            if (!$accounts instanceof AccountsInterface) throw new \LogicException('SDK accounts service has an invalid contract.');
            $this->accounts = $accounts;
        }
        return $this->accounts;
    }

    public function characters(): CharactersInterface
    {
        if ($this->characters === null) {
            if ($this->charactersFactory === null) throw new \LogicException('SDK characters service is not configured.');
            $characters = ($this->charactersFactory)();
            if (!$characters instanceof CharactersInterface) throw new \LogicException('SDK characters service has an invalid contract.');
            $this->characters = $characters;
        }
        return $this->characters;
    }

    public function commerce(): CommerceInterface
    {
        if ($this->commerce === null) {
            if ($this->commerceFactory === null) throw new \LogicException('SDK commerce service is not configured.');
            $commerce = ($this->commerceFactory)();
            if (!$commerce instanceof CommerceInterface) throw new \LogicException('SDK commerce service has an invalid contract.');
            $this->commerce = $commerce;
        }
        return $this->commerce;
    }

    public function events(): EventsInterface
    {
        if ($this->events === null) {
            if ($this->eventsFactory === null) throw new \LogicException('SDK events service is not configured.');
            $events = ($this->eventsFactory)();
            if (!$events instanceof EventsInterface) throw new \LogicException('SDK events service has an invalid contract.');
            $this->events = $events;
        }
        return $this->events;
    }

    public function guilds(): GuildsInterface
    {
        if ($this->guilds === null) {
            if ($this->guildsFactory === null) throw new \LogicException('SDK guilds service is not configured.');
            $guilds = ($this->guildsFactory)();
            if (!$guilds instanceof GuildsInterface) throw new \LogicException('SDK guilds service has an invalid contract.');
            $this->guilds = $guilds;
        }
        return $this->guilds;
    }

    public function lottery(): LotteryInterface
    {
        if ($this->lottery === null) {
            if ($this->lotteryFactory === null) throw new \LogicException('SDK lottery service is not configured.');
            $lottery = ($this->lotteryFactory)();
            if (!$lottery instanceof LotteryInterface) throw new \LogicException('SDK lottery service has an invalid contract.');
            $this->lottery = $lottery;
        }
        return $this->lottery;
    }

    public function socialSharing(): SocialSharingInterface
    {
        if ($this->socialSharing === null) {
            if ($this->socialSharingFactory === null) throw new \LogicException('SDK social sharing service is not configured.');
            $socialSharing = ($this->socialSharingFactory)();
            if (!$socialSharing instanceof SocialSharingInterface) throw new \LogicException('SDK social sharing service has an invalid contract.');
            $this->socialSharing = $socialSharing;
        }
        return $this->socialSharing;
    }

    public function support(): SupportInterface
    {
        if ($this->support === null) {
            if ($this->supportFactory === null) throw new \LogicException('SDK support service is not configured.');
            $support = ($this->supportFactory)();
            if (!$support instanceof SupportInterface) throw new \LogicException('SDK support service has an invalid contract.');
            $this->support = $support;
        }
        return $this->support;
    }

    public function castleSiege(): CastleSiegeInterface
    {
        if ($this->castleSiege === null) {
            if ($this->castleSiegeFactory === null) throw new \LogicException('SDK castle siege service is not configured.');
            $castleSiege = ($this->castleSiegeFactory)();
            if (!$castleSiege instanceof CastleSiegeInterface) throw new \LogicException('SDK castle siege service has an invalid contract.');
            $this->castleSiege = $castleSiege;
        }
        return $this->castleSiege;
    }

    public function payments(): PaymentsInterface
    {
        if ($this->payments === null) {
            if ($this->paymentsFactory === null) throw new \LogicException('SDK payments service is not configured.');
            $payments = ($this->paymentsFactory)();
            if (!$payments instanceof PaymentsInterface) throw new \LogicException('SDK payments service has an invalid contract.');
            $this->payments = $payments;
        }
        return $this->payments;
    }

    public function publicSite(): PublicSiteInterface
    {
        if ($this->publicSite === null) {
            if ($this->publicSiteFactory === null) throw new \LogicException('SDK public site service is not configured.');
            $publicSite = ($this->publicSiteFactory)();
            if (!$publicSite instanceof PublicSiteInterface) throw new \LogicException('SDK public site service has an invalid contract.');
            $this->publicSite = $publicSite;
        }
        return $this->publicSite;
    }

    public function serverModes(): ServerModesInterface
    {
        if ($this->serverModes === null) {
            if ($this->serverModesFactory === null) throw new \LogicException('SDK server modes service is not configured.');
            $serverModes = ($this->serverModesFactory)();
            if (!$serverModes instanceof ServerModesInterface) throw new \LogicException('SDK server modes service has an invalid contract.');
            $this->serverModes = $serverModes;
        }
        return $this->serverModes;
    }

    public function rankings(): RankingsInterface
    {
        if ($this->rankings === null) {
            if ($this->rankingsFactory === null) throw new \LogicException('SDK rankings service is not configured.');
            $rankings = ($this->rankingsFactory)();
            if (!$rankings instanceof RankingsInterface) throw new \LogicException('SDK rankings service has an invalid contract.');
            $this->rankings = $rankings;
        }
        return $this->rankings;
    }

    public function discord(): DiscordInterface
    {
        if ($this->discord === null) {
            if ($this->discordFactory === null) throw new \LogicException('SDK discord service is not configured.');
            $discord = ($this->discordFactory)();
            if (!$discord instanceof DiscordInterface) throw new \LogicException('SDK discord service has an invalid contract.');
            $this->discord = $discord;
        }
        return $this->discord;
    }
}
