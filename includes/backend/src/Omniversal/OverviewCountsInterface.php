<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Internal aggregate reader. Callers own authorization; no account records or commands. */
interface OverviewCountsInterface
{
    /** @return array<string,array{state:string,value:?int}> Fixed IDs; failures are never zero. */
    public function counts(): array;
}