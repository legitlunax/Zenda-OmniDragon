<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Application;

use WebEngine\Backend\Commerce\Contracts\WorkshopGateway;
use WebEngine\Backend\Commerce\Contracts\ItemVocabularyInterface;
use WebEngine\Backend\Commerce\Contracts\WorkshopApplicationInterface;
use WebEngine\Backend\Commerce\Domain\Market\ItemVocabulary;

/**
 * The shared application contract of the Workshop.
 *
 * The Workshop page used to own its own request vocabulary, its own bounded
 * validation and its own idea of how many warehouse slots exist. A second
 * consumer would have had to repeat all three, and the copy that drifted would
 * have been the one that decided what a request meant.
 *
 * This contract owns them once:
 *
 * - the request vocabulary, so a submission means the same thing wherever it
 *   arrives from;
 * - the bounds, which come from the deployment's own geometry instead of a
 *   repeated literal;
 * - the vault vocabulary, so a page can tell its vaults apart;
 * - the idempotency key, so a retry of a mix replays instead of running again.
 *
 * The domain keeps owning the recipe rules, the escrow, the transactions and
 * the delivery. This contract never writes to the game database by itself.
 */
final class WorkshopApplication implements WorkshopApplicationInterface
{
    private WorkshopGateway $gateway;
    private ItemVocabularyInterface $vocabulary;

    public function __construct(WorkshopGateway $gateway, ?ItemVocabularyInterface $vocabulary = null)
    {
        $this->gateway = $gateway;
        $this->vocabulary = $vocabulary ?? new ItemVocabulary();
    }

    /**
     * The item names this deployment presents.
     *
     * A workshop card names the group an item belongs to, and it reads that
     * name from the vocabulary rather than from the market service.
     */
    public function vocabulary(): ItemVocabularyInterface
    {
        return $this->vocabulary;
    }

    /**
     * The limits of this deployment.
     *
     * The slot range is the deployment's. A consumer that accepted a slot
     * number another deployment happened to use would accept a selection this
     * warehouse does not have.
     *
     * @return array<string,int>
     */
    public function limits(): array
    {
        $bounds = $this->gateway->slotBounds();
        $min = (int)($bounds['min'] ?? 0);
        $max = (int)($bounds['max'] ?? $min);
        if ($max < $min) {
            $max = $min;
        }
        return [
            'slot_min' => $min,
            'slot_max' => $max,
            // A request-size guard, not geometry: a submission larger than this
            // is not a recipe selection this page could have produced.
            'max_selected_slots' => 240,
            'max_bindings' => 128,
            'max_vault_number' => 1000,
            'max_recipe_id' => 2147483647,
        ];
    }

