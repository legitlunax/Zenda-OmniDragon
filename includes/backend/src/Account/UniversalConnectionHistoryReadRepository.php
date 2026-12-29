<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

use WebEngine\Backend\Omniversal\OmniversalSdkInterface;

/** Account application adapter. SQL and compatibility remain exclusively in the SDK. */
final class UniversalConnectionHistoryReadRepository implements NormalizedConnectionHistoryReadRepository
{
    private OmniversalSdkInterface $sdk;
    public function __construct(OmniversalSdkInterface $sdk) { $this->sdk = $sdk; }
    public function recent(string $username): ?array
    {
        return $this->sdk->connectionHistory()->getConnectionHistory($username,10);
    }
}