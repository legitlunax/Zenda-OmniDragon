<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Discord\LinkFlow;
use WebEngine\Backend\Discord\Links;
use WebEngine\Backend\Discord\Settings;

/**
 * Names the Discord mechanism's operations.
 *
 * The settings own the activation and the client credentials, the link
 * service owns the verified identity and the one-time points award, and the
 * flow owns the authorization state and the verified profile. The gateway
 * repeats none of them and never answers for a missing mechanism.
 */
final class Discord implements DiscordInterface
{
    private ?Settings $settings;
    private ?Links $links;
    private ?LinkFlow $flow;

    public function __construct(?Settings $settings = null, ?Links $links = null, ?LinkFlow $flow = null)
    {
        $this->settings = $settings; $this->links = $links; $this->flow = $flow;
    }

    private function settings(): Settings
    {
        if ($this->settings === null) throw new \LogicException('Discord mechanism is unavailable.');
        return $this->settings;
    }

    private function links(): Links
    {
        if ($this->links === null) throw new \LogicException('Discord mechanism is unavailable.');
        return $this->links;
    }

    private function flow(): LinkFlow
    {
        if ($this->flow === null) throw new \LogicException('Discord mechanism is unavailable.');
        return $this->flow;
    }

    public function configured(): bool
    {
        return $this->settings()->enabled() && $this->settings()->configured();
    }

    public function state(int $id, string $username): array
    {
        return $this->links()->state($id, $username);
    }

    public function begin(int $id, string $username): string
    {
        return (string)$this->flow()->begin($id, $username);
    }

    public function complete(int $id, string $username, array $query): array
    {
        return $this->flow()->complete($id, $username, $query);
    }
}
