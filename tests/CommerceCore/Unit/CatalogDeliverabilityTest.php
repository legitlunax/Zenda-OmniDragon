<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Adapters\MappingValidator;
use ZendaMod\CommerceCore\Adapters\Presets;
use ZendaMod\CommerceCore\Config\Settings;
use ZendaMod\CommerceCore\Domain\Catalog\CatalogDraftPreview;
use ZendaMod\CommerceCore\Domain\Catalog\GlobalItemCatalog;
use ZendaMod\CommerceCore\Domain\Catalog\ItemRewardService;
use ZendaMod\CommerceCore\Domain\Items\Hex10ByteCodec;
use ZendaMod\CommerceCore\Domain\Items\ItemCatalogService;
use ZendaMod\CommerceCore\Domain\Items\ItemFields;
use ZendaMod\CommerceCore\Domain\Items\ItemTooltipService;
use ZendaMod\CommerceCore\Domain\Items\ItemValidator;
use ZendaMod\CommerceCore\Domain\Storage\MultiWarehouseService;

require_once dirname(__DIR__, 3) . '/dev/tests/Support/CommerceCoreSyntheticApi.php';

/**
 * The catalogue preview and the shared delivery path must agree about the
 * item they describe.
 *
 * The AdminCP item catalogue lets an operator give one item a level limit of
 * its own. A global product that carries a level above that limit is refused
 * when it is delivered, so a preview that called such a draft valid would be
 * promising a delivery the platform refuses.
 *
 * Everything runs over synthetic collaborators. No installed bootstrap, no
 * SQL, no HTTP and no writes outside the in-memory catalogue.
 */
