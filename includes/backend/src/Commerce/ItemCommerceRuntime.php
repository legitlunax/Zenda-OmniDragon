<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce;

use WebEngine\Backend\Commerce\Contracts;
use WebEngine\Backend\Commerce\CreditCurrencies;
use WebEngine\Backend\Commerce\Domain;
use WebEngine\Backend\Commerce\Application;
use WebEngine\Backend\Commerce\Api;
use WebEngine\Backend\Commerce\Admin;
use WebEngine\Backend\Database\Universal\Commerce as Adapters;
use WebEngine\Backend\Database\Universal\Commerce\Persistence;

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory;
use WebEngine\Backend\Database\Universal\Commerce\PdoMssqlConnection;
use WebEngine\Backend\Database\Universal\Commerce\Diagnostics\DatabaseCompatibilityValidator;
use WebEngine\Backend\Database\Universal\Commerce\Diagnostics\SchemaAutoDetector;
use WebEngine\Backend\Database\Universal\Commerce\Diagnostics\ApprovalReview;
use WebEngine\Backend\Commerce\Config\Settings;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\DatabaseAdapterInterface;
use WebEngine\Backend\Omniversal\Items\ItemCodecInterface;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Commerce\Domain\Economy\CurrencyCatalog;
use WebEngine\Backend\Commerce\Domain\Economy\TransactionCoordinator;
use WebEngine\Backend\Omniversal\Items\Hex10ByteCodec;
use WebEngine\Backend\Omniversal\Items\Hex16ByteCodec;
use WebEngine\Backend\Omniversal\Items\Hex32ByteCodec;
use WebEngine\Backend\Commerce\Domain\Items\ItemCatalogService;
use WebEngine\Backend\Commerce\Domain\Items\ItemImageNormalizer;
use WebEngine\Backend\Commerce\Domain\Storage\StorageService;
use WebEngine\Backend\Database\Universal\Commerce\Migrations\Migrator;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Audit;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\CatalogRepository;
use WebEngine\Backend\Commerce\Recipes\RecipeRepository;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Sql;

/**
 * SDK-owned, lazy item-commerce composition. No constructor migrates or changes game data.
 *
 * @author Gonzalo Ciocca <gonzalo.ciocca@hotmail.com>
 */
final class ItemCommerceRuntime implements \WebEngine\Backend\Omniversal\ItemCommerceInterface
{
    private Repository $configuration;
    private $connectionFactory;
    private ?SqlConnectionInterface $connection=null;
    private ?ItemCommerceSettings $settingsOperation=null;
    private string $schema;
    private string $root;
    private ?Contracts\ItemVocabularyInterface $vocabulary=null;
    private ?Api\CommerceCoreAPI $api=null;
    private array $applications;
    private $apiInitializer;
    private $capabilityRegistry;
    private $sessionFactory=null;
    private ?\dB $session=null;

