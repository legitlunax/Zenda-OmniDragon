<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

interface CreditReadRepository
{
    /** @return array|false Legacy empty and failed configuration reads are equivalent. */
    public function configurations();
    /**
     * @param int|string $configId Preserve the legacy configuration identifier input.
     * @param int|string $identifier Configured account ID, username or email.
     * @return int|float|string|null Preserve SQL NULL and legacy balance exceptions.
     */
    public function balance($configId, $identifier);
}
