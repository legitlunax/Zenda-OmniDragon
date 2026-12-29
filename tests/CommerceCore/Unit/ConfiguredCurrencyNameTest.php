<?php
declare(strict_types=1);

use WebEngine\Backend\Commerce\CreditCurrencies;

/**
 * The currencies the website configured answer to the name a configuration
 * saved before the references existed used.
 */
return static function (callable $check, callable $throws): void {
    $rows = [
        ['config_id' => 2, 'config_title' => 'Community Point', 'config_database' => 'ZendaWeb', 'config_table' => 'ZendaWeb_VOTESHOP_POINTS', 'config_credits_col' => 'points', 'config_user_col' => 'user_id', 'config_user_col_id' => 'userid', 'config_checkonline' => 0],
        ['config_id' => 4, 'config_title' => 'WCoin', 'config_database' => 'MuOnline', 'config_table' => 'CashShopData', 'config_credits_col' => 'WCoinC', 'config_user_col' => 'AccountID', 'config_user_col_id' => 'username', 'config_checkonline' => 0],
    ];
    $database = new class {
        public array $rows = [];
        public function fetchAllOrFail($sql, array $params = []): array { return $this->rows; }
    };
    $database->rows = $rows;
    $settings = ['SQL_DB_NAME' => 'GameFixture', 'SQL_USE_3_DB' => true, 'SQL_DB_3_NAME' => 'WebFixture'];
    $wallet = new CreditCurrencies($database, $settings, 'ZendaWeb');

    $check($wallet->choices(true) === ['credit:2' => 'Community Point', 'credit:4' => 'WCoin'], 'The selector offers every configured currency of the website.');
    $check($wallet->referenceForName('WCoin') === 'credit:4', 'A configured currency answers to the title the administrator gave it.');
    $check($wallet->referenceForName('wcoin') === 'credit:4', 'The name of a configured currency is matched without regard to its case.');
    $check($wallet->referenceForName('WCoinC') === 'credit:4', 'A configuration saved by the name of its column still finds its currency.');
    $check($wallet->referenceForName('Community Point') === 'credit:2', 'Every configured currency answers to its title.');
    $check($wallet->referenceForName('Unknown Currency') === null, 'A name that belongs to no configuration has no reference.');
    $check($wallet->referenceForName('') === null, 'An empty name has no reference.');

    $database->rows[] = ['config_id' => 5, 'config_title' => 'WCoin', 'config_database' => 'MuOnline', 'config_table' => 'CashShopData', 'config_credits_col' => 'WCoinP', 'config_user_col' => 'AccountID', 'config_user_col_id' => 'username', 'config_checkonline' => 0];
    $wallet = new CreditCurrencies($database, $settings, 'ZendaWeb');
    $throws(static function () use ($wallet): void { $wallet->referenceForName('WCoin'); }, 'Two configured currencies carrying the same name are refused.', \DomainException::class);
};