    public static function register(Kernel $kernel): void
    {
        // The item vocabulary is structural: it needs no connection and no
        // deployment state, so it is served on its own. It is registered
        // first because the core and the application contracts are built
        // from it, so a deployment that replaces this entry replaces the
        // one vocabulary every consumer reads.
        $kernel->services()->set('commerce.vocabulary',static function():Contracts\ItemVocabularyInterface{
            return new Domain\Market\ItemVocabulary();
        });
        $kernel->services()->set('omniversal.item-commerce-runtime',static function()use($kernel):self{
            // One session for the whole commerce runtime. The tables, the
            // transactions and the configured wallet share it, so a payment
            // and the delivery it pays for are one transaction.
            $session=null;
            $resolveSession=static function()use($kernel,&$session):?\dB{
                if($session===null){
                    try{$session=$kernel->connections()->get('ZendaWeb');}
                    catch(\Throwable $error){$session=null;}
                }
                return $session;
            };
            return new self($kernel->config(),static function()use($resolveSession):SqlConnectionInterface{
                // Resolve once. In 3-DB mode, CommerceCore website tables live on ZendaWeb; fallback handled by ConnectionProvider.
                $session=$resolveSession();
                if(!$session instanceof \dB)throw new \RuntimeException('A Commerce MSSQL connection is required.');
                return new PdoMssqlConnection($session);
            },$kernel->root(),'dbo',$kernel->services()->get('commerce.vocabulary'),[
                'market'=>static function()use($kernel):Contracts\MarketApplicationInterface{return $kernel->services()->get('commerce.market-application');},
                'webshop'=>static function()use($kernel):Contracts\WebshopApplicationInterface{return $kernel->services()->get('commerce.webshop-application');},
                'workshop'=>static function()use($kernel):Contracts\WorkshopApplicationInterface{return $kernel->services()->get('commerce.workshop-application');},
                'battlepass'=>static function()use($kernel):Contracts\BattlePassApplicationInterface{return $kernel->services()->get('commerce.battlepass-application');},
                'vaults'=>static function()use($kernel):\WebEngine\Backend\Omniversal\ItemVaultsInterface{return $kernel->services()->get('omniversal.item-vaults');},
            ],static function(Api\CommerceCoreAPI $api)use($kernel):void{
                (new ItemCommerceFeatures(static function(string $id)use($kernel):object{return $kernel->services()->get($id);}))->bind($api);
            },static function()use($kernel):?\WebEngine\Backend\Database\Universal\CapabilityRegistry{
                // The measurement the authority published, read from the schema
                // cache. It is evidence about this deployment, so it is never
                // taken from the contract and never triggers a live scan.
                return $kernel->universal()->cachedRegistry();
            },$resolveSession);
        });
        // Historical service ID shares the SDK-owned runtime; no second composition authority.
        $kernel->services()->set('commerce.core',static function()use($kernel):self{
            return $kernel->services()->get('omniversal.item-commerce-runtime');
        });
        // The gateway is the only door a commerce module uses.
        $kernel->services()->set('commerce.api',static function()use($kernel):Api\CommerceCoreAPI{
            return $kernel->services()->get('omniversal.item-commerce-runtime')->api();
        });
        // The readiness checklist answers what the deployment still needs
        // before every commerce surface can serve, and where to go for it.
        // It reads configuration and the published measurement only, so it
        // never opens a database and never fails because one is down.
        $kernel->services()->set('commerce.readiness',static function()use($kernel):\WebEngine\Backend\Omniversal\Commerce\CommerceReadiness{
            $registry=null;
            try { $registry=$kernel->universal()->cachedRegistry(); } catch (\Throwable $error) { $registry=null; }
            return new \WebEngine\Backend\Omniversal\Commerce\CommerceReadiness(
                $kernel->config(),
                $registry
            );
        });
        // The application contracts are served on their own, so a deployment
        // can replace one of them without replacing the whole core. The
        // page and the HTTP adapter both read these entries, so a
        // replacement reaches every consumer instead of one of them.
        $kernel->services()->set('commerce.market-application',static function()use($kernel):Contracts\MarketApplicationInterface{
            return $kernel->services()->get('omniversal.item-commerce-runtime')->buildMarketApplication();
        });
        $kernel->services()->set('commerce.webshop-application',static function()use($kernel):Contracts\WebshopApplicationInterface{
            return $kernel->services()->get('omniversal.item-commerce-runtime')->buildWebshopApplication();
        });
        $kernel->services()->set('commerce.workshop-application',static function()use($kernel):Contracts\WorkshopApplicationInterface{
            return $kernel->services()->get('omniversal.item-commerce-runtime')->buildWorkshopApplication();
        });
        $kernel->services()->set('omniversal.item-vaults',static function()use($kernel):\WebEngine\Backend\Omniversal\ItemVaultsInterface{
            return new ItemVaults($kernel->services()->get('omniversal.item-commerce-runtime')->multiWarehouse());
        });
        $kernel->services()->set('commerce.battlepass-application',static function()use($kernel):Contracts\BattlePassApplicationInterface{
            return $kernel->services()->get('omniversal.item-commerce-runtime')->buildBattlePassApplication();
        });
        $kernel->services()->set('commerce.battlepass',static function()use($kernel):Domain\BattlePass\BattlePassService{
            return $kernel->services()->get('omniversal.item-commerce-runtime')->battlepass();
        });
    }
    public function __construct(Repository $configuration,callable $connectionFactory,string $root,string $schema='dbo',?Contracts\ItemVocabularyInterface $vocabulary=null,array $applications=[],?callable $apiInitializer=null,?callable $capabilityRegistry=null,?callable $sessionFactory=null)
    {
        Sql::identifier($schema);$this->configuration=$configuration;$this->connectionFactory=$connectionFactory;$this->root=$root;$this->schema=$schema;
        $this->sessionFactory=$sessionFactory;
        // The vocabulary is the one the container serves, so a deployment
        // that replaces it replaces the names every consumer reads.
        $this->vocabulary=$vocabulary;
        $this->applications=$applications;
        $this->apiInitializer=$apiInitializer;
        $this->capabilityRegistry=$capabilityRegistry;
    }
    /**
     * The authority that measured this deployment, when it published a
     * measurement. It is the one the container compares a contract against.
     */
    private function capabilityRegistry():?\WebEngine\Backend\Database\Universal\CapabilityRegistry
    {
        if($this->capabilityRegistry===null)return null;
        $registry=($this->capabilityRegistry)();
        return $registry instanceof \WebEngine\Backend\Database\Universal\CapabilityRegistry?$registry:null;
    }
    public function connection(): SqlConnectionInterface
    {
        if($this->connection===null){$connection=($this->connectionFactory)();if(!$connection instanceof SqlConnectionInterface)throw new \LogicException('A Commerce MSSQL connection is required.');$this->connection=$connection;}
        return $this->connection;
    }
    public function settings(): array
    {
        return $this->settingsOperation()->read();
    }
    private function settingsOperation():ItemCommerceSettings
    {
        if($this->settingsOperation===null)$this->settingsOperation=new ItemCommerceSettings(
            $this->configuration,function():SqlConnectionInterface{return $this->connection();},
            function(array $next):void{
                // A settings draft that does not activate commerce needs no
                // gateway, so it is saved for review without one. A draft that
                // would activate commerce is checked against the authority
                // that will actually serve it, which is the universal draft.
                $activating=!empty($next['enabled'])||!empty(array_filter($next['subsystems']??[]));
                if(!$activating)return;
                $adapterSettings=$this->adapterSettings($next);
                Persistence\CoreSchema::assertReady($this->connection(),$this->schema);
                $this->validator()->assertCompatible($adapterSettings);
                $adapter=CommerceGatewayFactory::create($this->connection(),$adapterSettings,$this->serialContracts());
                if($next['enabled'])$adapter->assertWritable();
            },$this->schema
        );
        return $this->settingsOperation;
    }
    private function adapterSettings(?array $settings=null): array
    {
        return CommerceGatewayFactory::settings($this->configuration,$settings??$this->settings());
    }
    /**
     * The candidate an operator is about to review and stage.
     *
     * A candidate is never a runtime authority, so resolving one must not
     * require an activated draft: the draft is what the operator is about to
     * create.
     */
    private function candidateSettings(?array $settings=null): array
    {
        return CommerceGatewayFactory::candidateSettings($this->configuration->legacy(),$settings??$this->settings());
    }
    private function serialContracts():array
    {
        return \WebEngine\Backend\Database\Universal\Commerce\TrustedItemContracts::serialAllocators();
    }
    public function adapter(): DatabaseAdapterInterface{return CommerceGatewayFactory::create($this->connection(),$this->adapterSettings(),$this->serialContracts(),$this->capabilityRegistry());}
    public function diagnose(): array{return $this->adapter()->diagnostics();}
    public function migrations(): Migrator{return new Migrator($this->connection(),$this->schema);}
    public function codec(): ItemCodecInterface
    {
        $settings=$this->adapterSettings();
        if($settings['codec']==='kayito97k-10')return new Hex10ByteCodec();
        if($settings['codec']==='muemu-16')return new Hex16ByteCodec($settings['profile']==='kayito97k');
        // Uploaded/administrative JSON cannot certify a vendor byte layout. Only a
        // reviewed deployment provider may register an extended writer in source.
        $layouts=\WebEngine\Backend\Database\Universal\Commerce\TrustedItemContracts::layouts();
        $id=$settings['codec_layout']['id']??'';
        if($settings['codec']==='mudevs-25')return new Domain\Items\Hex25ByteCodec(is_string($id)&&isset($layouts[$id])?$layouts[$id]:null);
        return new Hex32ByteCodec(is_string($id)&&isset($layouts[$id])?$layouts[$id]:null);
    }
    public function catalog(): ItemCatalogService{return new ItemCatalogService(new CatalogRepository($this->connection(),$this->schema));}
    public function recipes(): RecipeRepository{return new RecipeRepository($this->connection(),$this->schema,$this->adapter()->capabilities());}
    public function storage(): StorageService{return new StorageService($this->adapter(),$this->codec(),$this->catalog(),$this->schema,$this->settings()['subsystems']['storage']);}
    public function economy(): TransactionCoordinator
    {
        $adapter=$this->adapter();
        return new TransactionCoordinator($adapter,$this->codec(),$this->catalog(),$this->schema,$this->settings()['subsystems']);
    }
    /**
     * The currency registry owned by the Commerce Core Currencies page.
     *
     * Every subsystem that prices, charges or displays a balance reads this
     * catalog, so a currency is declared once and used everywhere.
     */
    public function currencyCatalog(): CurrencyCatalog
    {
        $currencies = $this->adapterSettings()['currencies'] ?? [];
        return new CurrencyCatalog(is_array($currencies) ? $currencies : []);
    }
    public function workshop(): Domain\Recipes\WorkshopService
    {
        return new Domain\Recipes\WorkshopService($this->adapter(),$this->catalog(),$this->storage(),$this->economy(),$this->recipes(),$this->schema,$this->settings()['subsystems'],$this->codec(),$this->multiWarehouse());
    }
    public function workshopApplication(): Contracts\WorkshopApplicationInterface
    {
        return isset($this->applications['workshop']) ? ($this->applications['workshop'])() : $this->buildWorkshopApplication();
    }
    public function buildWorkshopApplication(): Contracts\WorkshopApplicationInterface
    {
        return new Application\WorkshopApplication($this->workshop(), $this->vocabulary());
    }
    public function market(?array $config = null): Domain\Market\MarketService
    {
        return new Domain\Market\MarketService(
            $this->adapter(),
            $this->codec(),
            $this->catalog(),
            $this->storage(),
            $this->economy(),
            $this->schema,
            $config ?? [],
            $this->multiWarehouse(),
            $this->vocabulary()
        );
    }
    /**
     * The item names this deployment presents.
     *
     * The vocabulary is structural, so one instance serves the whole request.
     */
    public function vocabulary(): Contracts\ItemVocabularyInterface
    {
        if($this->vocabulary===null)$this->vocabulary=new Domain\Market\ItemVocabulary();
        return $this->vocabulary;
    }
    public function multiWarehouse(): Domain\Storage\MultiWarehouseService
    {
        return new Domain\Storage\MultiWarehouseService(
            $this->connection(),
            $this->adapter(),
            $this->codec(),
            $this->catalog(),
            $this->schema
        );
    }
    public function vaults(): \WebEngine\Backend\Omniversal\ItemVaultsInterface
    {
        return isset($this->applications['vaults']) ? ($this->applications['vaults'])() : new ItemVaults($this->multiWarehouse());
    }
    /**
     * The shared application contract of the Player Item Market.
     *
     * The page and the HTTP adapter use this contract, so the request
     * vocabulary, the deployment bounds and the offline guard are owned once.
     */
    public function marketApplication(): Contracts\MarketApplicationInterface
    {
        return isset($this->applications['market']) ? ($this->applications['market'])() : $this->buildMarketApplication();
    }
    public function buildMarketApplication(): Contracts\MarketApplicationInterface
    {
        return new Application\MarketApplication($this->market(), $this->catalog(), $this->vocabulary());
    }
    /**
     * The shared application contract of the Webshop.
     *
     * The page and the HTTP adapter use this contract, so the request
     * vocabulary, the field coercion and the checkout shape are owned once.
     */
    public function webshopApplication(): Contracts\WebshopApplicationInterface
    {
        return isset($this->applications['webshop']) ? ($this->applications['webshop'])() : $this->buildWebshopApplication();
    }
    public function buildWebshopApplication(): Contracts\WebshopApplicationInterface
    {
        return new Application\WebshopApplication($this->webshop(), $this->webshopCatalog(), $this->itemPackages(), $this->multiWarehouse(), $this->adapter(), $this->vocabulary());
    }
    public function tooltip(): Domain\Items\ItemTooltipService
    {
        return new Domain\Items\ItemTooltipService($this->catalog());
    }
    /** The session this runtime works on; the wallet shares it with the transactions. */
    private function legacySession(): ?\dB
    {
        if($this->session===null&&$this->sessionFactory!==null){
            try{
                $session=($this->sessionFactory)();
                if($session instanceof \dB)$this->session=$session;
            }catch(\Throwable $error){$this->session=null;}
        }
        return $this->session;
    }

