<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Api;

/**
 * The currency surface a module may use.
 *
 * A module depends on this contract instead of a connection, a table or the
 * concrete gateway, so the backend stays behind the door and the contract can
 * be exercised in isolation.
 *
 * It is also where the two currency wallets meet. The legacy wallet owns the
 * coins an installation configured; Commerce Core owns the vocabulary that
 * names them. `codeForCreditReference()` is the one place a legacy
 * `credit:<id>` reference becomes the Commerce Core code a player sees, so no
 * feature keeps a lookup table of its own. The boundary is written down in
 * `dev/docs/COMMERCE-CURRENCY-OWNERSHIP-2026-10-22.md`.
 */
interface CurrencyGatewayInterface
{
    /** @return array<string,array{code:string,name:string,owner:string,maximum:int,default:bool,is_native:bool}> */
    public function catalog(): array;

    public function balance(string $code, string $account, ?string $character = null): int;

    /** @return array<string,int> */
    public function balances(string $account, ?string $character = null): array;

    public function zen(string $account): int;

    public function charZen(string $account, string $character): int;

    /** @return array<string,int> */
    public function coins(string $account, ?string $character = null): array;

    /** @return array<int,array{name:string,level:int,class:int,zen:int,blocked:bool}> */
    public function characters(string $account): array;

    public function deduct(string $code, string $account, int $amount, string $reason, ?string $character = null): int;

    public function credit(string $code, string $account, int $amount, string $reason, ?string $character = null): int;

    public function adjust(string $code, string $account, int $delta, string $reason, ?string $character = null): int;

    /** @return array{code:string,amount:int,from:string,to:string,from_balance:int,to_balance:int} */
    public function transfer(
        string $code,
        string $fromAccount,
        string $toAccount,
        int $amount,
        string $reason,
        ?string $fromCharacter = null,
        ?string $toCharacter = null
    ): array;

    /** @param array<string,mixed> $request @return array<string,mixed> */
    public function exchange(array $request): array;

    public function codeForCreditConfig(int $configId): string;

    /**
     * The Commerce Core code bound to a legacy `credit:<id>` wallet reference.
     *
     * The legacy wallet names its currencies by configuration id. The store,
     * the vote shop, the lottery and the gift codes all hand that reference
     * over, and the registry is what knows which code it means, so no feature
     * keeps a lookup table of its own.
     *
     * @return string|null null when the reference names nothing, or names
     *   nothing Commerce Core manages.
     */
    public function codeForCreditReference(string $reference): ?string;
}
