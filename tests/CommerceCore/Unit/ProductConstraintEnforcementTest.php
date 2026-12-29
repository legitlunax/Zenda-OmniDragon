<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Adapters\MappingValidator;
use ZendaMod\CommerceCore\Adapters\Presets;
use ZendaMod\CommerceCore\Config\Settings;
use ZendaMod\CommerceCore\Domain\Catalog\GlobalItemCatalog;
use ZendaMod\CommerceCore\Domain\Items\ItemCatalogService;
use ZendaMod\CommerceCore\Domain\Items\ItemCompatibilityValidator;
use ZendaMod\CommerceCore\Domain\Items\ItemTooltipService;
use ZendaMod\CommerceCore\Domain\Webshop\WebshopCatalogService;
use ZendaMod\CommerceCore\Domain\Webshop\WebshopListings;
use ZendaMod\CommerceCore\Persistence\CatalogRepository;

require_once dirname(__DIR__, 3) . '/dev/tests/Support/CommerceCoreSyntheticApi.php';

/**
 * The constraint a global product states is the constraint a buyer meets.
 *
 * A product stores an item level window and an excellent options allowance.
 * This suite proves that those stored numbers are not merely kept: they
 * cross the channel boundary, reach the limits the shop page offers, and
 * refuse a purchase that does not respect them.
 *
 * The projection row is not written by hand. It is rebuilt from the stored
 * product using the column names the *production* projection itself names,
 * so a projection that stopped carrying a column produces a row without it
 * and the check below fails. The source of the projection is asserted as
 * well, so the row and the statement cannot drift apart.
 *
 * Everything runs over a synthetic connection: no installed bootstrap, no
 * SQL, no HTTP, no purchase and no delivery.
 */
