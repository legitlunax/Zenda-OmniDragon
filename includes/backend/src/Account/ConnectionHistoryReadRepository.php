<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

interface ConnectionHistoryReadRepository
{
    /** @return array|null|false Null/false remain hidden; thrown failures remain unavailable. */
    public function recent(string $username);
}
