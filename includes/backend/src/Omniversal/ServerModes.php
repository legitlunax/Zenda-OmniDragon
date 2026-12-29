<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\PublishedAuthority;

/**
 * Names the server mode mechanism's operations.
 *
 * The server mode service owns the registered profiles, the saved drafts, the
 * mapping catalog, the revision lock, the compatibility check and the
 * activation; the draft runtime owns the published contract. The gateway
 * repeats none of them and never answers for a missing server mode mechanism.
 */
final class ServerModes implements ServerModesInterface
{
    private ?\WebEngine\Backend\Game\ServerModes $serverModes;
    private ?AutoDraftRuntime $runtime;
    private ?\WebEngine\Backend\Database\Universal\Commerce\CommerceSetup $commerceSetup;

    public function __construct(?\WebEngine\Backend\Game\ServerModes $serverModes = null, ?AutoDraftRuntime $runtime = null, ?\WebEngine\Backend\Database\Universal\Commerce\CommerceSetup $commerceSetup = null)
    {
        $this->serverModes = $serverModes; $this->runtime = $runtime;
        $this->commerceSetup = $commerceSetup;
    }

    private function serverModes(): \WebEngine\Backend\Game\ServerModes
    {
        if ($this->serverModes === null) throw new \LogicException('Server mode mechanism is unavailable.');
        return $this->serverModes;
    }

    private function runtime(): AutoDraftRuntime
    {
        if ($this->runtime === null) throw new \LogicException('Server mode mechanism is unavailable.');
        return $this->runtime;
    }

    public function active(): string
    {
        return (string)$this->serverModes()->active();
    }

    public function profiles(): array
    {
        return (array)$this->serverModes()->profiles();
    }

    public function adapter(?string $id = null): array
    {
        return (array)$this->serverModes()->adapter($id);
    }

    public function supports(string $capability, ?string $id = null): bool
    {
        return (bool)$this->serverModes()->supports($capability, $id);
    }

    public function draft(string $id): array
    {
        return (array)$this->serverModes()->draft($id);
    }

    public function saveDraft(string $id, string $name, string $base, string $notes, array $mappings, string $revision): void
    {
        $this->serverModes()->saveDraft($id, $name, $base, $notes, $mappings, $revision);
    }

    public function activate(string $id, string $revision, callable $metadataFetcher): void
    {
        $this->serverModes()->activate($id, $revision, $metadataFetcher);
    }

    public function discardDraft(string $id, string $revision): void
    {
        $this->serverModes()->discardDraft($id, $revision);
    }

    public function deleteDraft(string $id, string $revision): string
    {
        return (string)$this->serverModes()->deleteDraft($id, $revision);
    }

    public function revision(): string
    {
        return (string)$this->serverModes()->revision();
    }

    public function published(): array
    {
        return (array)$this->runtime()->active();
    }

    public function publishedByDraft(): bool
    {
        $this->serverModes();
        return PublishedAuthority::isDraft();
    }

    public function commerceSetup(): array
    {
        if ($this->commerceSetup === null) throw new \LogicException('Server mode mechanism is unavailable.');
        return $this->commerceSetup->snapshot();
    }

    public function stageCommerce(array $commerce, string $revision): array
    {
        if ($this->commerceSetup === null) throw new \LogicException('Server mode mechanism is unavailable.');
        return $this->commerceSetup->stage($commerce, $revision);
    }

    public function prepareCommerce(string $revision): array
    {
        if ($this->commerceSetup === null) throw new \LogicException('Server mode mechanism is unavailable.');
        return $this->commerceSetup->prepare($revision);
    }

    public function diagnoseCommerce(string $revision): array
    {
        if ($this->commerceSetup === null) throw new \LogicException('Server mode mechanism is unavailable.');
        return $this->commerceSetup->diagnose($revision);
    }

    public function setupCommerce(string $revision): array
    {
        if ($this->commerceSetup === null) throw new \LogicException('Server mode mechanism is unavailable.');
        return $this->commerceSetup->oneClick($revision);
    }

    public function prepareSerialContract(string $revision): array
    {
        if ($this->commerceSetup === null) throw new \LogicException('Server mode mechanism is unavailable.');
        return $this->commerceSetup->serialContract($revision);
    }
}
