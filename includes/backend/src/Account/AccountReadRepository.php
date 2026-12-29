<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

/** Internal mapped rows; Dashboard remains responsible for ownership and safe projection. */
interface AccountReadRepository
{
    /** @return array|null Legacy missing/failed reads are not distinguished. */
    public function accountInformation(int $userId);
    /** @return bool|null Dashboard preserves the legacy boolean conversion. */
    public function accountOnline(string $username);
    /** @return array|null */
    public function accountMembStat(string $username);
}
