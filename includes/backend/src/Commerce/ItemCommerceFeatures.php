<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce;

use WebEngine\Backend\Commerce\Api\CommerceCoreAPI;
use WebEngine\Backend\Commerce\Api\StoreGateway;
use WebEngine\Backend\Commerce\Api\RewardsGateway;
use WebEngine\Backend\Commerce\Api\LotteryGateway;
use WebEngine\Backend\Commerce\Api\GiftCodeGateway;

/** SDK feature composition. Binding never resolves a provider or opens a database. */
final class ItemCommerceFeatures
{
    private $resolve;
    public function __construct(callable $resolve) { $this->resolve=$resolve; }
    public function bind(CommerceCoreAPI $api): void
    {
        $resolve=$this->resolve;
        $api->bind('store',new StoreGateway(static function()use($resolve):object{return $resolve('payments.shop');},$api->currencies()));
        $api->bind('rewards',new RewardsGateway(
            static function()use($resolve):object{return $resolve('community.rewards');},
            static function()use($resolve):object{return $resolve('social.rewards');},
            static function()use($resolve):object{return $resolve('discord.links');},
            $api->currencies(),$api->store()
        ));
        $api->bind('lottery',new LotteryGateway(static function()use($resolve):object{return $resolve('account.lottery');},$api->currencies()));
        $api->bind('gift_codes',new GiftCodeGateway(static function()use($resolve):object{return $resolve('account.gift_codes');},$api->currencies()));
    }
}