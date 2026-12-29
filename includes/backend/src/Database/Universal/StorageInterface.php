<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

/**
 * The storage operations a consumer of game containers may ask for.
 *
 * The reviewed universal storage authority implements it. A consumer that names
 * these operations owns no SQL, no codec, no geometry and no packing rule, so
 * it cannot answer a container question on its own or write past the gates the
 * authority keeps.
 */
interface StorageInterface
{
    /**
     * Read a character's bag. A null result means the authority cannot answer
     * for this target; it never means an empty container.
     *
     * @return array<string, mixed>|null
     */
    public function getCharacterInventory(string $character, ?string $account = null): ?array;

    /**
     * Read a character's equipped items.
     *
     * @return array<string, mixed>|null
     */
    public function getCharacterEquipment(string $character, ?string $account = null): ?array;

    /**
     * Read an account's primary warehouse.
     *
     * @return array<string, mixed>|null
     */
    public function getAccountWarehouse(string $account): ?array;

    /**
     * Read an account's extended warehouse page.
     *
     * @return array<string, mixed>|null
     */
    public function getExtendedWarehouse(string $account, int $vaultId = 1): ?array;

    /**
     * Insert an item into a container.
     *
     * @param array<string, mixed> $targetSpec
     * @param array<string, mixed>|string $itemOrRaw
     * @param array<string, int> $dimensions
     * @return array<string, mixed>
     */
    public function insertItem(
        string $account,
        array $targetSpec,
        $itemOrRaw,
        ?int $targetSlot = null,
        array $dimensions = ['w' => 1, 'h' => 1],
        ?callable $dimensionResolver = null
    ): array;

    /**
     * Replace the item in a container slot.
     *
     * The replacement is one transaction: the slot is read, the new bytes are
     * written over the old ones and the container is committed once. A remove
     * followed by an insert would leave a window in which the slot is empty.
     *
     * @param array<string, mixed> $targetSpec
     * @param array<string, mixed>|string $itemOrRaw
     * @param array<string, int> $dimensions
     * @return array<string, mixed>
     */
    public function replaceItem(
        string $account,
        array $targetSpec,
        int $slot,
        $itemOrRaw,
        array $dimensions = ['w' => 1, 'h' => 1],
        ?callable $dimensionResolver = null
    ): array;

    /**
     * Remove an item from a container slot.
     *
     * @param array<string, mixed> $sourceSpec
     * @return array<string, mixed>
     */
    public function removeItem(
        string $account,
        array $sourceSpec,
        int $sourceSlot,
        ?string $expectedSerial = null
    ): array;

    /**
     * Move an item within a container or between two containers.
     *
     * @param array<string, mixed> $sourceSpec
     * @param array<string, mixed> $targetSpec
     * @param array<string, int> $dimensions
     * @return array<string, mixed>
     */
    public function moveItem(
        string $account,
        array $sourceSpec,
        int $sourceSlot,
        array $targetSpec,
        ?int $targetSlot = null,
        array $dimensions = ['w' => 1, 'h' => 1],
        ?callable $dimensionResolver = null
    ): array;
}
