<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Private currency configuration/history reads; consumers authorize access first. */
interface PlayerCurrencyDirectoryInterface
{
    /** All configuration rows in ascending configuration-ID order; no balance writes. */
    public function configurations(): array;
    /** Latest 1–50 transaction rows in descending log-ID order. */
    public function recentTransactions(int $limit = 50): array;
}