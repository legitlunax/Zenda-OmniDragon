<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Private player projections. Administration authorizes before resolving this reader. */
interface PlayerDirectoryInterface
{
    /** Bounded account/character/IP/online/ban search; no SQL or handles leave this contract. */
    public function search(string $kind, string $term = '', int $page = 1): array;
}