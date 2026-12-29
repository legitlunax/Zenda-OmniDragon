<?php
declare(strict_types=1);
namespace WebEngine\Backend\Character;

/** Staged character cost/reward boundary; active CharacterPanel routes do not use it yet. */
interface WalletRepository
{
    /**
     * Nonzero changes require the supplied operation owner's active transaction.
     * The repository never begins, commits or rolls back that transaction.
     * Inputs and existing character-wallet errors/results retain legacy semantics.
     */
    public function adjust($configId, $amount, $account, $userid, $name): void;
}