    /**
     * A validated mix submission.
     *
     * The same request produces the same submission wherever it arrives from,
     * and a request that names a slot this deployment does not have is refused
     * here rather than reaching the domain.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function submission(array $input): array
    {
        $limits = $this->limits();
        $recipe = self::integer($input['recipe_id'] ?? null, 1, $limits['max_recipe_id']);

        if (isset($input['character']) && !is_string($input['character'])) {
            throw new \DomainException('Select one of your characters.');
        }
        $character = isset($input['character']) && is_string($input['character']) ? trim($input['character']) : '';
        if (strlen($character) > 32) {
            throw new \DomainException('Select one of your characters.');
        }

        $slots = $input['slots'] ?? [];
        $bindings = $input['bindings'] ?? [];
        if (!is_array($slots) || count($slots) > $limits['max_selected_slots']
            || !is_array($bindings) || count($bindings) > $limits['max_bindings']) {
            throw new \DomainException('Select a bounded list of warehouse items.');
        }

        $normalized = [];
        foreach ($slots as $slot) {
            $normalized[] = self::integer($slot, $limits['slot_min'], $limits['slot_max']);
        }
        if (count($normalized) !== count(array_unique($normalized))) {
            throw new \DomainException('The same warehouse item cannot be selected twice.');
        }

        $mapped = [];
        foreach ($bindings as $id => $slot) {
            if (!is_string($id) || !preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,29}$/D', $id)) {
                throw new \DomainException('Invalid item role.');
            }
            $mapped[$id] = self::integer($slot, $limits['slot_min'], $limits['slot_max']);
        }
        if (count($mapped) !== count(array_unique($mapped))) {
            throw new \DomainException('Choose a different warehouse item for each preserved item or donor.');
        }

        $normalized = array_values(array_unique(array_merge($normalized, array_values($mapped))));
        sort($normalized, SORT_NUMERIC);
        ksort($mapped);
        if ($normalized === []) {
            throw new \DomainException('Select ingredients from your warehouse.');
        }

        $submission = [
            'recipe_id' => $recipe,
            'character' => $character,
            'slots' => $normalized,
            'bindings' => $mapped,
        ];
        // The name the vault arrives under is read by the one owner of the
        // vault vocabulary, so a request that names it the way the in-game
        // links do is still a request about a vault. The value is then
        // checked by this contract's own strict rule: a malformed vault is
        // refused, never quietly read as the primary one.
        [$vault, $vaultNamed] = VaultSummary::requested($input);
        if ($vaultNamed && $vault !== '' && $vault !== '0' && $vault !== 0) {
            $submission['vault_number'] = self::integer($vault, 0, $limits['max_vault_number']);
        }
        return $submission;
    }

    /**
     * A key for one mix attempt.
     *
     * It is minted once and then frozen by the caller, so a retry of an
     * uncertain mix comes back under the same key and replays.
     */
    public function mixKey(): string
    {
        return IdempotencyKey::mint('workshop');
    }

    /**
     * The vault summary a page presents.
     *
     * A deployment that is not using the multi-warehouse model has one vault,
     * which is a real answer rather than an invented one. A lookup that fails
     * raises instead, so the page can report it rather than present a
     * destination this deployment could not confirm.
     *
     * @return array<string,mixed>
     */
    public function vaults(string $account): array
    {
        return VaultSummary::normalize($this->gateway->vaults($account));
    }

    /** @return array<int,array<string,mixed>> */
    public function recipes(): array
    {
        return $this->gateway->recipes();
    }

    /** @return array<int,array<string,mixed>> */
    public function characters(string $account): array
    {
        return $this->gateway->characters($account);
    }

    /** @return array<string,mixed> */
    public function warehouse(string $account, int $vaultNumber = 0): array
    {
        return $this->gateway->warehouse($account, $vaultNumber);
    }

    /** @return array<string,mixed>|null */
    public function itemDefinition(int $group, int $index): ?array
    {
        return $this->gateway->itemDefinition($group, $index);
    }

    /** @return array<string,mixed> */
    public function results(string $account, int $transaction): array
    {
        return $this->gateway->results($account, $transaction);
    }

    /** @return array<string,mixed> */
    public function deliver(string $account, int $transaction): array
    {
        return $this->gateway->deliver($account, $transaction);
    }

    /** @return array<string,mixed> */
    public function execute(
        string $key,
        string $account,
        int $recipeId,
        array $slots,
        string $character = '',
        array $bindings = [],
        int $vaultNumber = 0
    ): array {
        return $this->gateway->execute($key, $account, $recipeId, $slots, $character, $bindings, $vaultNumber);
    }

    /**
     * A bounded integer, or a refusal when the request does not carry a valid one.
     */
    private static function integer($value, int $minimum, int $maximum): int
    {
        if (is_string($value) && preg_match('/^(0|[1-9][0-9]{0,9})$/D', $value)) {
            $value = (int)$value;
        }
        if (!is_int($value) || $value < $minimum || $value > $maximum) {
            throw new \DomainException('Select valid workshop items and a recipe.');
        }
        return $value;
    }
}
