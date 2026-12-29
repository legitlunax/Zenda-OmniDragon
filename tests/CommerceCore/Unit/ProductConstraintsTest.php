<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Domain\Catalog\GlobalItemCatalog;
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;

require_once dirname(__DIR__, 3) . '/dev/tests/Support/CommerceCoreSyntheticApi.php';

/**
 * The limits a global product applies to a buyer.
 *
 * Two of them are proven here rather than assumed: the level constraint is
 * the **item** upgrade level, exactly as the WebShop catalogue already
 * stores it, and the excellent options constraint is the same three bounds
 * the WebShop catalogue carries.
 *
 * Everything runs over a synthetic connection: no installed bootstrap, no
 * SQL, no HTTP and no writes outside the in-memory catalogue.
 */
return static function (callable $check, callable $throws): void {
    $connection = new CommerceCoreSyntheticConnection();
    $connection->catalogInstalled = true;
    $connection->seedCatalog([], [], [], []);
    $catalog = new GlobalItemCatalog($connection, 'dbo');

    $product = static function (array $overrides = []): array {
        return array_replace([
            'sku' => 'CONSTRAINT-1', 'title' => 'Constrained product', 'description' => 'Limits.',
            'item_group' => 0, 'item_index' => 15, 'item_level' => 0, 'item_additional' => 0,
            'item_skill' => false, 'item_luck' => false, 'item_excellent' => 0, 'item_ancient' => 0,
            'item_harmony' => 0, 'item_option380' => false, 'item_sockets' => '', 'item_durability' => null,
            'class_mask' => 0, 'min_level' => 0, 'max_level' => 15, 'is_stackable' => false, 'image_key' => null,
            'allow_skill' => false, 'allow_luck' => false, 'allow_ancient' => false, 'allow_harmony' => false,
            'allow_option380' => false, 'max_sockets' => 0, 'is_enabled' => true,
        ], $overrides);
    };

    // ------------------------------------------- the level constraint

    $level = $catalog->saveProduct($product(['sku' => 'LEVEL-1', 'min_level' => 4, 'max_level' => 12]));
    $stored = $catalog->product($level);
    $check((int)$stored['min_level'] === 4 && (int)$stored['max_level'] === 12,
        'A product keeps the item level bounds it was given.');
    $throws(static function () use ($catalog, $product): void {
        $catalog->saveProduct($product(['sku' => 'LEVEL-16', 'max_level' => 16]));
    }, 'An item level bound above +15 is refused.', \DomainException::class);
    $throws(static function () use ($catalog, $product): void {
        $catalog->saveProduct($product(['sku' => 'LEVEL-255', 'max_level' => 255]));
    }, 'The old 255 placeholder is not an item level and is refused.', \DomainException::class);
    $throws(static function () use ($catalog, $product): void {
        $catalog->saveProduct($product(['sku' => 'LEVEL-MIN-16', 'min_level' => 16]));
    }, 'A minimum item level above +15 is refused.', \DomainException::class);
    $throws(static function () use ($catalog, $product): void {
        $catalog->saveProduct($product(['sku' => 'LEVEL-INVERTED', 'min_level' => 10, 'max_level' => 4]));
    }, 'A minimum item level above the maximum is refused.', \DomainException::class);
    $default = $catalog->saveProduct($product(['sku' => 'LEVEL-DEFAULT', 'max_level' => null]));
    $check((int)$catalog->product($default)['max_level'] === 15,
        'A product without an explicit maximum allows the highest item level.');

    // ---------------------------------- the excellent options constraint

    $exc = $catalog->saveProduct($product([
        'sku' => 'EXC-1', 'min_exc_options' => 1, 'max_exc_options' => 4, 'allowed_exc_mask' => 15,
    ]));
    $storedExc = $catalog->product($exc);
    $check((int)$storedExc['min_exc_options'] === 1
        && (int)$storedExc['max_exc_options'] === 4
        && (int)$storedExc['allowed_exc_mask'] === 15,
        'A product keeps the excellent options constraint it was given.');
    $excDefault = $catalog->saveProduct($product(['sku' => 'EXC-DEFAULT']));
    $storedDefault = $catalog->product($excDefault);
    $check((int)$storedDefault['min_exc_options'] === 0
        && (int)$storedDefault['max_exc_options'] === 6
        && (int)$storedDefault['allowed_exc_mask'] === 63,
        'A product without an explicit excellent constraint allows every excellent option.');
    $throws(static function () use ($catalog, $product): void {
        $catalog->saveProduct($product(['sku' => 'EXC-SEVEN', 'max_exc_options' => 7]));
    }, 'More excellent options than the item format carries is refused.', \DomainException::class);
    $throws(static function () use ($catalog, $product): void {
        $catalog->saveProduct($product(['sku' => 'EXC-MASK-64', 'allowed_exc_mask' => 64]));
    }, 'An excellent options mask above 63 is refused.', \DomainException::class);
    $throws(static function () use ($catalog, $product): void {
        $catalog->saveProduct($product(['sku' => 'EXC-INVERTED', 'min_exc_options' => 3, 'max_exc_options' => 1]));
    }, 'A minimum excellent count above the maximum is refused.', \DomainException::class);

    // ------------------------------------------- the migration guard

    // A deployment that has not applied version 005 is told what to do
    // instead of failing on a column name.
    $unmigrated = new class implements SqlConnectionInterface {
        public function driver(): string { return 'mssql'; }
        public function fetchAll(string $sql, array $params = []): array { return []; }
        public function fetchOne(string $sql, array $params = []): ?array
        {
            if (stripos($sql, 'OBJECT_ID') !== false) return ['object_id' => 1];
            return ['min_exc' => null, 'max_exc' => null, 'exc_mask' => null];
        }
        public function execute(string $sql, array $params = []): int { return 1; }
        public function transaction(callable $operation) { return $operation($this); }
        public function inTransaction(): bool { return false; }
    };
    $unmigratedCatalog = new GlobalItemCatalog($unmigrated, 'dbo');
    $throws(static function () use ($unmigratedCatalog): void {
        $unmigratedCatalog->products();
    }, 'A catalogue without the excellent options columns refuses to work.', \DomainException::class);
    $unmigratedMessage = '';
    try {
        $unmigratedCatalog->products();
    } catch (\DomainException $error) {
        $unmigratedMessage = $error->getMessage();
    }
    $check(strpos($unmigratedMessage, '005') !== false,
        'The refusal names the migration the deployment is missing.');
};
