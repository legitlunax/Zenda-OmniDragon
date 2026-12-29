<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

/**
 * Universal Module Trait.
 *
 * Provides current and future modules with standard, schema-agnostic access
 * to game and account databases through discovered, reviewed schema mappings:
 * - 97d / 97k / 99b Classic
 * - Season 6 / Season 8 / SPK
 * - Season 21 Contemporary
 *
 * SDK currency writes repeat fail-closed offline authorization within their
 * transaction. Unsupported or ambiguous mappings are rejected, not certified.
 */
trait UniversalModuleTrait
{
    private ?UniversalDataAccessInterface $universalDataAccess = null;

    /** Explicit injection for modules and isolated fixtures; no installed bootstrap required. */
    public function setUniversalDataAccess(UniversalDataAccessInterface $dataAccess): void
    {
        $this->universalDataAccess = $dataAccess;
    }

    /**
     * Obtain the UniversalDataAccess gateway.
     */
    public function universalDb(): UniversalDataAccessInterface
    {
        if ($this->universalDataAccess !== null) {
            return $this->universalDataAccess;
        }

        if (function_exists('backend')) {
            $b = \backend();
            if (method_exists($b, 'universalSdk')) {
                return $this->universalDataAccess = $b->universalSdk()->data();
            }
            if (method_exists($b, 'universalDb')) {
                return $this->universalDataAccess = $b->universalDb();
            }
        }

        // Fallback to active runtime manager
        $conn = class_exists(\WebEngine\Backend\Database\ConnectionProvider::class)
            ? \WebEngine\Backend\Database\ConnectionProvider::fromRuntimeConstants()
            : null;

        if ($conn !== null) {
            $this->universalDataAccess = new UniversalDataAccess($conn);
            return $this->universalDataAccess;
        }

        throw new \RuntimeException('UniversalDataAccess is not available in the current runtime context.');
    }

    /**
     * Check if a specific feature capability is supported by the active database.
     */
    public function supportsFeature(string $feature, bool $default = false): bool
    {
        return $this->universalDb()->capabilities()->supports($feature, $default);
    }

    /**
     * Enforce that an account is offline before performing gameplay-affecting mutations.
     *
     * @throws \DomainException If the account is online or status evidence is ambiguous
     */
    public function assertAccountOffline(string $account): void
    {
        $this->universalDb()->assertAccountOffline($account);
    }

    /**
     * Safely adjust a player's currency balance with atomic locking and bounds validation.
     */
    public function adjustCurrency(string $account, string $currency, int $delta, ?string $character = null): int
    {
        return $this->universalDb()->adjustCurrencyOffline($account, $currency, $delta, $character);
    }
}