    public function battlepass(): Domain\BattlePass\BattlePassService
    {
        // The currencies the website configured on its Credits Configurations
        // page are paid through the configured wallet, so the pass spends the
        // very currency that page declares. The wallet shares this runtime's
        // session, so a delivery and its payment stay one transaction.
        $credits = null;
        try {
            $session = $this->legacySession();
            if ($session !== null) $credits = new CreditCurrencies($session, $this->configuration->legacy());
        } catch (\Throwable $error) {
            $credits = null;
        }
        try {
            return new Domain\BattlePass\BattlePassService(
                $this->connection(),
                $this->adapter(),
                $this->codec(),
                $this->catalog(),
                $this->tooltip(),
                $this->compatibilityValidator(),
                $this->multiWarehouse(),
                $this->schema,
                null,
                $credits
            );
        } catch (\Throwable $error) {
            return new Domain\BattlePass\BattlePassService(
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                $this->schema,
                null,
                null
            );
        }
    }
    public function battlepassApplication(): Contracts\BattlePassApplicationInterface
    {
        return isset($this->applications['battlepass']) ? ($this->applications['battlepass'])() : $this->buildBattlePassApplication();
    }
    public function buildBattlePassApplication(): Contracts\BattlePassApplicationInterface
    {
        return new Application\BattlePassApplication($this->battlepass(), $this->root);
    }
    /**
     * The unified gateway between a commerce module and the backend.
     *
     * Modules call this service instead of a connection, a table or a codec.
     */
    public function api(): Api\CommerceCoreAPI
    {
        // One gateway for the request. The core handed out a new instance on
        // every call, so the gateway the container served and the one the
        // core held could be two different objects - and only the one the
        // container served had the feature gateways bound to it.
        if($this->api!==null)return $this->api;
        $api=new Api\CommerceCoreAPI(
            $this->connection(),
            $this->adapter(),
            $this->codec(),
            $this->catalog(),
            $this->storage(),
            $this->multiWarehouse(),
            $this->economy(),
            $this->currencyCatalog(),
            $this->tooltip(),
            $this->itemImageResolver(),
            $this->schema
        );
        // Do not cache a partially initialized API if binding refuses.
        if($this->apiInitializer!==null)($this->apiInitializer)($api);
        return $this->api=$api;
    }
    /** The standardized item picture resolver shared by every module. */
    public function itemImageResolver(): Domain\Items\ItemImageResolver
    {
        return Domain\Items\ItemImageResolver::deploymentDefault($this->root);
    }
    public function compatibilityValidator(): Domain\Items\ItemCompatibilityValidator
    {
        return new Domain\Items\ItemCompatibilityValidator($this->catalog(), $this->adapterSettings());
    }
    public function webshopCatalog(): Domain\Webshop\WebshopCatalogService
    {
        return new Domain\Webshop\WebshopCatalogService(
            $this->connection(),
            $this->adapter(),
            $this->catalog(),
            $this->tooltip(),
            $this->schema
        );
    }
    public function itemPackages(): Domain\Webshop\ItemPackageService
    {
        return new Domain\Webshop\ItemPackageService(
            $this->connection(),
            $this->webshopCatalog(),
            $this->catalog(),
            $this->tooltip(),
            $this->multiWarehouse(),
            $this->schema
        );
    }
    public function webshop(): Domain\Webshop\WebshopService
    {
        return new Domain\Webshop\WebshopService(
            $this->connection(),
            $this->adapter(),
            $this->codec(),
            $this->catalog(),
            $this->webshopCatalog(),
            $this->itemPackages(),
            $this->tooltip(),
            $this->compatibilityValidator(),
            $this->multiWarehouse(),
            $this->schema
        );
    }
    public function validator(): DatabaseCompatibilityValidator
    {
        return new DatabaseCompatibilityValidator($this->connection(), $this->serialContracts());
    }
    public function validateCompatibility(?array $candidateSettings = null): array
    {
        $settings = $this->candidateSettings($candidateSettings ?? $this->settings());
        return $this->validator()->validate($settings);
    }
    /**
     * The operator-facing review of the serial allocator contract.
     *
     * It reports whether the deployment's allocator is covered by a reviewed
     * contract, and why it is not when it is not. It approves nothing.
     */
    public function serialContractReview(?array $candidateSettings = null): array
    {
        return $this->validator()->serialContractReview($this->candidateSettings($candidateSettings ?? $this->settings()));
    }
    /**
     * The operator-facing review of every persisted approval.
     *
     * It names what each persisted surface grants and what it is matched
     * against, so an operator does not have to infer the authorisation model
     * from prose. It approves nothing and it reads no database: the
     * conditions that need a live schema are reported as unknown, because
     * they are unknown until they are measured.
     */
    public function approvalReview(?array $settings = null): array
    {
        $raw = $this->candidateSettings($settings ?? $this->settings());
        try {
            // The adapter validates the settings when it is built. The review
            // needs the same result, because the writer capability is decided
            // there and nowhere else.
            $adapterSettings = Adapters\MappingValidator::validate($raw);
        } catch (\Throwable $error) {
            // Settings that do not validate have no writer and no reviewed
            // contract. The review still reports what it can, and says so.
            $adapterSettings = $raw;
        }
        $layouts = \WebEngine\Backend\Database\Universal\Commerce\TrustedItemContracts::layouts();
        $review = new ApprovalReview(
            $adapterSettings,
            $this->serialContracts(),
            is_array($layouts) ? $layouts : [],
            ApprovalReview::inertRecords($this->root)
        );
        return $review->review();
    }
    public function autoDetector(): SchemaAutoDetector
    {
        return new SchemaAutoDetector($this->connection(), $this->serialContracts());
    }
    public function discoverDatabases(): array
    {
        return $this->autoDetector()->discoverDatabases();
    }
    public function autoDetect(?array $baseSettings = null): array
    {
        return $this->autoDetector()->detect(
            $this->candidateSettings($baseSettings ?? $this->settings()),
            $this->configuration->legacy()
        );
    }
    public function autoConfigure(string $actor, string $ip, bool $applyMigrations = false, ?array $baseSettings = null): array
    {
        $migrated = [];
        if ($applyMigrations) {
            try {
                $migrated = $this->migrations()->apply($actor, $ip);
            } catch (\DomainException $error) {
                throw $error;
            } catch (\Throwable $error) {
                throw new \DomainException('Auto-configuration could not apply the Commerce Core migrations. Review migration status and database permissions to create the Core tables, then retry.', 0, $error);
            }
        }
        try {
            $report = $this->autoDetect($baseSettings);
        } catch (\DomainException $error) {
            throw $error;
        } catch (\Throwable $error) {
            throw new \DomainException('Auto-configuration could not read the database schema. Run Auto-detect and check metadata access on the CMS database connection, then retry.', 0, $error);
        }
        $next = $report['settings'];
        $next['enabled'] = false;
        $next['subsystems'] = Settings::defaults()['subsystems'];
        try {
            $this->saveSettings(Settings::validate($next), $actor, $ip);
        } catch (\DomainException $error) {
            throw $error;
        } catch (\Throwable $error) {
            throw new \DomainException('Auto-detection completed, but the disabled draft could not be saved. Check Commerce Core migration status and database write permissions. Before migrations, the CMS configuration directory must also be writable.', 0, $error);
        }
        $report['migrated'] = $migrated;
        return $report;
    }
    public function saveSettings(array $input,string $actor,string $ip): void
    {
        $this->settingsOperation()->save($input,$actor,$ip);
    }
    public function root(): string{return $this->root;}
    public function schema(): string{return $this->schema;}
    public function mediaDirectory(): string{return $this->root.'/includes/cache/commerce-media';}
    /**
     * Where the WebShop Reference gallery lives.
     *
     * The gallery is published inside the template when the reference folder
     * was moved next to the public artwork, because the development folder is
     * not served to the browser.
     */
    public function galleryReferenceDirectory(): string
    {
        $candidates=[
            $this->root.'/templates/default/img/itemgallery/WebShop Reference',
            $this->root.'/dev/WebShop Reference',
        ];
        foreach($candidates as $candidate) if(is_dir($candidate)) return $candidate;
        return $candidates[1];
    }
    public function galleryAssets(): \WebEngine\Backend\Commerce\Media\GalleryAssetService
    {
        return new \WebEngine\Backend\Commerce\Media\GalleryAssetService($this->galleryReferenceDirectory(), $this->mediaDirectory(), $this->root.'/templates/default/img/items', $this->itemImageNormalizer());
    }
    /** The single ingest rule shared by every module that stores an item image. */
    public function itemImageNormalizer(): ItemImageNormalizer
    {
        $media=$this->settings()['media']??[];
        $media=is_array($media)?$media:[];
        return new ItemImageNormalizer(
            (int)($media['max_image_edge']??ItemImageNormalizer::DEFAULT_MAX_EDGE),
            (int)($media['max_image_bytes']??ItemImageNormalizer::DEFAULT_MAX_BYTES)
        );
    }
    /** Publishes item artwork into the public template image directory. */
    public function itemImagePublisher(): \WebEngine\Backend\Commerce\Media\ItemImagePublisher
    {
        return new \WebEngine\Backend\Commerce\Media\ItemImagePublisher($this->root.'/templates/default/img/items',$this->itemImageNormalizer());
    }
    /** Brings artwork that predates the ingest rule back under the same budget. */
    public function itemImageMaintenance(): \WebEngine\Backend\Commerce\Media\ItemImageMaintenance
    {
        return new \WebEngine\Backend\Commerce\Media\ItemImageMaintenance(
            $this->root.'/templates/default/img/items',
            $this->mediaDirectory(),
            $this->itemImageNormalizer(),
            function (int $group, int $index, string $bytes, string $extension): ?string {
                $metadata=$this->uploadImageBytes($bytes,$extension,$group,$index,'maintenance:media','127.0.0.1');
                return isset($metadata['filename'])?(string)$metadata['filename']:null;
            }
        );
    }
    /**
     * Publish the managed image of an item address under the same address in the
     * public template directory, so the webshop and the media store always show
     * the same normalized picture.
     */
    public function publishItemImage(int $group,int $index): ?array
    {
        $media=new \WebEngine\Backend\Commerce\Media\MediaService($this->connection(),$this->mediaDirectory(),$this->schema,null,$this->itemImageNormalizer());
        $path=$media->storedPath($group,$index);
        if($path===null)return null;
        $bytes=@file_get_contents($path);
        if(!is_string($bytes)||$bytes==='')return null;
        return $this->itemImagePublisher()->publish($group,$index,$bytes,pathinfo($path,PATHINFO_EXTENSION));
    }
    public function uploadImage(array $upload,int $group,int $index,string $actor,string $ip):array
    {
        Persistence\CoreSchema::assertReady($this->connection(),$this->schema);
        return (new \WebEngine\Backend\Commerce\Media\MediaService($this->connection(),$this->mediaDirectory(),$this->schema,null,$this->itemImageNormalizer()))->upload($upload,$group,$index,$actor,$ip);
    }
    public function uploadImageBytes(string $bytes,string $extension,int $group,int $index,string $actor,string $ip):array
    {
        Persistence\CoreSchema::assertReady($this->connection(),$this->schema);
        return (new \WebEngine\Backend\Commerce\Media\MediaService($this->connection(),$this->mediaDirectory(),$this->schema,null,$this->itemImageNormalizer()))->uploadBytes($bytes,$extension,$group,$index,$actor,$ip);
    }
}
