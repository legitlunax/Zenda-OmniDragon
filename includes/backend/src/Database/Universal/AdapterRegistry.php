<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

/**
 * Registry of modular compatibility adapters for specialized MU Online behaviors.
 */
final class AdapterRegistry
{
    /** @var array<string, CompatibilityAdapterInterface> */
    private array $adapters = [];

    public function __construct()
    {
        $this->registerDefaults();
    }

    public function register(CompatibilityAdapterInterface $adapter): void
    {
        $this->adapters[$adapter->id()] = $adapter;
    }

    /**
     * Registered family ids, lowercased.
     *
     * @return array<int, string>
     */
    public function ids(): array
    {
        return array_keys($this->adapters);
    }

    /** Whether a server family has a reviewed adapter. */
    public function has(string $id): bool
    {
        return isset($this->adapters[strtolower(trim($id))]);
    }

    /**
     * Non-throwing lookup for callers that must keep serving reads against an
     * unmapped family. Returns null rather than substituting another emulator.
     */
    public function resolve(string $id): ?CompatibilityAdapterInterface
    {
        return $this->adapters[strtolower(trim($id))] ?? null;
    }

    /**
     * An unmapped family is never silently served by another emulator's adapter.
     * Callers that can degrade safely should use resolve() and report the gap.
     *
     * @throws \DomainException when no reviewed adapter matches
     */
    public function get(string $id): CompatibilityAdapterInterface
    {
        $adapter = $this->resolve($id);
        if ($adapter === null) {
            throw new \DomainException(sprintf(
                'Server family "%s" has no reviewed compatibility adapter. Known families: %s.',
                trim($id),
                implode(', ', $this->ids()) ?: '(none registered)'
            ));
        }
        return $adapter;
    }

    /**
     * @return array<string, CompatibilityAdapterInterface>
     */
    public function all(): array
    {
        return $this->adapters;
    }

    private function registerDefaults(): void
    {
        $this->register($this->createAdapter('xteam', 'MuEmu / XTeam / Louis Standard'));
        $this->register($this->createAdapter('igcn', 'IGCN Standard'));
        $this->register($this->createAdapter('spk', 'SPK / Dense Gens'));
        $this->register($this->createAdapter('custom', 'Custom / Extended Schema'));
        $this->register($this->createAdapter('kayito97k', 'Kayito 0.97k / Classic'));
        $this->register($this->createAdapter('mudevs-s21', 'MUDevs Season 21 Indexed'));
        $this->register($this->createAdapter('igcn-s21', 'IGCN Season 21 Indexed'));
    }

    private function createAdapter(string $id, string $label): CompatibilityAdapterInterface
    {
        return new class($id, $label) implements CompatibilityAdapterInterface {
            private string $id;
            private string $label;

            public function __construct(string $id, string $label)
            {
                $this->id = $id;
                $this->label = $label;
            }

            public function id(): string
            {
                return $this->id;
            }

            public function label(): string
            {
                return $this->label;
            }

            public function normalizeCharacterRow(array $row): array
            {
                return CharacterRowNormalizer::normalize($row);
            }
        };
    }
}

