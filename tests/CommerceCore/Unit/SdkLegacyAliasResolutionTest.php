<?php
declare(strict_types=1);
/**
 * The historical names are the same type, and a historical catch matches.
 *
 * The backend autoloader registers the compatibility aliases eagerly. That is
 * deliberate: PHP resolves a catch type when the try block is compiled and
 * does not autoload it there, so a historical catch only matches when the
 * alias is already registered. This suite proves that the aliases are the
 * canonical SDK types, and that a catch written with a historical name still
 * catches the canonical failure.
 */
return static function (callable $check, callable $throws): void {
    $root = str_replace('\\', '/', dirname(__DIR__, 3));
    require_once $root . '/includes/backend/autoload.php';

    $aliases = [
        // interface
        ['ZendaMod\\CommerceCore\\Contracts\\SqlConnectionInterface', 'WebEngine\\Backend\\Database\\Universal\\Commerce\\Contracts\\SqlConnectionInterface', 'interface'],
        ['ZendaMod\\CommerceCore\\Contracts\\DatabaseAdapterInterface', 'WebEngine\\Backend\\Database\\Universal\\Commerce\\Contracts\\DatabaseAdapterInterface', 'interface'],
        ['ZendaMod\\CommerceCore\\Contracts\\AccountRepositoryInterface', 'WebEngine\\Backend\\Database\\Universal\\Commerce\\Contracts\\AccountRepositoryInterface', 'interface'],
        ['ZendaMod\\CommerceCore\\Contracts\\CharacterRepositoryInterface', 'WebEngine\\Backend\\Database\\Universal\\Commerce\\Contracts\\CharacterRepositoryInterface', 'interface'],
        ['ZendaMod\\CommerceCore\\Contracts\\StorageContainerInterface', 'WebEngine\\Backend\\Database\\Universal\\Commerce\\Contracts\\StorageContainerInterface', 'interface'],
        ['ZendaMod\\CommerceCore\\Contracts\\CurrencyProviderInterface', 'WebEngine\\Backend\\Database\\Universal\\Commerce\\Contracts\\CurrencyProviderInterface', 'interface'],
        ['ZendaMod\\CommerceCore\\Contracts\\ItemSerialProviderInterface', 'WebEngine\\Backend\\Database\\Universal\\Commerce\\Contracts\\ItemSerialProviderInterface', 'interface'],
        ['ZendaMod\\CommerceCore\\Contracts\\OnlineStatusVerifierInterface', 'WebEngine\\Backend\\Database\\Universal\\Commerce\\Contracts\\OnlineStatusVerifierInterface', 'interface'],
        ['ZendaMod\\CommerceCore\\Contracts\\ActionableErrorInterface', 'WebEngine\\Backend\\Commerce\\Contracts\\ActionableErrorInterface', 'interface'],
        ['ZendaMod\\CommerceCore\\Contracts\\ItemCodecInterface', 'WebEngine\\Backend\\Omniversal\\Items\\ItemCodecInterface', 'interface'],
        ['ZendaMod\\CommerceCore\\Contracts\\ItemVocabularyInterface', 'WebEngine\\Backend\\Commerce\\Contracts\\ItemVocabularyInterface', 'interface'],
        ['ZendaMod\\CommerceCore\\Contracts\\MarketApplicationInterface', 'WebEngine\\Backend\\Commerce\\Contracts\\MarketApplicationInterface', 'interface'],
        ['ZendaMod\\CommerceCore\\Contracts\\WebshopApplicationInterface', 'WebEngine\\Backend\\Commerce\\Contracts\\WebshopApplicationInterface', 'interface'],
        ['ZendaMod\\CommerceCore\\Contracts\\WorkshopApplicationInterface', 'WebEngine\\Backend\\Commerce\\Contracts\\WorkshopApplicationInterface', 'interface'],
        ['ZendaMod\\CommerceCore\\Contracts\\WorkshopGateway', 'WebEngine\\Backend\\Commerce\\Contracts\\WorkshopGateway', 'interface'],
        ['ZendaMod\\CommerceCore\\Api\\CurrencyGatewayInterface', 'WebEngine\\Backend\\Commerce\\Api\\CurrencyGatewayInterface', 'interface'],
        // class
        ['ZendaMod\\CommerceCore\\Api\\CommerceCoreException', 'WebEngine\\Backend\\Commerce\\Api\\CommerceCoreException', 'class'],
        ['ZendaMod\\CommerceCore\\Api\\CommerceCoreAPI', 'WebEngine\\Backend\\Commerce\\Api\\CommerceCoreAPI', 'class'],
        ['ZendaMod\\CommerceCore\\Api\\BoundGateway', 'WebEngine\\Backend\\Commerce\\Api\\BoundGateway', 'class'],
        ['ZendaMod\\CommerceCore\\Api\\CatalogGateway', 'WebEngine\\Backend\\Commerce\\Api\\CatalogGateway', 'class'],
        ['ZendaMod\\CommerceCore\\Api\\CurrencyGateway', 'WebEngine\\Backend\\Commerce\\Api\\CurrencyGateway', 'class'],
        ['ZendaMod\\CommerceCore\\Api\\GiftCodeGateway', 'WebEngine\\Backend\\Commerce\\Api\\GiftCodeGateway', 'class'],
        ['ZendaMod\\CommerceCore\\Api\\InventoryGateway', 'WebEngine\\Backend\\Commerce\\Api\\InventoryGateway', 'class'],
        ['ZendaMod\\CommerceCore\\Api\\ItemGateway', 'WebEngine\\Backend\\Commerce\\Api\\ItemGateway', 'class'],
        ['ZendaMod\\CommerceCore\\Api\\LotteryGateway', 'WebEngine\\Backend\\Commerce\\Api\\LotteryGateway', 'class'],
        ['ZendaMod\\CommerceCore\\Api\\RewardsGateway', 'WebEngine\\Backend\\Commerce\\Api\\RewardsGateway', 'class'],
        ['ZendaMod\\CommerceCore\\Api\\StoreGateway', 'WebEngine\\Backend\\Commerce\\Api\\StoreGateway', 'class'],
        ['ZendaMod\\CommerceCore\\Api\\CommerceFailure', 'WebEngine\\Backend\\Commerce\\Api\\CommerceFailure', 'class'],
        ['ZendaMod\\CommerceCore\\Persistence\\DatabaseOperationException', 'WebEngine\\Backend\\Database\\Universal\\Commerce\\Persistence\\DatabaseOperationException', 'class'],
        ['ZendaMod\\CommerceCore\\Admin\\FeatureWorkspace', 'WebEngine\\Backend\\Commerce\\Admin\\FeatureWorkspace', 'class'],
        ['ZendaMod\\CommerceCore\\Admin\\AdminFeatureWorkspace', 'WebEngine\\Backend\\Commerce\\Admin\\AdminFeatureWorkspace', 'class'],
        ['ZendaMod\\CommerceCore\\Admin\\Workspace', 'WebEngine\\Backend\\Commerce\\Admin\\Workspace', 'class'],
        ['ZendaMod\\CommerceCore\\Domain\\Items\\Hex16ByteCodec', 'WebEngine\\Backend\\Omniversal\\Items\\Hex16ByteCodec', 'class'],
        ['ZendaMod\\CommerceCore\\Domain\\Items\\ItemCodecCatalog', 'WebEngine\\Backend\\Omniversal\\Items\\ItemCodecCatalog', 'class'],
        ['ZendaMod\\CommerceCore\\Domain\\Storage\\GridMapService', 'WebEngine\\Backend\\Omniversal\\Storage\\GridMapService', 'class'],
        // trait
        ['ZendaMod\\CommerceCore\\Api\\ApiGuard', 'WebEngine\\Backend\\Commerce\\Api\\ApiGuard', 'trait'],
        ['ZendaMod\\CommerceCore\\Api\\TranslatesWalletReferences', 'WebEngine\\Backend\\Commerce\\Api\\TranslatesWalletReferences', 'trait'],
    ];

    // 1. Every historical name is registered, and it is the canonical type.
    foreach ($aliases as [$alias, $canonical, $kind]) {
        $resolved = $kind === 'interface'
            ? interface_exists($alias)
            : ($kind === 'trait' ? trait_exists($alias) : class_exists($alias));
        $check($resolved, 'The historical name is registered: ' . $alias);
        if (!$resolved) continue;
        $aliasEntry = new ReflectionClass($alias);
        $canonicalEntry = new ReflectionClass($canonical);
        $check($aliasEntry->getName() === $canonicalEntry->getName(),
            'The historical name and the canonical type are one identity: ' . $alias);
        $check($aliasEntry->getFileName() === $canonicalEntry->getFileName(),
            'The historical name is served by the canonical implementation: ' . $alias);
    }

    // 2. A catch written with a historical name catches the canonical failure.
    //    PHP does not autoload a catch type, so this only works because the
    //    alias is registered by the bootstrap.
    $caught = false;
    try {
        throw new \WebEngine\Backend\Database\Universal\Commerce\Persistence\DatabaseOperationException(['22001', 2628, 'private']);
    } catch (\ZendaMod\CommerceCore\Persistence\DatabaseOperationException $error) {
        $caught = $error instanceof \WebEngine\Backend\Database\Universal\Commerce\Persistence\DatabaseOperationException;
    } catch (\Throwable $error) {
        $caught = false;
    }
    $check($caught, 'A historical catch still catches the canonical failure');

    $caught = false;
    try {
        throw new \WebEngine\Backend\Commerce\Api\CommerceCoreException(
            \WebEngine\Backend\Commerce\Api\CommerceCoreException::REJECTED,
            'refused'
        );
    } catch (\ZendaMod\CommerceCore\Api\CommerceCoreException $error) {
        $caught = $error->errorCode() === \WebEngine\Backend\Commerce\Api\CommerceCoreException::REJECTED;
    } catch (\Throwable $error) {
        $caught = false;
    }
    $check($caught, 'A historical API catch still catches the canonical refusal');

    // 3. An instanceof check on a historical name still holds.
    $workspace = new \WebEngine\Backend\Commerce\Admin\AdminFeatureWorkspace(
        new \WebEngine\Backend\Commerce\Admin\Workspace(
            new class {
                public function settings(): array { return []; }
            },
            null
        ),
        [],
        null
    );
    $check($workspace instanceof \ZendaMod\CommerceCore\Admin\FeatureWorkspace,
        'A historical ancestry check still holds');
};
