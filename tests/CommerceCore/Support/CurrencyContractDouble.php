<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Api\CurrencyGatewayInterface;

/**
 * The currency contract seen from outside Commerce Core.
 *
 * The store, the vote shop, the lottery and the gift codes all name their
 * currencies as a legacy `credit:<id>` reference and ask Commerce Core which
 * registry code that means. This double answers that one question and records
 * what it was asked, so a suite can prove that the registry is the one place a
 * reference is resolved, and that a registry which fails is contained instead
 * of reaching a player.
 *
 * It is deliberately not the concrete gateway. The point of the contract is
 * that these four sections never need one: they ask a question, and the
 * answer comes from whoever owns the currency registry.
 */
final class CommerceCoreCurrencyContractDouble implements CurrencyGatewayInterface
{
    /** @var array<string,string> legacy reference => Commerce Core code */
    public array $bound = [];

    /** @var array<int,string> every reference the contract was asked about */
    public array $asked = [];

    /** @var string '' or 'driver' */
    public string $failure = '';

    public function catalog(): array { return []; }
    public function balance(string $code, string $account, ?string $character = null): int { return 0; }
    public function balances(string $account, ?string $character = null): array { return []; }
    public function zen(string $account): int { return 0; }
    public function charZen(string $account, string $character): int { return 0; }
    public function coins(string $account, ?string $character = null): array { return []; }
    public function characters(string $account): array { return []; }
    public function deduct(string $code, string $account, int $amount, string $reason, ?string $character = null): int { return 0; }
    public function credit(string $code, string $account, int $amount, string $reason, ?string $character = null): int { return 0; }
    public function adjust(string $code, string $account, int $delta, string $reason, ?string $character = null): int { return 0; }
    public function transfer(string $code, string $fromAccount, string $toAccount, int $amount, string $reason, ?string $fromCharacter = null, ?string $toCharacter = null): array { return []; }
    public function exchange(array $request): array { return []; }
    public function codeForCreditConfig(int $configId): string { return 'POINTS'; }

    public function codeForCreditReference(string $reference): ?string
    {
        $this->asked[] = $reference;
        if ($this->failure === 'driver') {
            throw new RuntimeException('SQLSTATE[HY000] driver text with a table name');
        }
        return $this->bound[$reference] ?? null;
    }
}
