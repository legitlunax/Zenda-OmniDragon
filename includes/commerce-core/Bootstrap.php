<?php
declare(strict_types=1);
namespace ZendaMod\CommerceCore;

use WebEngine\Backend\Commerce\Api;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory;
use WebEngine\Backend\Database\Universal\Commerce\PdoMssqlConnection;
use WebEngine\Backend\Database\Universal\Commerce\Diagnostics\DatabaseCompatibilityValidator;
use WebEngine\Backend\Database\Universal\Commerce\Diagnostics\SchemaAutoDetector;
use WebEngine\Backend\Database\Universal\Commerce\Diagnostics\ApprovalReview;
use WebEngine\Backend\Commerce\Config\Settings;
use ZendaMod\CommerceCore\Contracts\DatabaseAdapterInterface;
use WebEngine\Backend\Omniversal\Items\ItemCodecInterface;
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Commerce\Domain\Economy\CurrencyCatalog;
use WebEngine\Backend\Commerce\Domain\Economy\TransactionCoordinator;
use WebEngine\Backend\Omniversal\Items\Hex10ByteCodec;
use WebEngine\Backend\Omniversal\Items\Hex16ByteCodec;
use WebEngine\Backend\Omniversal\Items\Hex32ByteCodec;
use WebEngine\Backend\Commerce\Domain\Items\ItemCatalogService;
use WebEngine\Backend\Commerce\Domain\Items\ItemImageNormalizer;
use WebEngine\Backend\Commerce\Domain\Storage\StorageService;
use ZendaMod\CommerceCore\Migrations\Migrator;
use ZendaMod\CommerceCore\Persistence\Audit;
use ZendaMod\CommerceCore\Persistence\CatalogRepository;
use WebEngine\Backend\Commerce\Recipes\RecipeRepository;
use ZendaMod\CommerceCore\Persistence\Sql;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\SettingsRepository;

