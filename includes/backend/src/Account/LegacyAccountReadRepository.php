<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

/** Compatibility adapter for common and existing injected account readers. */
final class LegacyAccountReadRepository implements AccountReadRepository
{
    private $accounts;
    public function __construct($accounts) { $this->accounts = $accounts; }
    public function accountInformation(int $userId) { return $this->accounts->accountInformation($userId); }
    public function accountOnline(string $username) { return $this->accounts->accountOnline($username); }
    public function accountMembStat(string $username) { return $this->accounts->accountMembStat($username); }
}
