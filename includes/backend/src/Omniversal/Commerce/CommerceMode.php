<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal\Commerce;

/**
 * The commerce mode of a universal draft: safe, or unsafe by the owner's choice.
 *
 * The platform refuses to infer two approvals. It will not claim that an item
 * format was verified against a stored row, and it will not claim that an item
 * serial allocator was reviewed for concurrency safety. Both are owner
 * decisions, and in safe mode the owner has to supply the evidence.
 *
 * Unsafe mode is the owner saying "I accept the risk" instead. It is not a
 * bypass of the platform's checks: the schema still has to match the contract,
 * the offline-account proof still has to succeed, the byte and hex integrity of
 * a cell is still the cell width the codec declares, the 2D packing still has
 * to fit, and the transaction safety rules still apply. What changes is that
 * the two approvals are accepted as stated instead of being proven.
 *
 * The mode belongs to the draft, because the draft is the only authority that
 * configures commerce. It travels with the contract into the active contract
 * when the draft is activated, so a deployment never has two modes.
 */
final class CommerceMode
{
    /** The mode the platform requires by default. */
    public const SAFE = 'safe';

    /** The mode in which the owner accepts the two unreviewed approvals. */
    public const UNSAFE = 'unsafe';

    /** The draft key that carries the mode. */
    public const DRAFT_KEY = 'commerce_mode';

    /**
     * The mode of a contract.
     *
     * A contract that declares no mode is in safe mode: the default is the
     * strict one, never the other way round.
     */
    public static function resolve(array $contract): string
    {
        $declared = $contract[self::DRAFT_KEY] ?? null;
        if (!is_array($declared)) {
            return self::SAFE;
        }
        $mode = (string)($declared['mode'] ?? self::SAFE);
        return self::normalize($mode);
    }

    /** Whether the contract runs commerce in unsafe mode. */
    public static function isUnsafe(array $contract): bool
    {
        return self::resolve($contract) === self::UNSAFE;
    }

    /**
     * The canonical spelling of a mode.
     *
     * An unknown mode is refused instead of being read as safe or unsafe, so a
     * typo can never quietly grant the unsafe behaviour.
     */
    public static function normalize(string $mode): string
    {
        $normalized = strtolower(trim($mode));
        if ($normalized === self::SAFE || $normalized === self::UNSAFE) {
            return $normalized;
        }
        throw new \DomainException('Unknown commerce mode: ' . $mode . '. Use safe or unsafe.');
    }

    /**
     * The evidence the owner stated with the mode.
     */
    public static function evidence(array $contract): string
    {
        $declared = $contract[self::DRAFT_KEY] ?? null;
        return is_array($declared) ? trim((string)($declared['evidence'] ?? '')) : '';
    }

    /**
     * The approvals an unsafe contract carries.
     *
     * The item format is accepted as verified, with the owner's own statement
     * as its evidence, and the item serial allocator may be used without a
     * reviewed concurrency contract. Nothing else about the contract changes.
     *
     * @param array<string,mixed> $settings The commerce settings of the contract.
     * @param array<string,mixed> $contract The universal draft.
     * @return array<string,mixed> The settings with the approvals applied.
     */
    public static function apply(array $settings, array $contract): array
    {
        if (!self::isUnsafe($contract)) {
            return $settings;
        }
        $settings['allow_unreviewed_serial_allocator'] = true;
        $settings['format_verified'] = true;
        $settings['format_evidence'] = self::formatEvidence($contract);
        return $settings;
    }

    /**
     * The format evidence an unsafe contract carries.
     *
     * The evidence has to say what was accepted and who accepted it. It is the
     * owner's statement, not a claim that a round trip was verified.
     */
    public static function formatEvidence(array $contract): string
    {
        $stated = self::evidence($contract);
        $sentence = 'Unsafe mode: the owner accepted this item format without a verified binary round trip.';
        if ($stated === '') {
            return $sentence;
        }
        return $sentence . ' Stated by the owner: ' . $stated;
    }

    /**
     * What a mode allows and what it still refuses.
     *
     * @return array{mode:string,allows:list<string>,refuses:list<string>}
     */
    public static function describe(array $contract): array
    {
        if (self::isUnsafe($contract)) {
            return [
                'mode' => self::UNSAFE,
                'allows' => [
                    'The item format is accepted as verified on the owner\'s statement instead of a verified binary round trip.',
                    'The item serial allocator may be used without a reviewed concurrency contract.',
                ],
                'refuses' => [
                    'The contract must still map the real tables and columns of the deployment.',
                    'The item cell width, the byte layout and the 2D packing rules are unchanged.',
                    'The offline-account proof still runs before every write that touches a game row.',
                    'The schema, transaction and write-readiness checks still apply.',
                ],
            ];
        }
        return [
            'mode' => self::SAFE,
            'allows' => [
                'Nothing is accepted on a statement: every approval has to be proven.',
            ],
            'refuses' => [
                'An item format that was not verified against a stored row.',
                'An item serial allocator without a reviewed concurrency contract.',
            ],
        ];
    }
}
