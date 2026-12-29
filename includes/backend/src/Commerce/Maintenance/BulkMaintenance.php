<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Maintenance;

use WebEngine\Backend\Database\Universal\Commerce\Persistence\MaintenanceRepository;

/** Explicit, owner-only maintenance. Never truncate escrow, orders or reward history. */
final class BulkMaintenance
{
    use \WebEngine\Backend\Commerce\Maintenance\ConfirmsIrreversibleActions;
    private $core;
    private $apiProvider;
    public const ACTIONS = [
        'products'=>['catalog'=>'Delete all listings, products & packages', 'products'=>'Delete all unused products', 'packages'=>'Delete all unused packages'],
        'webshop'=>['webshop'=>'Clear all Webshop listings'],
        'store'=>['vipstore'=>'Clear all VIP Store item listings', 'store_packs'=>'Remove all VIP and coin packs'],
        'rewards'=>['rewards'=>'Clear all reward item listings', 'reward_packs'=>'Remove all VIP and coin rewards'],
        'lottery'=>['lottery'=>'Clear all lottery item listings', 'lotteries'=>'Remove all lotteries (retain winners)'],
        'gifts'=>['gifts'=>'Clear all gift item listings', 'gift_codes'=>'Disable all gift codes (retain history)'],
        'recipes'=>['recipes'=>'Delete all recipes'],
        'market'=>['market'=>'Cancel all active listings and return items'],
    ];

    public function __construct($core, ?callable $apiProvider = null)
    { $this->core = $core; $this->apiProvider = $apiProvider; }

    public function run(array $input, string $actor, string $ip): array
    {
        $this->requireConfirmation($input);
        $tab = $input['bulk_module'] ?? '';
        $kind = $input['bulk_kind'] ?? '';
        if (!is_string($tab) || !is_string($kind) || !isset(self::ACTIONS[$tab][$kind])) throw new \DomainException('Choose an available bulk action.');
        $repository = new MaintenanceRepository($this->core->connection(),$this->core->schema());
        $repository->assertReady($actor,$ip);
        if ($kind === 'catalog') {
            return $this->core->connection()->transaction(function () use ($repository,$actor, $ip): array {
                $catalog = $this->apiProvider !== null ? ($this->apiProvider)()->catalog() : $this->core->api()->catalog();
                $counts = $catalog->clearConfiguredCatalog();
                $repository->record($actor,$ip,'catalog',$counts);
                return ['message'=>$counts['listings'].' listing(s), '.$counts['products'].' product(s), and '.$counts['packages'].' package(s) deleted. Orders, reward history, player items and server item definitions were preserved.',
                    'bulk_result'=>['processed'=>array_sum($counts), 'blocked'=>0, 'deleted'=>$counts]];
            });
        }
        $count = 0; $blocked = 0;
        if ($kind === 'store_packs' || $kind === 'reward_packs') {
            $repo = new \WebEngine\Backend\Config\Repository($this->core->root().'/includes/config');
            $keys = $kind === 'store_packs' ? ['vips','coins'] : ['vip_rewards','coin_rewards'];
            $repo->update($kind === 'store_packs' ? 'vipshop' : 'voteshop', static function (array $saved) use (&$count, $keys): array {
                foreach ($keys as $key) { $count += count($saved[$key] ?? []); $saved[$key] = []; }
                return $saved;
            });
        } elseif ($kind === 'lotteries') {
            $service = \WebEngine\Backend\Kernel::instance($this->core->root())->services()->get('account.lottery');
            $page = 1;
            do {
                $result = $service->catalog($page++);
                foreach ($result['rows'] as $row) {
                    if ($row['deleted_at'] === null) { $service->delete((int)$row['id'], $actor); ++$count; }
                }
            } while (($page - 1) * 25 < $result['total']);
        } elseif ($kind === 'gift_codes') {
            $count = \WebEngine\Backend\Kernel::instance($this->core->root())->services()->get('account.gift_codes')->disableAll();
        } elseif ($kind === 'recipes') {
            $repo = $this->core->recipes();
            $count = $repo->deleteMany(array_column($repo->list(), 'id'), $actor, $ip);
        } elseif ($kind === 'market') {
            // Snapshot every active row, including expired/private offers, not just the public browse page.
            $rows = $repository->activeMarketListings();
            $service = $this->core->market(['enabled'=>true]);
            foreach ($rows as $row) {
                try { $service->cancel((string)$row['seller_account'], (int)$row['id'], $actor, $ip); ++$count; }
                catch (\DomainException $error) { ++$blocked; }
            }
        } else {
            $catalog = $this->apiProvider !== null ? ($this->apiProvider)()->catalog() : $this->core->api()->catalog();
            if ($kind === 'products' || $kind === 'packages') {
                // Snapshot identifiers only: do not silently stop at the catalog page limit.
                $rows = $repository->definitionIds($kind);
                foreach ($rows as $row) {
                    try {
                        if ($kind === 'products') $catalog->deleteProduct((int)$row['id']);
                        else $catalog->deletePackage((int)$row['id']);
                        ++$count;
                    } catch (\WebEngine\Backend\Commerce\Api\CommerceCoreException $error) {
                        if (!$error->getPrevious() instanceof \DomainException) throw $error;
                        ++$blocked;
                    }
                }
            } else {
                foreach ($catalog->listings($kind) as $row) {
                    // Only webshop offers have a deletion contract; other channels retain references.
                    if ($kind === 'webshop') $catalog->deleteWebshopListing((int)$row['id']);
                    else $catalog->setListingEnabled((int)$row['id'], false);
                    ++$count;
                }
            }
        }
        $this->core->connection()->transaction(function () use ($repository,$actor, $ip, $kind, $count, $blocked): void {
            $repository->record($actor,$ip,$kind,['processed'=>$count,'blocked'=>$blocked]);
        });
        return ['message'=>$count.' record(s) processed; '.$blocked.' retained because domain checks blocked removal. Existing balances, delivered items, orders and reward history were preserved.',
            'bulk_result'=>['processed'=>$count, 'blocked'=>$blocked]];
    }
}