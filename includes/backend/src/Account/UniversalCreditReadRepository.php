<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

use WebEngine\Backend\Commerce\CreditCurrencies;
use WebEngine\Backend\Omniversal\CommerceInterface;
use WebEngine\Backend\Support\ErrorHandler;

/**
 * Wallet read through the Omniversal SDK.
 *
 * The configured currencies, their physical destinations and their balances
 * belong to the SDK commerce gateway: this adapter asks it and never builds
 * SQL, resolves a wallet column or guesses a currency of its own.
 *
 * A currency whose configured destination does not exist in this deployment
 * is not part of this wallet. It is reported and left out of the overview
 * instead of being shown as a zero balance, because a coin that cannot be
 * read is not a coin with no money in it.
 */
final class UniversalCreditReadRepository implements CreditReadRepository
{
    private CommerceInterface $commerce;

    public function __construct(CommerceInterface $commerce) { $this->commerce = $commerce; }

    /** @return array<int,array<string,mixed>> The account currencies this deployment can read. */
    public function configurations(): array
    {
        $available = [];
        foreach ($this->commerce->catalog(true) as $id => $row) {
            $reference = CreditCurrencies::reference((int)$id);
            try {
                // The wallet owns the destination evidence, so it decides
                // whether this currency exists in this deployment.
                $this->commerce->currency($reference);
            } catch (\Throwable $error) {
                ErrorHandler::report($error, 'account.dashboard', 'read.credit_balance', 'CREDIT_CURRENCY_UNAVAILABLE');
                continue;
            }
            $available[(int)$id] = $row;
        }
        return $available;
    }

    /**
     * @param int|string $configId The configured currency identifier.
     * @param int|string $identifier The configured account ID, username or email.
     */
    public function balance($configId, $identifier)
    {
        return $this->commerce->balanceForOwner(CreditCurrencies::reference((int)$configId), $identifier);
    }
}
