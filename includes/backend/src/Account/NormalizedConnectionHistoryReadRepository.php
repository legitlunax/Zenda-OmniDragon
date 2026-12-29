<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

/** Canonical keys, independent of physical database columns or runtime constants. */
interface NormalizedConnectionHistoryReadRepository extends ConnectionHistoryReadRepository
{
    /** @return array<int,array{date:mixed,server:string,ip:string,state:string}>|null */
    public function recent(string $username): ?array;
}