/** Historical entry point. All mechanisms are owned by the SDK runtime. */
final class Bootstrap
{
    private \WebEngine\Backend\Commerce\ItemCommerceRuntime $runtime;
    public static function register(Kernel $kernel): void
    {
        \WebEngine\Backend\Commerce\ItemCommerceRuntime::register($kernel);
    }
    public function __construct(Repository $configuration,callable $connectionFactory,string $root,string $schema='dbo',?Contracts\ItemVocabularyInterface $vocabulary=null)
    {
        $this->runtime = new \WebEngine\Backend\Commerce\ItemCommerceRuntime($configuration,$connectionFactory,$root,$schema,$vocabulary);
    }
    public function connection(): SqlConnectionInterface
    {
        return $this->runtime->connection();
    }
    public function settings(): array
    {
        return $this->runtime->settings();
    }
    public function adapter(): DatabaseAdapterInterface
    {
        return $this->runtime->adapter();
    }
    public function diagnose(): array
    {
        return $this->runtime->diagnose();
    }
    public function migrations(): Migrator
    {
        return $this->runtime->migrations();
    }
    public function codec(): ItemCodecInterface
    {
        return $this->runtime->codec();
    }
    public function catalog(): ItemCatalogService
    {
        return $this->runtime->catalog();
    }
    public function recipes(): RecipeRepository
    {
        return $this->runtime->recipes();
    }
    public function storage(): StorageService
    {
        return $this->runtime->storage();
    }
    public function economy(): TransactionCoordinator
    {
        return $this->runtime->economy();
    }
    public function currencyCatalog(): CurrencyCatalog
    {
        return $this->runtime->currencyCatalog();
    }
    public function workshop(): Domain\Recipes\WorkshopService
    {
        return $this->runtime->workshop();
    }
    public function workshopApplication(): Contracts\WorkshopApplicationInterface
    {
        return $this->runtime->workshopApplication();
    }
    public function market(?array $config = null): Domain\Market\MarketService
    {
        return $this->runtime->market($config);
    }
    public function vocabulary(): Contracts\ItemVocabularyInterface
    {
        return $this->runtime->vocabulary();
    }
    public function multiWarehouse(): Domain\Storage\MultiWarehouseService
    {
        return $this->runtime->multiWarehouse();
    }
    public function marketApplication(): Contracts\MarketApplicationInterface
    {
        return $this->runtime->marketApplication();
    }
    public function webshopApplication(): Contracts\WebshopApplicationInterface
    {
        return $this->runtime->webshopApplication();
    }
    public function tooltip(): Domain\Items\ItemTooltipService
    {
        return $this->runtime->tooltip();
    }
    public function api(): Api\CommerceCoreAPI
    {
        return $this->runtime->api();
    }
    public function itemImageResolver(): Domain\Items\ItemImageResolver
    {
        return $this->runtime->itemImageResolver();
    }
    public function compatibilityValidator(): Domain\Items\ItemCompatibilityValidator
    {
        return $this->runtime->compatibilityValidator();
    }
    public function webshopCatalog(): Domain\Webshop\WebshopCatalogService
    {
        return $this->runtime->webshopCatalog();
    }
    public function itemPackages(): Domain\Webshop\ItemPackageService
    {
        return $this->runtime->itemPackages();
    }
    public function webshop(): Domain\Webshop\WebshopService
    {
        return $this->runtime->webshop();
    }
    public function validator(): DatabaseCompatibilityValidator
    {
        return $this->runtime->validator();
    }
    public function validateCompatibility(?array $candidateSettings = null): array
    {
        return $this->runtime->validateCompatibility($candidateSettings);
    }
    public function serialContractReview(?array $candidateSettings = null): array
    {
        return $this->runtime->serialContractReview($candidateSettings);
    }
    public function approvalReview(?array $settings = null): array
    {
        return $this->runtime->approvalReview($settings);
    }
    public function autoDetector(): SchemaAutoDetector
    {
        return $this->runtime->autoDetector();
    }
    public function discoverDatabases(): array
    {
        return $this->runtime->discoverDatabases();
    }
    public function autoDetect(?array $baseSettings = null): array
    {
        return $this->runtime->autoDetect($baseSettings);
    }
    public function autoConfigure(string $actor, string $ip, bool $applyMigrations = false, ?array $baseSettings = null): array
    {
        return $this->runtime->autoConfigure($actor,$ip,$applyMigrations,$baseSettings);
    }
    public function saveSettings(array $input,string $actor,string $ip): void
    {
        $this->runtime->saveSettings($input,$actor,$ip);
    }
    public function root(): string
    {
        return $this->runtime->root();
    }
    public function schema(): string
    {
        return $this->runtime->schema();
    }
    public function mediaDirectory(): string
    {
        return $this->runtime->mediaDirectory();
    }
    public function galleryReferenceDirectory(): string
    {
        return $this->runtime->galleryReferenceDirectory();
    }
    public function galleryAssets(): \WebEngine\Backend\Commerce\Media\GalleryAssetService
    {
        return $this->runtime->galleryAssets();
    }
    public function itemImageNormalizer(): ItemImageNormalizer
    {
        return $this->runtime->itemImageNormalizer();
    }
    public function itemImagePublisher(): \WebEngine\Backend\Commerce\Media\ItemImagePublisher
    {
        return $this->runtime->itemImagePublisher();
    }
    public function itemImageMaintenance(): \WebEngine\Backend\Commerce\Media\ItemImageMaintenance
    {
        return $this->runtime->itemImageMaintenance();
    }
    public function publishItemImage(int $group,int $index): ?array
    {
        return $this->runtime->publishItemImage($group,$index);
    }
    public function uploadImage(array $upload,int $group,int $index,string $actor,string $ip): array
    {
        return $this->runtime->uploadImage($upload,$group,$index,$actor,$ip);
    }
    public function uploadImageBytes(string $bytes,string $extension,int $group,int $index,string $actor,string $ip): array
    {
        return $this->runtime->uploadImageBytes($bytes,$extension,$group,$index,$actor,$ip);
    }
}
