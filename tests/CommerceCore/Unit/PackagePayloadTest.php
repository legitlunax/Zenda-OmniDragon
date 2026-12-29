<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Admin\GlobalCatalogWorkspace;
use ZendaMod\CommerceCore\Adapters\Presets;
use ZendaMod\CommerceCore\Domain\Catalog\GlobalItemCatalog;
use ZendaMod\CommerceCore\Domain\Catalog\PackageMemberPayload;
use ZendaMod\CommerceCore\Domain\Items\ItemCatalogService;

require_once dirname(__DIR__, 3) . '/dev/tests/Support/CommerceCoreSyntheticApi.php';

/**
 * The package member form, and the limit PHP puts on how much of it arrives.
 *
 * A package may hold a hundred members and one member row posts eighteen
 * input variables, so a full package form asks PHP for more variables than
 * a default server reads. PHP drops the tail of a request body without a
 * word, so a form that lost members on the way in must be refused instead
 * of saving a package with fewer members than the operator wrote.
 *
 * Everything runs over synthetic collaborators. No installed bootstrap, no
 * SQL, no HTTP and no writes outside the in-memory catalogue.
 */
return static function (callable $check, callable $throws): void {
    // ------------------------------------------------------------ the rule

    $check(PackageMemberPayload::declaredCount([]) === null,
        'A form that does not declare a count is not judged by the count rule.');
    $check(PackageMemberPayload::declaredCount(['member_count' => '12']) === 12,
        'A form that declares a count says how many rows it carries.');
    $check(PackageMemberPayload::declaredCount(['member_count' => 12]) === 12,
        'A count that arrives as a number is read as a number.');
    $check(PackageMemberPayload::declaredCount(['member_count' => ' 7 ']) === 7,
        'A count that carries spaces is still a count.');

    $throws(static function (): void {
        PackageMemberPayload::declaredCount(['member_count' => 'many']);
    }, 'A count that is not a number is refused.', \DomainException::class);
    $throws(static function (): void {
        PackageMemberPayload::declaredCount(['member_count' => '-1']);
    }, 'A negative count is refused.', \DomainException::class);
    $throws(static function (): void {
        PackageMemberPayload::declaredCount(['member_count' => '1.5']);
    }, 'A count that is not a whole number is refused.', \DomainException::class);
    $throws(static function (): void {
        PackageMemberPayload::declaredCount(['member_count' => ['1']]);
    }, 'A count that is not a scalar is refused.', \DomainException::class);
    $throws(static function (): void {
        PackageMemberPayload::declaredCount(['member_count' => '99999']);
    }, 'A count beyond any form a server could carry is refused.', \DomainException::class);

    $check(PackageMemberPayload::isComplete(null, 0) === true,
        'A form that declared nothing is never judged incomplete.');
    $check(PackageMemberPayload::isComplete(4, 4) === true,
        'A form that declared exactly what it sent arrived whole.');
    $check(PackageMemberPayload::isComplete(4, 5) === true,
        'A form that sent more than it declared still arrived whole.');
    $check(PackageMemberPayload::isComplete(60, 58) === false,
        'A form that lost rows on the way in did not arrive whole.');

    $check(PackageMemberPayload::ceiling() <= PackageMemberPayload::MEMBER_LIMIT,
        'The ceiling of one save never exceeds the limit of a package.');
    $check(PackageMemberPayload::maxInputVars() === (int)ini_get('max_input_vars'),
        'The input limit is the one this server runs with.');
    $check(PackageMemberPayload::ceiling() <= PackageMemberPayload::maxInputVars(),
        'The ceiling of one save stays inside the number of variables the server reads.');
    $check(PackageMemberPayload::ceiling() === PackageMemberPayload::MEMBER_LIMIT
        || PackageMemberPayload::ceiling() === intdiv(
            max(0, PackageMemberPayload::maxInputVars() - PackageMemberPayload::FORM_FIELDS),
            PackageMemberPayload::FIELDS_PER_MEMBER
        ), 'The ceiling of one save follows from the limit the server reads.');

    $message = PackageMemberPayload::truncationMessage(60, 58);
    $check(strpos($message, '60') !== false && strpos($message, '58') !== false,
        'The refusal says how many members were declared and how many arrived.');
    $check(strpos($message, 'nothing was saved') !== false,
        'The refusal says that nothing was saved.');
    $check(strpos($message, 'max_input_vars') !== false,
        'The refusal names the setting that decides how much of a form arrives.');

    // ------------------------------------------------- the workspace refuses

    $connection = new CommerceCoreSyntheticConnection();
    $connection->catalogInstalled = true;
    $connection->seedCatalog(
        [
            [
                'id' => 1, 'sku' => 'BLADE-01', 'title' => 'Seeded blade', 'description' => null,
                'item_group' => 0, 'item_index' => 15, 'item_level' => 11, 'item_additional' => 3,
                'item_skill' => 1, 'item_luck' => 0, 'item_excellent' => 5, 'item_ancient' => 0,
                'item_harmony' => 0, 'item_option380' => 0, 'item_sockets' => '', 'item_durability' => null,
                'class_mask' => 0, 'min_level' => 0, 'max_level' => 15, 'is_stackable' => 0, 'image_key' => null,
                'allow_skill' => 1, 'allow_luck' => 1, 'allow_ancient' => 0, 'allow_harmony' => 0,
                'allow_option380' => 0, 'max_sockets' => 2, 'is_enabled' => 1,
                'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
            ],
        ],
        [],
        [],
        []
    );

    $catalog = new GlobalItemCatalog($connection, 'dbo');
    $api = commerceCoreSyntheticApi([], $connection);
    $capabilities = Presets::defaults('kayito97k')['capabilities'];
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

    // A form that says how many rows it carries and carries them all.
    $members = [];
    for ($index = 0; $index < 5; $index++) {
        $members[(string)$index] = [
            'source' => 'custom', 'product_id' => '0', 'quantity' => '1',
            'group' => '0', 'index' => (string)$index, 'level' => '0', 'include' => '1',
        ];
    }
    $whole = [
        'catalog_action' => 'save_package', 'id' => '',
        'code' => 'PKG-WHOLE', 'name' => 'Whole form', 'description' => '', 'is_enabled' => '1',
        'member_count' => (string)count($members), 'members' => $members,
    ];
    $saved = $workspace->dispatch($whole, 'Owner', '127.0.0.1');
    $packageId = (int)($saved['result']['edit'] ?? 0);
    $check($packageId > 0 && (int)$catalog->package($packageId)['item_count'] === 5,
        'A form that carries every row it declared saves every member it declared.');

    // The same form, cut short the way PHP cuts one short.
    $cut = $members;
    unset($cut['3'], $cut['4']);
    $truncated = array_replace($whole, ['id' => (string)$packageId, 'member_count' => '5', 'members' => $cut]);
    $throws(static function () use ($workspace, $truncated): void {
        $workspace->dispatch($truncated, 'Owner', '127.0.0.1');
    }, 'A package form that lost rows on the way in is refused.', \DomainException::class);
    $check((int)$catalog->package($packageId)['item_count'] === 5,
        'A refused package form leaves the members the package already had.');
    $codes = array_map(static function (array $package): string { return (string)$package['code']; }, $catalog->packages());
    $check(!in_array('PKG-CUT', $codes, true),
        'A refused package form writes no package of its own.');

    // A count that is not a number is refused before anything is read.
    $throws(static function () use ($workspace, $whole): void {
        $workspace->dispatch(array_replace($whole, ['id' => '', 'member_count' => 'lots']), 'Owner', '127.0.0.1');
    }, 'A package form that declares a count that is not a number is refused.', \DomainException::class);

    // A client that posts members without the editor keeps the historic
    // meaning of its request: it declared nothing, so nothing is judged.
    $legacy = $whole;
    unset($legacy['member_count']);
    $legacyResult = $workspace->dispatch(array_replace($legacy, ['id' => '', 'code' => 'PKG-LEGACY']), 'Owner', '127.0.0.1');
    $check((int)($legacyResult['result']['edit'] ?? 0) > 0,
        'A form that declares no count is still saved, the way it always was.');

    // The preview answers what the draft would save, so it refuses a draft
    // that lost members instead of showing fewer members than were written.
    $throws(static function () use ($workspace, $truncated): void {
        $workspace->previewDraft(array_replace($truncated, ['kind' => 'package']));
    }, 'A preview of a form that lost rows is refused.', \DomainException::class);

    $preview = $workspace->previewDraft(array_replace($whole, ['kind' => 'package']));
    $check(is_array($preview) && (int)($preview['member_count'] ?? 0) === 5,
        'A preview of a whole form shows every member the form carries.');
};
