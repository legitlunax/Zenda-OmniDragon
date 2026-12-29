<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

/** Historical result-shape adapter. Database compatibility and SQL live in the SDK. */
final class SqlConnectionHistoryReadRepository implements ConnectionHistoryReadRepository
{
    private \WebEngine\Backend\Database\Universal\LegacyConnectionHistoryReader $reader;
    public function __construct(callable $databaseFactory)
    {
        $this->reader = new \WebEngine\Backend\Database\Universal\LegacyConnectionHistoryReader($databaseFactory);
    }
    public function recent(string $username)
    {
        return $this->reader->recent($username);
    }
}