return static function (callable $check, callable $throws): void {
    // The item catalogue the draft is checked against. One item carries a
    // level limit of its own; every other item falls back to the platform's
    // default of +15.
    $items = new ItemCatalogService(new class {
        public function versions(): array { return []; }
        public function items(int $versionId, int $limit = 100): array { return []; }
        public function active(): ?array { return null; }
        public function item(int $group, int $index): ?array
        {
            if ((int)$group !== 0 || (int)$index !== 15) return null;
            return [
                'item_group' => 0, 'item_index' => 15, 'name' => 'Sealed blade',
                'width' => 1, 'height' => 3, 'slot' => -1,
                'max_durability' => 255, 'max_level' => 9, 'class_flags' => [],
                'raw_attributes' => [],
            ];
        }
    });

    $capabilities = Presets::defaults('kayito97k')['capabilities'];
    $check((int)$capabilities['max_item_level'] === 11,
        'The deployment format allows a level of +11, so the catalogue limit is the one that bites.');

    // The global catalogue holds one product whose item is above the limit
    // of the item it points at.
    $connection = new CommerceCoreSyntheticConnection();
    $connection->catalogInstalled = true;
    $connection->seedCatalog(
        [
            [
                'id' => 1, 'sku' => 'TOO-HIGH', 'title' => 'Too high', 'description' => null,
                'item_group' => 0, 'item_index' => 15, 'item_level' => 10, 'item_additional' => 0,
                'item_skill' => 0, 'item_luck' => 0, 'item_excellent' => 0, 'item_ancient' => 0,
                'item_harmony' => 0, 'item_option380' => 0, 'item_sockets' => '', 'item_durability' => null,
                'class_mask' => 0, 'min_level' => 0, 'max_level' => 15, 'is_stackable' => 0, 'image_key' => null,
                'allow_skill' => 1, 'allow_luck' => 1, 'allow_ancient' => 0, 'allow_harmony' => 0,
                'allow_option380' => 0, 'max_sockets' => 0, 'is_enabled' => 1,
                'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
            ],
            [
                'id' => 2, 'sku' => 'AT-LIMIT', 'title' => 'At the limit', 'description' => null,
                'item_group' => 0, 'item_index' => 15, 'item_level' => 9, 'item_additional' => 0,
                'item_skill' => 0, 'item_luck' => 0, 'item_excellent' => 0, 'item_ancient' => 0,
                'item_harmony' => 0, 'item_option380' => 0, 'item_sockets' => '', 'item_durability' => null,
                'class_mask' => 0, 'min_level' => 0, 'max_level' => 15, 'is_stackable' => 0, 'image_key' => null,
                'allow_skill' => 1, 'allow_luck' => 1, 'allow_ancient' => 0, 'allow_harmony' => 0,
                'allow_option380' => 0, 'max_sockets' => 0, 'is_enabled' => 1,
                'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
            ],
        ],
        [],
        [],
        []
    );

    $catalog = new GlobalItemCatalog($connection, 'dbo');
    $tooltips = new ItemTooltipService($items);
    $preview = new CatalogDraftPreview($catalog, $tooltips, $items, $capabilities);

    // ------------------------------------------------------- the preview

    $tooHigh = $preview->previewProduct([
        'sku' => 'DRAFT-HIGH', 'title' => 'Too high', 'item_group' => 0, 'item_index' => 15,
        'item_level' => 10,
    ]);
    $check($tooHigh['valid'] === false,
        'A draft above the level limit of the item it points at is not a valid draft.');
    $check(in_array('The catalog item level limit was exceeded.', $tooHigh['errors'], true),
        'The preview says the item is above the level the item catalogue allows.');

    $atLimit = $preview->previewProduct([
        'sku' => 'DRAFT-LIMIT', 'title' => 'At the limit', 'item_group' => 0, 'item_index' => 15,
        'item_level' => 9,
    ]);
    $check($atLimit['valid'] === true,
        'A draft exactly at the level limit of the item it points at is a valid draft.');

    $otherItem = $preview->previewProduct([
        'sku' => 'DRAFT-OTHER', 'title' => 'Another item', 'item_group' => 2, 'item_index' => 7,
        'item_level' => 10,
    ]);
    $check($otherItem['valid'] === true,
        'The limit of one item does not gate a draft that points at another item.');

    // A package member is the same item, so the same limit applies to it.
    $package = $preview->previewPackage(
        ['code' => 'PKG-HIGH', 'name' => 'Too high'],
        [['product_id' => null, 'group' => 0, 'index' => 15, 'level' => 10, 'quantity' => 1]]
    );
    $check($package['valid'] === false,
        'A package member above the level limit of its item is not a valid package.');
    $check(in_array('The catalog item level limit was exceeded.', $package['errors'], true),
        'The package preview says the member is above the level the item catalogue allows.');

    $referenced = $preview->previewPackage(
        ['code' => 'PKG-REF', 'name' => 'A reference'],
        [['product_id' => 1, 'quantity' => 1]]
    );
    $check($referenced['valid'] === false,
        'A package member that points at a product above the limit is not a valid package.');

    // ---------------------------------------------------- the delivery path

    $settings = Settings::validate(Settings::defaults());
    $preset = Presets::defaults($settings['profile']);
    $adapter = new CommerceCoreSyntheticAdapter(
        $connection,
        MappingValidator::validate(array_replace($preset, $settings))
    );
    $codec = new Hex10ByteCodec();
    $warehouses = new MultiWarehouseService($connection, $adapter, $codec, $items, 'dbo');
    $rewards = new ItemRewardService($connection, $adapter, $codec, $items, $warehouses, $catalog);

    $before = count($connection->statements);
    $throws(static function () use ($rewards): void {
        $rewards->deliver('Owner', 'product', 1, [], 'webshop');
    }, 'A product above the level limit of its item is refused on delivery.', \DomainException::class);
    $writes = array_filter(
        array_slice($connection->statements, $before),
        static function (string $statement): bool {
            return (bool)preg_match('/^\s*(UPDATE|INSERT|DELETE)\b/i', $statement);
        }
    );
    $check($writes === [], 'A refused delivery writes nothing and allocates no serial.');

    // The delivery refuses it for the same reason the preview gives, so the
    // operator and the buyer are told the same thing.
    $message = '';
    try {
        $rewards->deliver('Owner', 'product', 1, [], 'webshop');
    } catch (\DomainException $error) {
        $message = $error->getMessage();
    }
    $check($message === 'The catalog item level limit was exceeded.',
        'The delivery refuses the draft with the same reason the preview gives.');

    // ------------------------------------------------------- the rule itself

    $check(ItemFields::socketBytes('1,2') === [1, 2, 255, 255, 255],
        'A catalogue socket list is read as the five bytes the codec speaks.');
    $check(ItemFields::socketBytes('') === [],
        'A product without sockets carries no socket bytes.');
    $check(count(ItemFields::socketBytes('1,2,3,4,5,6')) === 5,
        'A socket list longer than the format carries is cut to five bytes.');

    $withSockets = $preview->previewProduct([
        'sku' => 'DRAFT-SOCKETS', 'title' => 'With sockets', 'item_group' => 0, 'item_index' => 15,
        'item_level' => 0, 'item_sockets' => '1,2',
    ]);
    $check(in_array('2 sockets', $withSockets['options'], true),
        'The preview reads the socket list of a product the way the codec does.');

    $definition = $items->definition(0, 15);
    $allowed = ItemValidator::validateProductItem(
        ['group' => 0, 'index' => 15, 'level' => 9, 'durability' => 0, 'serial' => '0',
            'skill' => false, 'luck' => false, 'additional' => 0, 'excellent' => 0, 'ancient' => 0,
            'harmony' => 0, 'option380' => false, 'sockets' => []],
        $capabilities,
        $definition
    );
    $check((int)$allowed['level'] === 9, 'An item at the level limit of its catalogue entry is accepted.');

    $throws(static function () use ($capabilities, $definition): void {
        ItemValidator::validateProductItem(
            ['group' => 0, 'index' => 15, 'level' => 10, 'durability' => 0, 'serial' => '0',
                'skill' => false, 'luck' => false, 'additional' => 0, 'excellent' => 0, 'ancient' => 0,
                'harmony' => 0, 'option380' => false, 'sockets' => []],
            $capabilities,
            $definition
        );
    }, 'An item above the level limit of its catalogue entry is refused.', \DomainException::class);

    // A product states the durability it wants, so the durability limit of
    // the catalogue entry does not gate it. A native durability belongs to
    // an item that already exists.
    $withDurability = ItemValidator::validateProductItem(
        ['group' => 0, 'index' => 15, 'level' => 0, 'durability' => 200, 'serial' => '0',
            'skill' => false, 'luck' => false, 'additional' => 0, 'excellent' => 0, 'ancient' => 0,
            'harmony' => 0, 'option380' => false, 'sockets' => []],
        $capabilities,
        array_replace($definition, ['max_durability' => 100])
    );
    $check((int)$withDurability['durability'] === 200,
        'The durability limit of the catalogue entry does not gate a product item.');
};
