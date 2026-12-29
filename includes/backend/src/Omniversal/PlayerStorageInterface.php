<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/**
 * The SDK contract for player storage.
 *
 * Every consumer that opens a game container asks this contract: the
 * OmniDragon Editor, the public warehouse page, and anything that ships an
 * item. It owns no SQL, no codec, no geometry, no slot rule and no packing
 * rule. The reviewed storage authority answers every container and keeps every
 * gate, and this contract only names the operations and the vocabulary.
 */
interface PlayerStorageInterface
{
    /** The containers the deployment can present, in presentation order. */
    public function containers(): array;

    /**
     * The authority's readiness for one container.
     *
     * The status, the reason and the table are the authority's own words and
     * numbers, so a caller never invents an explanation for a container it
     * cannot open.
     *
     * @return array{status:string,reason:string,read_ready:bool,write_ready:bool,table:string}
     */
    public function readiness(string $container): array;

    /**
     * Read one container.
     *
     * A null result means the authority cannot answer for this target. It
     * never means an empty container, and no consumer may present it as one.
     *
     * @return array<string, mixed>|null
     */
    public function read(string $container, string $account, string $character = '', int $vault = 1): ?array;

    /**
     * The items a container holds.
     *
     * @param array<string, mixed>|null $container
     * @return array<int, array<string, mixed>>
     */
    public function items(?array $container): array;

    /** Whether the authority allows this container to be written. */
    public function writable(?array $container): bool;

    /**
     * The reason a container refuses a write, in the authority's own words, or
     * null when it accepts one.
     */
    public function refusal(?array $container): ?string;

    /**
     * Insert an item.
     *
     * @param array<string, mixed>|string $item
     * @return array<string, mixed>
     */
    public function insert(string $account, string $container, string $character, int $vault, $item, ?int $slot): array;

    /**
     * Replace the item in a slot.
     *
     * The replacement is one transaction, so the slot is never empty in
     * between, and the authority keeps every gate the insert and the remove
     * keep.
     *
     * @param array<string, mixed>|string $item
     * @return array<string, mixed>
     */
    public function replace(string $account, string $container, string $character, int $vault, int $slot, $item): array;

    /**
     * Remove an item.
     *
     * The expected serial is the compare-and-set of the slot: a slot that no
     * longer holds that item is refused rather than emptied.
     *
     * @return array<string, mixed>
     */
    public function remove(string $account, string $container, string $character, int $vault, int $slot, ?string $serial): array;

    /**
     * Move an item within a container or between two containers.
     *
     * @return array<string, mixed>
     */
    public function move(string $account, string $container, string $character, int $vault, int $slot, string $targetContainer, string $targetCharacter, int $targetVault, ?int $targetSlot): array;
}
