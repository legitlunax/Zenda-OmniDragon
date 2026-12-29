<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

/** Account-private projection. Null means unsupported; query/mapping failures must propagate. */
interface ConnectionHistoryReaderInterface
{
    /** @return array<int,array{date:mixed,server:string,ip:string,state:string}>|null */
    public function getConnectionHistory(string $account, int $limit = 10): ?array;
}