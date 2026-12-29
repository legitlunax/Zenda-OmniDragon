<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Internal private read. Callers must authorize before resolving this reader. */
interface OverviewDirectoryInterface
{
    /**
     * @return array{state:string,order:string,vip:string,connection:string,rows:array<int,array{memb_guid:int|string|null,memb___id:scalar|null,mail_addr:scalar|null,bloc_code:scalar|null,LastConnection:scalar|null,AccountLevel:scalar|null,AccountExpireDate:scalar|null}>}
     * States: available/unavailable; optional evidence: available/unverified.
     * Raw timestamps retain legacy interpretation; no SQL or diagnostics returned.
     */
    public function directory(): array;
}