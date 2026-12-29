<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Admin\GlobalCatalogWorkspace;
use ZendaMod\CommerceCore\Adapters\Presets;
use ZendaMod\CommerceCore\Domain\Catalog\GlobalItemCatalog;
use ZendaMod\CommerceCore\Domain\Items\AncientType;
use ZendaMod\CommerceCore\Domain\Items\ItemCatalogService;
use ZendaMod\CommerceCore\Domain\Items\ItemTooltipService;

require_once dirname(__DIR__, 3) . '/dev/tests/Support/CommerceCoreSyntheticApi.php';

/**
 * The ancient option: a type, not a switch.
 *
 * Mu Online stores the ancient option in one byte, and the two values an
 * ancient item carries are 5 and 6. Everything here runs over synthetic
 * collaborators: no installed bootstrap, no SQL, no HTTP and no writes
 * outside the in-memory catalogue.
 */
return static function (callable $check, callable $throws): void {
    // ------------------------------------------------- the one contract

    $check(AncientType::isSupported(0) && AncientType::isSupported(5) && AncientType::isSupported(6),
        'None, type 5 and type 6 are the ancient options this platform supports.');
    $check(!AncientType::isSupported(1) && !AncientType::isSupported(2) && !AncientType::isSupported(7)
        && !AncientType::isSupported(10) && !AncientType::isSupported(255),
        'A value outside the two types is not an ancient option this platform supports.');
    $check(AncientType::normalize(5) === 5 && AncientType::normalize('6') === 6
        && AncientType::normalize(0) === 0 && AncientType::normalize('') === 0
        && AncientType::normalize(null) === 0,
        'A request may name none, type 5 or type 6.');
    $throws(static function (): void { AncientType::normalize(1); },
        'A value outside the two types is refused.', \DomainException::class);
    $throws(static function (): void { AncientType::normalize(2); },
        'The value a legacy tier two used is refused.', \DomainException::class);
    $throws(static function (): void { AncientType::normalize(255); },
        'A byte outside the ancient options is refused.', \DomainException::class);
    $throws(static function (): void { AncientType::normalize('five'); },
        'A value that is not a number is refused.', \DomainException::class);
    $throws(static function (): void { AncientType::normalize(true); },
        'A legacy switch is refused instead of being promoted to a type.', \DomainException::class);
    $check(AncientType::tier(5) === 1 && AncientType::tier(6) === 2 && AncientType::tier(3) === null,
        'The two types belong to a tier, and an unknown value has none.');
    $check(AncientType::label(0) === 'None' && AncientType::label(5) === 'Type 5 (Tier I)'
        && AncientType::label(6) === 'Type 6 (Tier II)' && AncientType::label(3) === 'Type 3',
        'Every ancient value is named by the byte it carries.');
    $check(AncientType::choices() === [0 => 'None', 5 => 'Type 5 (Tier I)', 6 => 'Type 6 (Tier II)'],
        'The choices an ancient option is offered under are the three the platform knows.');
    $check(isset(AncientType::choicesFor(1)[1]) && AncientType::choicesFor(1)[1] !== 'None',
        'A stored value the platform does not know stays visible instead of being hidden.');

    // ------------------------------------------------ the catalogue types

    $emptyCatalog = new class {
        public function versions(): array { return []; }
        public function items(int $versionId, int $limit = 100): array { return []; }
        public function active(): ?array { return null; }
        public function item(int $group, int $index): ?array { return null; }
    };

    $connection = new CommerceCoreSyntheticConnection();
    $connection->catalogInstalled = true;
    $connection->seedCatalog([], [], [], []);
    $catalog = new GlobalItemCatalog($connection, 'dbo');
    $capabilities = Presets::defaults('kayito97k')['capabilities'];
    $tooltips = new ItemTooltipService(new ItemCatalogService($emptyCatalog));
    $api = commerceCoreSyntheticApi([], $connection);
    $core = new class ($capabilities) {
        private array $capabilities;
        public function __construct(array $capabilities) { $this->capabilities = $capabilities; }
        public function adapter(): object
        {
            $capabilities = $this->capabilities;
            return new class ($capabilities) {
                private array $capabilities;
                public function __construct(array $capabilities) { $this->capabilities = $capabilities; }
                public function capabilities(): array { return $this->capabilities; }
            };
        }
        public function catalog(): ItemCatalogService
        {
            return new ItemCatalogService(new class {
                public function versions(): array { return []; }
                public function items(int $versionId, int $limit = 100): array { return []; }
                public function active(): ?array { return null; }
                public function item(int $group, int $index): ?array { return null; }
            });
        }
    };
    $workspace = new GlobalCatalogWorkspace($core, static function () use ($api) { return $api; });

    $product = static function (array $overrides = []): array {
        return array_replace([
            'sku' => 'ANCIENT-1', 'title' => 'Ancient product', 'description' => 'A type.',
            'item_group' => 0, 'item_index' => 15, 'item_level' => 0, 'item_additional' => 0,
            'item_skill' => false, 'item_luck' => false, 'item_excellent' => 0, 'item_ancient' => 0,
            'item_harmony' => 0, 'item_option380' => false, 'item_sockets' => '', 'item_durability' => null,
            'class_mask' => 0, 'min_level' => 0, 'max_level' => 15, 'is_stackable' => false, 'image_key' => null,
            'allow_skill' => false, 'allow_luck' => false, 'allow_ancient' => true, 'allow_harmony' => false,
            'allow_option380' => false, 'max_sockets' => 0, 'is_enabled' => true,
        ], $overrides);
    };

    $one = $catalog->saveProduct($product(['sku' => 'ANCIENT-5', 'item_ancient' => 5]));
    $six = $catalog->saveProduct($product(['sku' => 'ANCIENT-6', 'item_ancient' => 6]));
    $storedOne = $catalog->product($one);
    $storedSix = $catalog->product($six);
    $check((int)$storedOne['item_ancient'] === 5 && (int)$storedSix['item_ancient'] === 6,
        'A product keeps the ancient type it was given.');
    $check(!is_bool($storedOne['item_ancient']) && !is_bool($storedSix['item_ancient']),
        'The ancient option of a product is a type, not a switch.');
    $throws(static function () use ($catalog, $product): void {
        $catalog->saveProduct($product(['sku' => 'ANCIENT-LEGACY', 'item_ancient' => true]));
    }, 'A product cannot be saved with the legacy ancient switch.', \DomainException::class);
    $throws(static function () use ($catalog, $product): void {
        $catalog->saveProduct($product(['sku' => 'ANCIENT-ONE', 'item_ancient' => 1]));
    }, 'A product cannot be saved with an ancient value the platform does not know.', \DomainException::class);

    $packageId = $catalog->savePackage(['code' => 'ANCIENT-PACK', 'name' => 'Ancient pack'], [
        ['product_id' => null, 'group' => 0, 'index' => 0, 'ancient' => 6, 'quantity' => 1],
        ['product_id' => null, 'group' => 0, 'index' => 1, 'ancient' => 5, 'quantity' => 1],
    ]);
    $members = $catalog->package($packageId);
    $check((int)$members['items'][0]['ancient'] === 6 && (int)$members['items'][1]['ancient'] === 5,
        'A package member keeps the ancient type it was given.');
    $throws(static function () use ($catalog): void {
        $catalog->savePackage(['code' => 'ANCIENT-PACK-BAD', 'name' => 'Bad pack'], [
            ['product_id' => null, 'group' => 0, 'index' => 0, 'ancient' => 1, 'quantity' => 1],
        ]);
    }, 'A package member cannot carry an ancient value the platform does not know.', \DomainException::class);

    // -------------------------------------------- the administration form

    $posted = $product([
        'catalog_action' => 'save_product', 'id' => '', 'sku' => 'ANCIENT-FORM',
        'item_ancient' => '6', 'item_skill' => '0', 'item_luck' => '0', 'item_excellent' => '0',
        'item_option380' => '0', 'item_harmony' => '0', 'item_level' => '0', 'item_additional' => '0',
        'item_group' => '0', 'item_index' => '15', 'item_sockets' => '', 'item_durability' => '',
        'class_mask' => '0', 'min_level' => '0', 'max_level' => '15', 'is_stackable' => '0', 'image_key' => '',
        'allow_skill' => '0', 'allow_luck' => '0', 'allow_ancient' => '1', 'allow_harmony' => '0',
        'allow_option380' => '0', 'max_sockets' => '0', 'is_enabled' => '1', 'description' => '',
    ]);
    $saved = $workspace->dispatch($posted, 'Owner', '127.0.0.1');
    $savedId = (int)($saved['result']['edit'] ?? 0);
    $form = $catalog->product($savedId);
    $check($savedId > 0 && (int)$form['item_ancient'] === 6,
        'The product form stores the ancient type the operator chose.');
    $throws(static function () use ($workspace, $posted): void {
        $workspace->dispatch(array_replace($posted, ['sku' => 'ANCIENT-FORM-BAD', 'item_ancient' => '1']), 'Owner', '127.0.0.1');
    }, 'The product form refuses an ancient value the platform does not know.', \DomainException::class);

    $packagePost = [
        'catalog_action' => 'save_package', 'id' => '', 'code' => 'ANCIENT-FORM-PACK',
        'name' => 'Ancient form pack', 'description' => '', 'is_enabled' => '1',
        'members' => [
            '0' => ['source' => 'custom', 'product_id' => '0', 'quantity' => '1', 'group' => '0', 'index' => '0',
                'level' => '0', 'ancient' => '5', 'include' => '1'],
        ],
    ];
    $packageResult = $workspace->dispatch($packagePost, 'Owner', '127.0.0.1');
    $packageId = (int)($packageResult['result']['edit'] ?? 0);
    $savedPackage = $catalog->package($packageId);
    $check($packageId > 0 && (int)$savedPackage['items'][0]['ancient'] === 5,
        'The package form stores the ancient type the operator chose.');
    $throws(static function () use ($workspace, $packagePost): void {
        $members = $packagePost['members'];
        $members['0']['ancient'] = '2';
        $workspace->dispatch(array_replace($packagePost, ['code' => 'ANCIENT-FORM-PACK-BAD', 'members' => $members]), 'Owner', '127.0.0.1');
    }, 'The package form refuses an ancient value the platform does not know.', \DomainException::class);

    // -------------------------------------------------- what a player sees

    $payloadFive = $tooltips->buildPayload(['group' => 0, 'index' => 15, 'ancient' => 5]);
    $payloadSix = $tooltips->buildPayload(['group' => 0, 'index' => 15, 'ancient' => 6]);
    $payloadUnknown = $tooltips->buildPayload(['group' => 0, 'index' => 15, 'ancient' => 3]);
    $labelFive = (string)($payloadFive['ancient_info']['tier_label'] ?? '');
    $labelSix = (string)($payloadSix['ancient_info']['tier_label'] ?? '');
    $labelUnknown = (string)($payloadUnknown['ancient_info']['tier_label'] ?? '');
    $check($labelFive !== '' && $labelFive !== $labelSix,
        'The two ancient types are told apart in the item tooltip.');
    $check(strpos($labelFive, '5') !== false && strpos($labelSix, '6') !== false,
        'The tooltip names the ancient byte the item carries.');
    $check(strpos($labelUnknown, '3') !== false,
        'An ancient value the platform does not know is named, not hidden.');
    $check((int)($payloadFive['ancient_info']['tier'] ?? 0) === 5
        && (int)($payloadSix['ancient_info']['tier'] ?? 0) === 6,
        'The tooltip reports the ancient type the item carries.');
    $htmlFive = $tooltips->renderHtml($payloadFive);
    $htmlSix = $tooltips->renderHtml($payloadSix);
    $check($htmlFive !== $htmlSix,
        'The rendered tooltip of a type 5 item differs from the rendered tooltip of a type 6 item.');
};
