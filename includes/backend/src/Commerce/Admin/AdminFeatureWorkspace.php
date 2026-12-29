<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Admin;

use WebEngine\Backend\Commerce\Api\CommerceCoreException;

/**
 * A Commerce Core section that points at a feature that keeps its own editor.
 *
 * The VIP store, community rewards, the lottery and gift codes each ship a
 * complete, battle-tested AdminCP screen with its own validation, its own assets
 * and years of behaviour behind it. Re-implementing those panels inside
 * Commerce Core would create a second, thinner copy of every rule, which is
 * exactly the duplication this project is removing.
 *
 * So this workspace does not re-implement anything. It is the front door: it
 * reports the live state through the gateway, and it links to the editor that
 * already exists. When an editor is genuinely ready to move, it moves; until
 * then there is one implementation, not two.
 */
class AdminFeatureWorkspace extends FeatureWorkspace
{
    /** @var array<string,string> */
    private array $config;

    /**
     * @param array<string,string> $config module and label describing the editor
     *   this section fronts.
     * @param callable|null $apiProvider how this deployment reaches the
     *   Commerce Core gateway.
     */
    public function __construct($core, array $config = [], ?callable $apiProvider = null)
    {
        parent::__construct($core, $apiProvider);
        $this->config = $config;
    }

    /** No sub-navigation: the editor keeps its own. */
    public static function tabs(): array { return ['overview' => 'Overview']; }

    public static function actionKey(): string { return 'feature_action'; }

    /** The AdminCP module that owns this feature's editor. */
    public function editorModule(): string
    {
        return (string)($this->config['module'] ?? '');
    }

    /** The human label of that editor. */
    public function editorLabel(): string
    {
        return (string)($this->config['label'] ?? 'the feature editor');
    }

    public function view(string $tab, array $query = [], array $input = []): array
    {
        return [
            'tab' => $tab,
            'tabs' => self::tabs(),
            'module' => $this->editorModule(),
            'label' => $this->editorLabel(),
            'blurb' => (string)($this->config['blurb'] ?? ''),
            'status' => $this->status(),
        ];
    }

    /**
     * Nothing is dispatched here.
     *
     * A feature section that only links must not claim a form key, or it could
     * intercept a post that belongs to the editor it points at.
     */
    public function dispatch(array $input, string $actor, string $ip): array
    {
        throw new \DomainException('This section is a launcher; use the feature editor to make changes.');
    }

    /**
     * The live state of the feature, read through the gateway.
     *
     * A feature that is off, missing or broken reports the reason instead of
     * failing the page, because Commerce Core must never be the reason an
     * administrator cannot reach the editor.
     *
     * @return array<string,mixed>
     */
    private function status(): array
    {
        $feature = (string)($this->config['feature'] ?? '');
        // The feature is named by the deployment's own configuration, so it
        // is checked against the features this panel fronts instead of being
        // called by whatever the name happens to be.
        if (!in_array($feature, ['store','rewards','lottery','giftCodes'], true)) {
            return ['available' => false, 'detail' => 'This feature is not available on this installation.'];
        }
        $api = $this->safely(function () { return $this->api(); });
        if (!is_object($api)) return ['available' => false, 'detail' => 'Commerce Core is unavailable.'];
        try {
            $probe = $api->{$feature}();
        } catch (CommerceCoreException $error) {
            return ['available' => false, 'detail' => $error->getMessage()];
        } catch (\Throwable $error) {
            return ['available' => false, 'detail' => 'This feature is temporarily unavailable.'];
        }
        $state = ['available' => true, 'feature' => $feature];
        foreach (['isActive', 'installed', 'enabled'] as $method) {
            if (!method_exists($probe, $method)) continue;
            try {
                $state[strtolower($method === 'isActive' ? 'active' : $method)] = (bool)$probe->{$method}();
            } catch (\Throwable $error) {
                $state[strtolower($method === 'isActive' ? 'active' : $method)] = null;
            }
        }
        return $state;
    }
}
