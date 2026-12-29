<?php
declare(strict_types=1);
// No Composer installation is needed to preserve the existing XAMPP deployment.
$backendLegacyMap = require __DIR__ . '/legacy-map.php';
spl_autoload_register(static function (string $class) use ($backendLegacyMap): void {
    $prefix = 'WebEngine\\Backend\\';
    $commercePrefix = 'ZendaMod\\CommerceCore\\';
    if (strpos($class, $commercePrefix) === 0) {
        $relative = substr($class, strlen($commercePrefix));
        if (!preg_match('/^[A-Za-z0-9_\\\\]+$/D', $relative)) return;
        $file = dirname(__DIR__) . '/commerce-core/' . str_replace('\\', '/', $relative) . '.php';
    } elseif (strpos($class, $prefix) === 0) {
        $relative = substr($class, strlen($prefix));
        if (!preg_match('/^[A-Za-z0-9_\\\\]+$/D', $relative)) return;
        $file = __DIR__ . '/src/' . str_replace('\\', '/', $relative) . '.php';
    } else {
        $key = strtolower($class);
        if (!isset($backendLegacyMap[$key])) return;
        $file = dirname(__DIR__) . '/classes/' . $backendLegacyMap[$key];
    }
    if (is_file($file)) require_once $file;
});
unset($backendLegacyMap);
// Resolve historical interface names before PHP checks return-type covariance.
// Implementations now use SDK contracts; legacy callers retain identical type identity.
//
// These stay eager on purpose. PHP resolves a catch type when the try block
// is compiled and does NOT autoload it there, so a historical catch only
// matches when the alias is already registered. Every alias below forwards to
// the canonical SDK type, so the alias and the canonical class are one entry.
foreach (['SqlConnectionInterface','DatabaseAdapterInterface','AccountRepositoryInterface','CharacterRepositoryInterface','StorageContainerInterface','CurrencyProviderInterface','ItemSerialProviderInterface','OnlineStatusVerifierInterface'] as $sdkContract) {
    interface_exists('ZendaMod\\CommerceCore\\Contracts\\'.$sdkContract);
}
unset($sdkContract);
// Historical catches, instanceof checks and deployment implementations must resolve
// the alias before PHP compares it with an already loaded canonical SDK type.
foreach (['ActionableErrorInterface','ItemCodecInterface','ItemVocabularyInterface','MarketApplicationInterface','WebshopApplicationInterface','WorkshopApplicationInterface','WorkshopGateway'] as $sdkContract) {
    interface_exists('ZendaMod\\CommerceCore\\Contracts\\'.$sdkContract);
}
interface_exists('ZendaMod\\CommerceCore\\Api\\CurrencyGatewayInterface');
interface_exists('WebEngine\\Backend\\Database\\Universal\\UniversalSdkInterface');
foreach (['CommerceCoreException','CommerceCoreAPI','BoundGateway','CatalogGateway','CurrencyGateway','GiftCodeGateway','InventoryGateway','ItemGateway','LotteryGateway','RewardsGateway','StoreGateway','CommerceFailure'] as $sdkGateway) {
    class_exists('ZendaMod\\CommerceCore\\Api\\'.$sdkGateway);
}
foreach (['ApiGuard','TranslatesWalletReferences'] as $sdkGateway) {
    trait_exists('ZendaMod\\CommerceCore\\Api\\'.$sdkGateway);
}
unset($sdkGateway);
unset($sdkContract);

// Historical exception catches must resolve before PHP matches canonical failures.
class_exists('ZendaMod\\CommerceCore\\Persistence\\DatabaseOperationException');
// String-based historical ancestry checks do not autoload the compared base.
class_exists('ZendaMod\\CommerceCore\\Admin\\FeatureWorkspace');

