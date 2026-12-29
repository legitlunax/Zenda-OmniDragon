<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Admin\BulkMaintenance;
use ZendaMod\CommerceCore\Admin\Workspace;
use ZendaMod\CommerceCore\Api\CommerceCoreException;
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;

final class AdminMaintenanceConnection implements SqlConnectionInterface
{
    public array $rows = [];
    public array $audit = [];
    private bool $active = false;
    public function driver(): string { return 'synthetic'; }
    public function inTransaction(): bool { return $this->active; }
    public function fetchAll(string $sql, array $params = []): array { return $this->rows; }
    public function fetchOne(string $sql, array $params = []): ?array {
        if (strpos($sql, 'SELECT OBJECT_ID') === 0) return ['object_id'=>1];
        throw new RuntimeException('Unexpected fetchOne');
    }
    public function execute(string $sql, array $params = []): int
    {
        if (!$this->active || strpos($sql, 'INSERT INTO [dbo].[ZendaWeb_audit_logs]') !== 0) throw new RuntimeException('Only transactional audit writes expected');
        $this->audit[] = $params;
        return 1;
    }
    public function transaction(callable $work)
    {
        $this->active = true;
        try { return $work(); } finally { $this->active = false; }
    }
}

return static function (callable $check, callable $throws): void {
    // The master switch is gone. A feature is switched off by its own
    // configuration, never by a second, coarser list.
    $check(!class_exists('ZendaMod\CommerceCore\Admin\ModuleAvailability'), 'The Commerce Core master switch class is gone');
    $check(!isset(Workspace::TABS['modules']), 'The Modules tab is no longer a Commerce section');
    $throws(static function (): void { Workspace::tab('modules'); }, 'The Modules tab is not routable', DomainException::class);
    $throws(static function (): void { (new Workspace(new stdClass()))->dispatch(['commerce_action'=>'save_module', 'module'=>'webshop', 'module_enabled'=>'0'], [], 'Owner', '127.0.0.1'); }, 'Master switches cannot be saved', DomainException::class);

    // Each feature answers with its own configuration. A deployment that never
    // disabled anything keeps the defaults it always had.
    $check(\ZendaMod\CommerceCore\Config\WebshopSettings::defaults()['active'] === '1', 'The Webshop is active by default');
    $check(\ZendaMod\CommerceCore\Config\MarketSettings::validate([])['enabled'] === true, 'The Player Market is enabled by default');
    $check(\ZendaMod\CommerceCore\Config\MarketSettings::validate(['enabled'=>false])['enabled'] === false, 'The Player Market obeys its own setting');
    $sources = dirname(__DIR__, 3);
    foreach ([
        'includes/backend/src/Commerce/Domain/Webshop/WebshopService.php' => "['active']",
        'includes/backend/src/Commerce/Domain/Market/MarketService.php' => '$this->enabled',
        'includes/backend/src/Commerce/Domain/Recipes/WorkshopService.php' => "flags['recipes']",
        'includes/backend/src/Lottery/Service.php' => '$this->enabled',
        'includes/classes/class.voteshop.php' => "_config['active']",
        'includes/payments/Shop.php' => "_config['active']",
        'includes/backend/src/Account/GiftCodes.php' => "config['active']",
    ] as $file => $needle) {
        $source = (string)file_get_contents($sources.'/'.$file);
        $check($source !== '' && strpos($source, $needle) !== false && strpos($source, 'ModuleAvailability') === false, 'Native setting governs '.$file);
    }
    $check(Workspace::TABS['webshop'] === 'Webshop' && isset(Workspace::TABS['market']), 'Each feature keeps its own Commerce section');
    $check(!isset(Workspace::TABS['warnings']), 'Diagnostics live in the SDK surfaces, not in a Commerce section');
    $throws(static function (): void { (new Workspace(new stdClass()))->dispatch(['commerce_action'=>'bulk_clear'], [], 'Owner', '127.0.0.1'); }, 'Bulk requests require explicit confirmation', DomainException::class);

    $db = new AdminMaintenanceConnection();
    $core = new class($db) {
        private $db;
        public function __construct($db) { $this->db = $db; }
        public function connection() { return $this->db; }
        public function schema(): string { return 'dbo'; }
    };
    $catalog = new class {
        public array $deleted = [];
        public array $disabled = [];
        public bool $fail = false;
        public int $cleared = 0;
        public function clearConfiguredCatalog(): array {
            ++$this->cleared;
            return ['listings'=>5,'package_members'=>3,'packages'=>2,'products'=>1201];
        }
        public function deleteProduct(int $id): void {
            if ($this->fail) throw new RuntimeException('Database offline');
            if ($id === 2) throw new CommerceCoreException(CommerceCoreException::REJECTED, 'Referenced product', new DomainException('Referenced'));
            $this->deleted[] = $id;
        }
        public function deletePackage(int $id): void { $this->deleted[] = $id; }
        public function listings(string $channel): array { return [['id'=>1], ['id'=>2]]; }
        public function deleteWebshopListing(int $id): void { $this->deleted[] = $id; }
        public function setListingEnabled(int $id, bool $enabled): void { $this->disabled[$id] = $enabled; }
    };
    $provider = static function () use ($catalog) { return new class($catalog) {
        private $catalog;
        public function __construct($catalog) { $this->catalog = $catalog; }
        public function catalog() { return $this->catalog; }
    }; };
    $service = new BulkMaintenance($core, $provider);
    $input = ['bulk_module'=>'products', 'bulk_kind'=>'products', 'confirm'=>'1'];
    $throws(static function () use ($service): void { $service->run(['bulk_module'=>'webshop','bulk_kind'=>'products','confirm'=>'1'], 'Owner','127.0.0.1'); }, 'Cross-module bulk targets refused', DomainException::class);
    $db->rows = array_map(static function (int $id): array { return ['id'=>$id]; }, range(1, 1201));
    $result = $service->run($input, 'Owner', '127.0.0.1');
    $check($result['bulk_result'] === ['processed'=>1200,'blocked'=>1], 'Bulk operation exceeds page caps and reports referenced definitions');
    $check(count($catalog->deleted) === 1200 && in_array(1201, $catalog->deleted, true), 'Entire identifier snapshot processed');
    $check(count($db->audit) === 1, 'Bulk summary is audited inside a transaction');
    $service->run(['bulk_module'=>'rewards','bulk_kind'=>'rewards','confirm'=>'1'], 'Owner','127.0.0.1');
    $check($catalog->disabled === [1=>false,2=>false], 'Reward offers disabled without deleting references');
    $reset = ['bulk_module'=>'products','bulk_kind'=>'catalog'];
    $throws(static function () use ($service, $reset): void { $service->run($reset, 'Owner','127.0.0.1'); }, 'Catalog reset requires server-side confirmation', DomainException::class);
    $check($catalog->cleared === 0, 'Unconfirmed reset never reaches persistence');
    $beforeAudit = count($db->audit);
    $result = $service->run($reset + ['confirm'=>'1'], 'Owner','127.0.0.1');
    $check($catalog->cleared === 1 && $result['bulk_result']['deleted']['products'] === 1201, 'Confirmed catalog reset delegates once and reports all deleted kinds');
    $check(count($db->audit) === $beforeAudit + 1 && end($db->audit)['target'] === 'catalog', 'Catalog reset writes its audit within the owning transaction');
    $catalog->fail = true;
    $throws(static function () use ($service, $input): void { $service->run($input, 'Owner','127.0.0.1'); }, 'Unexpected database failures are not counted as business refusals', RuntimeException::class);
};