<?php
declare(strict_types=1);
namespace WebEngine\Backend\Game;

/**
 * The approved relationship evidence of one reviewed Gens read.
 *
 * The reviewed Gens contract names the tables, the keys and the rank
 * semantics of a Gens read, but a declaration is not evidence: it does not
 * establish that the selected key is unique, that the joined keys compare
 * alike, or that the installed schema is the one the declaration describes.
 * This object carries the verified evidence and the identity the evidence was
 * verified against, so a reader can refuse a read whose evidence describes
 * another draft, another target or another connection.
 *
 * The approval is evidence, never authorization. The collector stays
 * diagnostic-only, the operator and the channel still authorize the read, and
 * freshness stays unverified.
 */
final class GensReadApproval
{
    /** @var array<string,string> */
    private array $identity;
    /** @var array<string,mixed> */
    private array $evidence;

    /** @param array<string,string> $identity @param array<string,mixed> $evidence */
    private function __construct(array $identity, array $evidence)
    {
        $this->identity = $identity;
        $this->evidence = $evidence;
    }

    /**
     * Build an approval from supplied evidence, verified against the contract.
     *
     * The evidence is verified here, so an approval never carries an
     * unverified claim. Malformed evidence rejects, and evidence that does not
     * satisfy the reviewed requirements rejects instead of producing a partial
     * approval.
     *
     * @param array<string,mixed> $contract The active draft contract.
     * @param array<string,array> $metadata Column metadata by logical connection.
     * @param array<string,mixed> $evidence The supplied key and collation evidence.
     */
    public static function fromEvidence(array $contract, array $metadata, array $evidence): self
    {
        $verification = AutoDraftRuntime::verifyGensReadEvidence($contract, $metadata, $evidence);
        if (($verification['ok'] ?? false) !== true) {
            $errors = $verification['errors'] ?? [];
            $reason = is_array($errors) && $errors !== []
                ? implode(' ', array_map('strval', $errors))
                : 'unknown reason';
            throw new \DomainException('The Gens relationship evidence does not satisfy the reviewed requirements: ' . $reason);
        }
        $identity = [];
        foreach (['contract_revision', 'target', 'connection', 'metadata_revision', 'evidence_revision'] as $field) {
            $value = $verification[$field] ?? null;
            if (!is_string($value) || $value === '') {
                throw new \DomainException('The Gens verification report is incomplete.');
            }
            $identity[$field] = $value;
        }
        return new self($identity, $evidence);
    }

    /**
     * Refuse evidence that belongs to another draft, target or connection.
     *
     * @param array<string,mixed> $envelope The published Gens read authority.
     */
    public function assertAppliesTo(array $envelope): void
    {
        if (($envelope['version'] ?? null) !== 1 || ($envelope['scope'] ?? null) !== 'gens_read_authority') {
            throw new \DomainException('Unsupported Gens read authority.');
        }
        foreach (['contract_revision', 'target', 'connection'] as $field) {
            $value = $envelope[$field] ?? null;
            if (!is_string($value) || !hash_equals($this->identity[$field], $value)) {
                throw new \DomainException('The Gens read approval does not belong to the active draft.');
            }
        }
    }

    /** @return array<string,string> The identity the evidence was verified against. */
    public function identity(): array
    {
        return $this->identity;
    }

    /** @return array<string,mixed> The verified evidence envelope. */
    public function evidence(): array
    {
        return $this->evidence;
    }
}
