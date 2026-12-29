<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Server profiles, drafts, activation and the published authority; the server mode mechanism keeps every rule. */
interface ServerModesInterface
{
    /** The active server profile. */
    public function active(): string;
    /** The server profiles with their saved drafts. */
    public function profiles(): array;
    /** The base adapter of one profile. */
    public function adapter(?string $id = null): array;
    /** Whether one profile supports one capability. */
    public function supports(string $capability, ?string $id = null): bool;
    /** The saved draft of one profile. */
    public function draft(string $id): array;
    /** Save one draft; the mechanism owns the identifier rules, the catalog and the revision lock. */
    public function saveDraft(string $id, string $name, string $base, string $notes, array $mappings, string $revision): void;
    /** Activate one draft; the mechanism owns the review, the compatibility check and the activation. */
    public function activate(string $id, string $revision, callable $metadataFetcher): void;
    /** Discard the draft of one profile and keep the committed profile. */
    public function discardDraft(string $id, string $revision): void;
    /** Delete one draft; the mechanism owns the activation and the default rules. */
    public function deleteDraft(string $id, string $revision): string;
    /** The revision of the stored server profile configuration. */
    public function revision(): string;
    /** The activated draft that publishes the compatibility authority. */
    public function published(): array;
    /** Whether the published authority comes from an activated draft. */
    public function publishedByDraft(): bool;
    /** Configuration readiness only; never implies SQL inspection or write approval. */
    public function commerceSetup(): array;
    /** Prepare an unsaved migration candidate, clearing all inferred approval and mutation switches. */
    public function prepareCommerce(string $revision): array;
    /** Stage explicit reviewed commerce settings in the inactive universal draft. */
    public function stageCommerce(array $commerce, string $revision): array;
    /** Explicit catalog inspection of the staged commerce contract, never runtime activation. */
    public function diagnoseCommerce(string $revision): array;
    /** One-click schema check and disabled staging of an existing reviewed candidate. */
    public function setupCommerce(string $revision): array;
    /** Exact serial fingerprint and trusted-match evidence; never approval or procedure installation. */
    public function prepareSerialContract(string $revision): array;
}