return static function (callable $check, callable $throws): void {
    $connection = new CommerceCoreSyntheticConnection();
    $connection->catalogInstalled = true;
    $connection->seedCatalog([], [], [], []);

    $deployment = Settings::validate(Settings::defaults());
    $preset = Presets::defaults($deployment['profile']);
    $adapter = new CommerceCoreSyntheticAdapter($connection, MappingValidator::validate(array_replace($preset, $deployment)));

    // The item format under test carries the +15 ceiling the catalogue
    // states, so a level refusal below is the product own window and never
    // the width of the item format.
    $validatorSettings = ['item_bytes' => 16, 'capabilities' => ['max_item_level' => 15]];

    $catalog = new GlobalItemCatalog($connection, 'dbo');
    $itemCatalog = new ItemCatalogService(new CatalogRepository($connection, 'dbo'));
    $tooltip = new ItemTooltipService($itemCatalog);
    $shopCatalog = new WebshopCatalogService($connection, $adapter, $itemCatalog, $tooltip, 'dbo');
    $listings = new WebshopListings($connection, 'dbo');
    $validator = new ItemCompatibilityValidator($itemCatalog, $validatorSettings);

    $product = static function (array $overrides = []): array {
        return array_replace([
            'sku' => 'ENFORCE-1', 'title' => 'Constrained offer', 'description' => 'Limits.',
            'item_group' => 0, 'item_index' => 15, 'item_level' => 0, 'item_additional' => 0,
            'item_skill' => false, 'item_luck' => false, 'item_excellent' => 0, 'item_ancient' => 0,
            'item_harmony' => 0, 'item_option380' => false, 'item_sockets' => '', 'item_durability' => null,
            'class_mask' => 0, 'is_stackable' => false, 'image_key' => null,
            'allow_skill' => false, 'allow_luck' => false, 'allow_ancient' => false, 'allow_harmony' => false,
            'allow_option380' => false, 'max_sockets' => 0, 'max_additional' => 7, 'is_enabled' => true,
        ], $overrides);
    };

    // --------------------------------------------------------------------
    // 1. The constraint is stored, not merely rendered.
    // --------------------------------------------------------------------

    $id = $catalog->saveProduct($product([
        'sku' => 'ENFORCE-1', 'min_level' => 2, 'max_level' => 8,
        'min_exc_options' => 2, 'max_exc_options' => 2, 'allowed_exc_mask' => 20,
    ]));
    $stored = $catalog->product($id);
    $check($stored !== null, 'A product with constraints can be read back.');
    $check((int)$stored['min_level'] === 2 && (int)$stored['max_level'] === 8,
        'The stored item level window is the one the product was given.');
    $check((int)$stored['min_exc_options'] === 2 && (int)$stored['max_exc_options'] === 2
        && (int)$stored['allowed_exc_mask'] === 20,
        'The stored excellent options allowance is the one the product was given.');

    // --------------------------------------------------------------------
    // 2. The constraint crosses the channel boundary.
    // --------------------------------------------------------------------

    $source = $listings->source('product');
    foreach (['min_level', 'max_level', 'min_exc_options', 'max_exc_options', 'allowed_exc_mask'] as $column) {
        $check(strpos($source, 'p.' . $column) !== false,
            'The Webshop projection carries p.' . $column . ' across the channel boundary.');
    }
    $check(strpos($source, 'ZendaWeb_webshop_items') === false,
        'The projection reads the global product, not a retired legacy table.');

    // The projected row, rebuilt from the columns the projection names.
    preg_match_all('/\bp\.([a-z0-9_]+)\b/i', $source, $named);
    $projected = [];
    foreach (array_unique($named[1]) as $column) $projected[$column] = $stored[$column] ?? null;
    $projected += [
        'id' => $id, 'target_id' => $id, 'category_id' => 1, 'currency_code' => 'WCOINC',
        'stock_limit' => null, 'sold_count' => 0, 'popularity' => 0, 'is_featured' => 0,
        'release_at' => null, 'created_at' => null, 'updated_at' => null,
        'listing_class_mask' => 0, 'pricing_rules' => '{}', 'base_price' => 100, 'tier' => 1,
        'is_enabled' => 1, 'title' => (string)$stored['title'],
        'default_durability' => $stored['item_durability'] ?? null,
    ];

    // --------------------------------------------------------------------
    // 3. The projected row becomes the limits the buyer is offered.
    // --------------------------------------------------------------------

    $formatted = $shopCatalog->formatCatalogRow($projected, ['WCOINC' => ['code' => 'WCOINC', 'name' => 'Coins']]);
    $check((int)$formatted['limits']['min_level'] === 2 && (int)$formatted['limits']['max_level'] === 8,
        'The shop page offers the product own item level window, not a default.');
    $check((int)$formatted['limits']['min_exc_options'] === 2
        && (int)$formatted['limits']['max_exc_options'] === 2
        && (int)$formatted['limits']['allowed_exc_mask'] === 20,
        'The shop page offers the product own excellent options allowance, not a default.');

    // --------------------------------------------------------------------
    // 4. The limits refuse a purchase that breaks them.
    // --------------------------------------------------------------------

    $rule = $projected;
    $rule['item_group'] = (int)$stored['item_group'];
    $rule['item_index'] = (int)$stored['item_index'];

    $compliant = $validator->validate(['group' => 0, 'index' => 15, 'level' => 5, 'excellent' => 20], $rule);
    $check($compliant['valid'] === true,
        'A purchase inside the level window and the excellent allowance is accepted.');

    $tooHigh = $validator->validate(['group' => 0, 'index' => 15, 'level' => 12, 'excellent' => 20], $rule);
    $check($tooHigh['valid'] === false
        && in_array('Item level (+12) must be between +2 and +8.', $tooHigh['errors'], true),
        'A purchase above the product item level window is refused and says why.');

    $tooLow = $validator->validate(['group' => 0, 'index' => 15, 'level' => 1, 'excellent' => 20], $rule);
    $check($tooLow['valid'] === false
        && in_array('Item level (+1) must be between +2 and +8.', $tooLow['errors'], true),
        'A purchase below the product item level window is refused and says why.');

    $noExcellent = $validator->validate(['group' => 0, 'index' => 15, 'level' => 5, 'excellent' => 0], $rule);
    $check($noExcellent['valid'] === false
        && in_array('At least 2 Excellent option(s) must be selected.', $noExcellent['errors'], true),
        'A purchase that skips the required excellent options is refused and says why.');

    $forbiddenExcellent = $validator->validate(['group' => 0, 'index' => 15, 'level' => 5, 'excellent' => 1], $rule);
    $check($forbiddenExcellent['valid'] === false
        && in_array('One or more selected Excellent options are disallowed for this item.', $forbiddenExcellent['errors'], true),
        'A purchase that selects an excellent option the product forbids is refused and says why.');

    $tooManyExcellent = $validator->validate(['group' => 0, 'index' => 15, 'level' => 5, 'excellent' => 21], $rule);
    $check($tooManyExcellent['valid'] === false
        && in_array('Maximum allowed Excellent options for this item is 2 (3 selected).', $tooManyExcellent['errors'], true),
        'A purchase that selects more excellent options than the product allows is refused and says why.');

    // --------------------------------------------------------------------
    // 5. A product without a constraint keeps the historic behaviour.
    // --------------------------------------------------------------------

    $openId = $catalog->saveProduct($product(['sku' => 'ENFORCE-OPEN', 'item_index' => 16]));
    $openStored = $catalog->product($openId);
    $openProjected = $projected;
    foreach (array_unique($named[1]) as $column) $openProjected[$column] = $openStored[$column] ?? null;
    $openProjected['item_group'] = (int)$openStored['item_group'];
    $openProjected['item_index'] = (int)$openStored['item_index'];
    $openRule = $openProjected;
    $openRule['item_group'] = (int)$openStored['item_group'];
    $openRule['item_index'] = (int)$openStored['item_index'];
    $open = $validator->validate(['group' => 0, 'index' => 16, 'level' => 15, 'excellent' => 63], $openRule);
    $check($open['valid'] === true,
        'A product without an excellent allowance accepts every excellent option.');

    // --------------------------------------------------------------------
    // 6. The one path that does not read the product constraint.
    //
    // The shared fulfilment path has no channel yet, and it reads the item
    // catalogue ceiling rather than the product own window. That is the
    // honest remainder, and it is recorded here so it cannot be forgotten.
    // --------------------------------------------------------------------

    $itemCeiling = $itemCatalog->definition(0, 15);
    $check((int)$itemCeiling['max_level'] === 15,
        'The item catalogue ceiling is +15, and it is not the product window.');
    $check((int)$stored['max_level'] === 8,
        'The product window is narrower than the item catalogue ceiling.');
};
