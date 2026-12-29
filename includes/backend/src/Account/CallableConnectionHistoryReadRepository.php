<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

/** Keeps existing fixture/provider history callbacks compatible. */
final class CallableConnectionHistoryReadRepository implements ConnectionHistoryReadRepository
{
    private $reader;
    public function __construct(callable $reader) { $this->reader = $reader; }
    public function recent(string $username) { return ($this->reader)($username); }
}
