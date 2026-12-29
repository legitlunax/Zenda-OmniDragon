<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Admin\GlobalCatalogWorkspace;
use ZendaMod\CommerceCore\Adapters\Presets;
use ZendaMod\CommerceCore\Domain\Catalog\CatalogDraftPreview;
use ZendaMod\CommerceCore\Domain\Catalog\GlobalItemCatalog;
use ZendaMod\CommerceCore\Domain\Items\ItemCatalogService;
use ZendaMod\CommerceCore\Domain\Items\ItemTooltipService;

require_once dirname(__DIR__, 3) . '/dev/tests/Support/CommerceCoreSyntheticApi.php';

/**
 * The global catalogue administration: what a product save stores, what a
 * draft preview reports, and what a package member means.
 *
 * Everything runs over synthetic collaborators. No installed bootstrap, no
 * SQL, no HTTP and no writes outside the in-memory catalogue.
 */
return static function (callable $check, callable $throws): void {
    $namedItems = new ItemCatalogService(new class {
        public function item(int $group, int $index): ?array
        {
            return $group === 0 && $index === 15
                ? ['name' => 'Imported Blade', 'item_group' => 0, 'item_index' => 15, 'width' => 1, 'height' => 3]
                : null;
        }
    });
    $namesConnection = new CommerceCoreSyntheticConnection();
    $namesConnection->catalogInstalled = true;
    $namesCatalog = new GlobalItemCatalog($namesConnection, 'dbo', $namedItems);
    foreach (['omitted' => null, 'empty' => '', 'whitespace' => '   '] as $case => $title) {
        $input = ['sku' => 'NAME-' . $case, 'item_group' => 0, 'item_index' => 15];
        if ($title !== null) $input['title'] = $title;
        $namedId = $namesCatalog->saveProduct($input);
        $check($namesCatalog->product($namedId)['title'] === 'Imported Blade',
            'A new product with an ' . $case . ' title saves the active imported item name.');
    }
    $overrideId = $namesCatalog->saveProduct(['sku' => 'NAME-OVERRIDE', 'title' => 'Custom Blade', 'item_group' => 0, 'item_index' => 15]);
    $check($namesCatalog->product($overrideId)['title'] === 'Custom Blade', 'An explicit product title overrides the imported item name.');
    $namesPreview = new CatalogDraftPreview($namesCatalog, new ItemTooltipService($namedItems), $namedItems, Presets::defaults('kayito97k')['capabilities']);
    $defaultPreview = $namesPreview->previewProduct(['sku' => 'NAME-PREVIEW', 'title' => '', 'item_group' => 0, 'item_index' => 15]);
    $check($defaultPreview['valid'] === true && $defaultPreview['title'] === 'Imported Blade', 'A blank-title draft previews the same default title that will be saved.');
    $throws(static function () use ($namesCatalog): void {
        $namesCatalog->saveProduct(['sku' => 'NAME-MISSING', 'item_group' => 0, 'item_index' => 16]);
    }, 'A missing imported item name requires a custom title instead of persisting a generic placeholder.');
    $throws(static function () use ($namesCatalog): void {
        $namesCatalog->normaliseProduct(['sku' => 'NAME-INVALID', 'title' => [], 'item_group' => 0, 'item_index' => 15]);
    }, 'A malformed title is still rejected rather than silently defaulted.');

    $emptyCatalog = new class {
        public function versions(): array { return []; }
        public function items(int $versionId, int $limit = 100): array { return []; }
        public function active(): ?array { return null; }
        public function item(int $group, int $index): ?array { return null; }
    };

    $connection = new CommerceCoreSyntheticConnection();
    $connection->catalogInstalled = true;
    $connection->seedCatalog(
        [
            [
                'id' => 1, 'sku' => 'BLADE-01', 'title' => 'Seeded blade', 'description' => 'A seeded product.',
                'item_group' => 0, 'item_index' => 15, 'item_level' => 11, 'item_additional' => 3,
                'item_skill' => 1, 'item_luck' => 0, 'item_excellent' => 5, 'item_ancient' => 0,
                'item_harmony' => 0, 'item_option380' => 0, 'item_sockets' => '', 'item_durability' => null,
                'class_mask' => 0, 'min_level' => 10, 'max_level' => 15, 'is_stackable' => 0, 'image_key' => null,
                'allow_skill' => 1, 'allow_luck' => 1, 'allow_ancient' => 0, 'allow_harmony' => 0,
                'allow_option380' => 0, 'max_sockets' => 2, 'is_enabled' => 1,
                'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
            ],
            [
                'id' => 2, 'sku' => 'SHIELD-01', 'title' => 'Withdrawn shield', 'description' => null,
                'item_group' => 6, 'item_index' => 3, 'item_level' => 0, 'item_additional' => 0,
                'item_skill' => 0, 'item_luck' => 0, 'item_excellent' => 0, 'item_ancient' => 0,
                'item_harmony' => 0, 'item_option380' => 0, 'item_sockets' => '', 'item_durability' => null,
                'class_mask' => 0, 'min_level' => 0, 'max_level' => 15, 'is_stackable' => 0, 'image_key' => null,
                'allow_skill' => 0, 'allow_luck' => 0, 'allow_ancient' => 0, 'allow_harmony' => 0,
                'allow_option380' => 0, 'max_sockets' => 0, 'is_enabled' => 0,
                'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
            ],
        ],
        [],
        [],
        []
    );

    $catalog = new GlobalItemCatalog($connection, 'dbo');
    $capabilities = Presets::defaults('kayito97k')['capabilities'];
    $items = new ItemCatalogService($emptyCatalog);
    $tooltips = new ItemTooltipService($items);
    $preview = new CatalogDraftPreview($catalog, $tooltips, $items, $capabilities);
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
    $copyView = $workspace->view('products', ['copy' => '1']);
    $copyDraft = $copyView['draft'];
    $check($copyView['copy_source'] === 1 && $copyDraft['id'] === '' && $copyView['edit'] === null,
        'Loading a copy creates a new draft with no stored identity.');
    $check($copyDraft['item_index'] === 15 && $copyDraft['item_level'] === 11 && $copyDraft['allow_skill'] === true,
        'A copy retains the item configuration and customization limits.');
    $check($copyDraft['title'] === '' && $copyDraft['image_key'] === '' && $copyDraft['sku'] !== 'BLADE-01'
        && strlen($copyDraft['sku']) <= 64, 'A copy resets item-specific naming and artwork and generates a bounded new SKU.');
    $check(count($connection->catalogProducts) === 2 && $catalog->product(1)['title'] === 'Seeded blade',
        'Loading a copy writes nothing and leaves its original unchanged.');
    $copyRetry = $workspace->view('products', ['copy' => '1'], ['catalog_action' => 'save_product', 'id' => '', 'sku' => 'RETRY', 'title' => 'Kept draft', 'item_index' => '16']);
    $check($copyRetry['draft']['sku'] === 'RETRY' && $copyRetry['draft']['item_index'] === '16',
        'A refused save retains the edited copy instead of reloading its original.');
    $check($workspace->view('products', ['copy' => '999'])['draft'] === null, 'A missing copy source does not become an existing-product edit.');
    // Save on a separate fixture so pagination assertions below retain their baseline.
    $copyConnection = new CommerceCoreSyntheticConnection();
    $copyConnection->catalogInstalled = true;
    $copyConnection->seedCatalog([$connection->catalogProducts[0]], [], [], []);
    $copyApi = commerceCoreSyntheticApi([], $copyConnection);
    $copyWorkspace = new GlobalCatalogWorkspace($core, static function () use ($copyApi) { return $copyApi; });
    $copyInput = $copyDraft;
    $copyInput['catalog_action'] = 'save_product';
    $copyInput['item_index'] = 16;
    $copyInput['title'] = 'Next Blade';
    $copyResult = $copyWorkspace->dispatch($copyInput, 'Owner', '127.0.0.1');
    $newCopyId = (int)$copyResult['result']['edit'];
    $check($newCopyId !== 1 && count($copyConnection->catalogProducts) === 2,
        'Saving a copied draft inserts a separate product rather than updating its original.');
    $check($copyApi->catalog()->product($newCopyId)['item_index'] === 16
        && $copyApi->catalog()->product(1)['item_index'] === 15,
        'Changing a copied item index never changes the original item.');

    // ------------------------------------------------------- a product save

    $id = $catalog->saveProduct([
        'sku' => 'ROUND-TRIP', 'title' => 'Round trip', 'description' => 'Every field.',
        'item_group' => 2, 'item_index' => 7, 'item_level' => 9, 'item_additional' => 4,
        'item_skill' => true, 'item_luck' => true, 'item_excellent' => 6, 'item_ancient' => 5,
        'item_harmony' => 0, 'item_option380' => true, 'item_sockets' => '1,2', 'item_durability' => 200,
        'class_mask' => 3, 'min_level' => 12, 'max_level' => 15, 'is_stackable' => true, 'image_key' => 'blade.png',
        'allow_skill' => true, 'allow_luck' => true, 'allow_ancient' => true, 'allow_harmony' => true,
        'allow_option380' => true, 'max_sockets' => 3, 'is_enabled' => true,
    ]);
    $stored = $catalog->product($id);
    $check(is_array($stored), 'A saved product can be read back.');
    $check((string)$stored['sku'] === 'ROUND-TRIP' && (string)$stored['title'] === 'Round trip'
        && (string)$stored['description'] === 'Every field.', 'A product keeps its identity when it is stored.');
    $check((int)$stored['item_group'] === 2 && (int)$stored['item_index'] === 7 && (int)$stored['item_level'] === 9
        && (int)$stored['item_additional'] === 4, 'A product keeps the item it points at.');
    $check($stored['item_skill'] === true && $stored['item_luck'] === true && (int)$stored['item_excellent'] === 6
        && (int)$stored['item_ancient'] === 5 && $stored['item_option380'] === true,
        'A product keeps the fixed options it carries.');
    $check((string)$stored['item_sockets'] === '1,2' && (int)$stored['item_durability'] === 200,
        'A product keeps its sockets and its durability.');
    $check((int)$stored['class_mask'] === 3 && (int)$stored['min_level'] === 12 && (int)$stored['max_level'] === 15,
        'A product keeps the character bounds it applies.');
    $check($stored['is_stackable'] === true && (string)$stored['image_key'] === 'blade.png',
        'A product keeps the stack and image fields it stores.');
    $check($stored['allow_skill'] === true && $stored['allow_luck'] === true && $stored['allow_ancient'] === true
        && $stored['allow_harmony'] === true && $stored['allow_option380'] === true && (int)$stored['max_sockets'] === 3,
        'A product keeps the customisation it allows.');
    $check($stored['is_enabled'] === true, 'A new product is available unless it is switched off.');

    // An update that changes one field keeps the others.
    $catalog->saveProduct(['sku' => 'ROUND-TRIP', 'title' => 'Round trip two', 'description' => 'Every field.',
        'item_group' => 2, 'item_index' => 7, 'item_level' => 9, 'item_additional' => 4,
        'item_skill' => true, 'item_luck' => true, 'item_excellent' => 6, 'item_ancient' => 5,
        'item_harmony' => 0, 'item_option380' => true, 'item_sockets' => '1,2', 'item_durability' => 200,
        'class_mask' => 3, 'min_level' => 12, 'max_level' => 15, 'is_stackable' => true, 'image_key' => 'blade.png',
        'allow_skill' => true, 'allow_luck' => true, 'allow_ancient' => true, 'allow_harmony' => true,
        'allow_option380' => true, 'max_sockets' => 3, 'is_enabled' => true], $id);
    $updated = $catalog->product($id);
    $check((string)$updated['title'] === 'Round trip two' && (int)$updated['max_sockets'] === 3
        && (string)$updated['image_key'] === 'blade.png', 'An edit changes what it changes and keeps the rest.');

    // ------------------------------------------------------------ the pages

    $page = $catalog->productPage(['search' => 'Round'], 1, 20);
    $check($page['total'] === 1 && count($page['items']) === 1, 'A filtered page reports the rows the filter matched.');
    $bounded = $catalog->productPage([], 1, 2);
    $check($bounded['total'] === 3 && count($bounded['items']) === 2 && $bounded['pages'] === 2,
        'A bounded page reports the whole result, so one page is never presented as the whole catalogue.');
    $second = $catalog->productPage([], 2, 2);
    $check(count($second['items']) === 1, 'The second page of a bounded result holds what is left.');
    $disabled = $catalog->productPage(['enabled' => false], 1, 20);
    $check($disabled['total'] === 1 && (int)$disabled['items'][0]['id'] === 2,
        'The status filter selects the products the operator asked for.');
    $grouped = $catalog->productPage(['group' => 6], 1, 20);
    $check($grouped['total'] === 1 && (string)$grouped['items'][0]['sku'] === 'SHIELD-01',
        'The item group filter selects the products of that group.');
    $check($catalog->productGroups() === [0, 2, 6], 'The editor is offered the groups that actually hold a product.');

    // -------------------------------------------------------- the preview

    $draft = $preview->previewProduct([
        'sku' => 'PREVIEW-1', 'title' => 'Preview blade', 'item_group' => 0, 'item_index' => 15,
        'item_level' => 5, 'item_skill' => '1', 'item_luck' => '0', 'item_excellent' => 3,
    ]);
    $check($draft['valid'] === true, 'A draft the catalogue would accept previews as valid.');
    $check(in_array('Level +5', $draft['options'], true) && in_array('Skill', $draft['options'], true)
        && in_array('Excellent 3', $draft['options'], true), 'The preview lists the options the draft carries.');
    $check(strpos((string)$draft['name'], '+5') !== false, 'The preview names the item with the level it carries.');
    $check(strpos((string)$draft['tooltip_html'], 'mu-item-tooltip') !== false,
        'The preview renders the item through the tooltip service the player sees.');
    $check(stripos($draft['tooltip_html'], '<img') === false,
        'The product tooltip does not duplicate the dedicated preview image.');
    $check((string)$draft['group_index'] === '(0, 15)', 'The preview names the item the draft points at.');
    $check(is_bool($draft['image_missing']), 'The preview says whether the item has artwork of its own.');

    $unsupported = $preview->previewProduct([
        'sku' => 'PREVIEW-2', 'title' => 'Ancient blade', 'item_group' => 0, 'item_index' => 15,
        'item_ancient' => '5',
    ]);
    $check($unsupported['valid'] === false, 'A draft that uses an option this emulator does not carry is refused.');
    $check(in_array('The selected emulator does not support this item option.', $unsupported['errors'], true),
        'The preview says which option the deployment does not have.');

    $broken = $preview->previewProduct(['sku' => '', 'title' => '']);
    $check($broken['valid'] === false && $broken['errors'] !== [],
        'A draft that is not yet a definition says what is missing instead of failing.');

    // ------------------------------------------------------ package members

    $package = $preview->previewPackage(['code' => 'PACK-1', 'name' => 'Three members'], [
        ['product_id' => null, 'group' => 0, 'index' => 0, 'level' => 0, 'quantity' => 2],
        ['product_id' => null, 'group' => 0, 'index' => 1, 'level' => 0, 'quantity' => 3],
        ['product_id' => null, 'group' => 0, 'index' => 2, 'level' => 0, 'quantity' => 1],
    ]);
    $check($package['member_count'] === 3 && $package['total_quantity'] === 6,
        'Three members of two, three and one are three members and six delivered items.');
    $check((string)$package['summary'] === '3 members, 6 items', 'The preview says both numbers in one line.');
    $check(strpos((string)$package['fit_note'], 'not a warehouse fit guarantee') !== false,
        'The preview does not claim that the arrangement fits a warehouse.');

    $referenced = $preview->previewPackage(['code' => 'PACK-2', 'name' => 'A reference'], [
        ['product_id' => 1, 'quantity' => 1],
    ]);
    $check($referenced['valid'] === true && $referenced['member_count'] === 1, 'A package of one reference previews.');
    $check((string)($referenced['members'][0]['source'] ?? '') === 'product',
        'A member that points at a product stays a reference in the preview.');
    $check(strpos((string)($referenced['members'][0]['label'] ?? ''), 'BLADE-01') !== false,
        'The reference resolves to the product it points at.');
    $check(strpos((string)($referenced['members'][0]['name'] ?? ''), '+11') !== false,
        'A reference shows the options of the product it points at.');

    $withdrawn = $preview->previewPackage(['code' => 'PACK-3', 'name' => 'A withdrawn reference'], [
        ['product_id' => 2, 'quantity' => 1],
    ]);
    $check(in_array('The referenced product is disabled.', $withdrawn['warnings'], true),
        'A reference to a disabled product is visible in the preview.');

    $missing = $preview->previewPackage(['code' => 'PACK-4', 'name' => 'A missing reference'], [
        ['product_id' => 999, 'quantity' => 1],
    ]);
    $check($missing['valid'] === false, 'A reference to a product that no longer exists is refused.');
    $check(in_array('The referenced product no longer exists.', $missing['errors'], true),
        'The preview says which reference cannot be resolved.');

    $empty = $preview->previewPackage(['code' => 'PACK-5', 'name' => 'Nothing'], []);
    $check($empty['valid'] === false && in_array('A package needs at least one item.', $empty['errors'], true),
        'An empty package is refused by the preview as well as by the save.');

    // ------------------------------------------------- the workspace forms

    $posted = [
        'catalog_action' => 'save_product', 'id' => '',
        'sku' => 'FORM-1', 'title' => 'From the form', 'description' => 'A draft.',
        'item_group' => '1', 'item_index' => '3', 'item_level' => '7', 'item_additional' => '2',
        'item_skill' => '1', 'item_luck' => '1', 'item_excellent' => '2', 'item_ancient' => '0',
        'item_harmony' => '0', 'item_option380' => '0', 'item_sockets' => '', 'item_durability' => '',
        'class_mask' => '0', 'min_level' => '5', 'max_level' => '15', 'is_stackable' => '0', 'image_key' => '',
        'allow_skill' => '1', 'allow_luck' => '1', 'allow_ancient' => '0', 'allow_harmony' => '0',
        'allow_option380' => '0', 'max_sockets' => '0', 'is_enabled' => '1',
    ];
    $saved = $workspace->dispatch($posted, 'Owner', '127.0.0.1');
    $savedId = (int)($saved['result']['edit'] ?? 0);
    $form = $catalog->product($savedId);
    $check($savedId > 0 && is_array($form), 'The product form saves the product it was given.');
    $check((string)$form['sku'] === 'FORM-1' && (int)$form['item_level'] === 7 && (int)$form['min_level'] === 5,
        'The form stores the item and the bounds the operator entered.');
    $check($form['item_skill'] === true && $form['allow_skill'] === true && $form['is_enabled'] === true,
        'The form stores the options and the allowances as explicit values.');

    // The form posts the allowed excellent options one by one, and the
    // catalogue stores the mask they make.
    $postedExc = array_replace($posted, [
        'sku' => 'FORM-EXC', 'id' => '', 'min_exc_options' => '1', 'max_exc_options' => '3',
        'allowed_exc_bits' => ['0', '4', '16'],
    ]);
    $savedExc = $workspace->dispatch($postedExc, 'Owner', '127.0.0.1');
    $excId = (int)($savedExc['result']['edit'] ?? 0);
    $formExc = $catalog->product($excId);
    $check($excId > 0 && (int)$formExc['allowed_exc_mask'] === 20,
        'The form assembles the allowed excellent options into the mask the catalogue stores.');
    $check((int)$formExc['min_exc_options'] === 1 && (int)$formExc['max_exc_options'] === 3,
        'The form stores the excellent options bounds it was given.');

    $workspace->dispatch(['catalog_action' => 'product_status', 'product_id' => (string)$savedId, 'enabled' => '0'], 'Owner', '127.0.0.1');
    $check($catalog->product($savedId)['is_enabled'] === false, 'A product can be withdrawn from the catalogue.');
    $workspace->dispatch(['catalog_action' => 'product_status', 'product_id' => (string)$savedId, 'enabled' => '1'], 'Owner', '127.0.0.1');
    $check($catalog->product($savedId)['is_enabled'] === true, 'A withdrawn product can be offered again.');

    $packagePost = [
        'catalog_action' => 'save_package', 'id' => '',
        'code' => 'PKG-1', 'name' => 'Starter pack', 'description' => '', 'is_enabled' => '1',
        'members' => [
            '0' => ['source' => 'product', 'product_id' => '1', 'quantity' => '2', 'group' => '0', 'index' => '0', 'level' => '0', 'include' => '1'],
            '1' => ['source' => 'custom', 'product_id' => '0', 'quantity' => '3', 'group' => '0', 'index' => '1', 'level' => '4', 'include' => '1'],
        ],
    ];
    $packageResult = $workspace->dispatch($packagePost, 'Owner', '127.0.0.1');
    $packageId = (int)($packageResult['result']['edit'] ?? 0);
    $savedPackage = $catalog->package($packageId);
    $check($packageId > 0 && (int)$savedPackage['item_count'] === 2, 'A package holds the members it was given.');
    $check((int)$savedPackage['total_quantity'] === 5, 'A package reports the items it delivers as well as the rows it has.');
    $check((int)$savedPackage['items'][0]['product_id'] === 1 && (int)$savedPackage['items'][0]['quantity'] === 2,
        'A member that points at a product keeps pointing at it.');
    $check((int)$savedPackage['items'][0]['level'] === 11,
        'A reference resolves to the options of the product it points at.');
    $check($savedPackage['items'][1]['product_id'] === null && (int)$savedPackage['items'][1]['level'] === 4,
        'A member with an item of its own keeps its own options.');

    $reordered = $workspace->dispatch(array_replace($packagePost, [
        'id' => (string)$packageId,
        'member_action' => 'up:1',
    ]), 'Owner', '127.0.0.1');
    $moved = $catalog->package($packageId);
    $check($moved['items'][0]['product_id'] === null && (int)$moved['items'][1]['product_id'] === 1,
        'A member can be moved up before the package is saved.');
    $check((int)$moved['item_count'] === 2, 'Moving a member does not change how many members the package has.');

    $throws(static function () use ($workspace, $packageId, $packagePost): void {
        $workspace->dispatch(array_replace($packagePost, ['id' => (string)$packageId, 'members' => []]), 'Owner', '127.0.0.1');
    }, 'An empty package is refused.', \ZendaMod\CommerceCore\Api\CommerceCoreException::class);
    $check((int)$catalog->package($packageId)['item_count'] === 2,
        'A refused package save leaves the previous members in place.');

    $throws(static function () use ($workspace, $packageId, $packagePost): void {
        $members = $packagePost['members'];
        $members['1']['quantity'] = '0';
        $workspace->dispatch(array_replace($packagePost, ['id' => (string)$packageId, 'members' => $members]), 'Owner', '127.0.0.1');
    }, 'A member quantity of zero is refused.', \ZendaMod\CommerceCore\Api\CommerceCoreException::class);
    $check((int)$catalog->package($packageId)['item_count'] === 2,
        'A refused quantity leaves the saved package untouched.');

    $throws(static function () use ($workspace, $packageId, $packagePost): void {
        $members = $packagePost['members'];
        $members['0']['product_id'] = '999';
        $workspace->dispatch(array_replace($packagePost, ['id' => (string)$packageId, 'members' => $members]), 'Owner', '127.0.0.1');
    }, 'A member that points at a product that no longer exists is refused.', \ZendaMod\CommerceCore\Api\CommerceCoreException::class);

    $withoutTheSecond = $packagePost['members'];
    $withoutTheSecond['1']['include'] = '0';
    $workspace->dispatch(array_replace($packagePost, ['id' => (string)$packageId, 'members' => $withoutTheSecond]), 'Owner', '127.0.0.1');
    $check((int)$catalog->package($packageId)['item_count'] === 1,
        'A row the operator did not include is not a member of the package.');

    $draftView = $workspace->view('products', [], ['catalog_action' => 'save_product', 'sku' => 'KEPT', 'title' => 'Kept draft']);
    $check(is_array($draftView['draft']) && (string)$draftView['draft']['sku'] === 'KEPT',
        'A refused save hands the operator back what they typed.');
    $check($draftView['edit'] === null, 'A draft is never mistaken for a stored product.');
    $check($workspace->view('products')['draft'] === null, 'A page that was not a refused save carries no draft.');

    $workspace->dispatch(['catalog_action' => 'save_listing', 'channel' => 'webshop', 'target_id' => 'product:1',
        'currency_code' => 'ZEN', 'price' => '500', 'is_enabled' => '1'], 'Owner', '127.0.0.1');
    $listings = $catalog->listings('webshop');
    $check(count($listings) === 1 && (int)$listings[0]['price'] === 500,
        'A channel lists a catalogue product at its own price.');
    $workspace->dispatch(['catalog_action' => 'listing_status', 'listing_id' => (string)$listings[0]['id'], 'enabled' => '0'], 'Owner', '127.0.0.1');
    $check($catalog->listings('webshop')[0]['is_enabled'] === false, 'A listing can be withdrawn.');
    $check($catalog->listings('webshop')[0]['sellable'] === false,
        'A withdrawn listing is not sellable, even though the definition it points at is still available.');

    // ------------------------------------------------------ the preview door

    $before = count($connection->statements);
    $throughGateway = $api->catalog()->previewDraft([
        'kind' => 'product', 'sku' => 'LIVE', 'title' => 'Live draft',
        'item_group' => 0, 'item_index' => 15, 'item_level' => 2,
    ]);
    $check(is_array($throughGateway) && (string)$throughGateway['kind'] === 'product',
        'The preview answers through the catalogue gateway.');
    $writes = array_filter(
        array_slice($connection->statements, $before),
        static function (string $statement): bool {
            return (bool)preg_match('/^\s*(UPDATE|INSERT|DELETE)\b/i', $statement);
        }
    );
    $check($writes === [], 'A preview writes nothing, allocates no serial and delivers nothing.');
};

