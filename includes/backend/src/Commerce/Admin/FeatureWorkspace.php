<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Admin;

use WebEngine\Backend\Commerce\Api\CommerceCoreAPI;
use WebEngine\Backend\Commerce\Api\CommerceCoreException;

/**
 * Shared plumbing for every Commerce Core feature tab.
 *
 * A feature tab is administration, not a second implementation. It reads and
 * writes through the same CommerceCoreAPI the player screens use, so a price
 * edited here and a price shown there are the same value, and there is exactly
 * one place that knows how a reward is delivered.
 *
 * The base owns the three things every tab repeated: resolving the gateway,
 * resolving the sub-tab, and turning a gateway failure into one safe message.
 */
abstract class FeatureWorkspace
{
    // The rule for an irreversible action is declared once, so every screen
    // that deletes something asks for the same confirmation.
    use \WebEngine\Backend\Commerce\Maintenance\ConfirmsIrreversibleActions;

    /** @var object Commerce Core bootstrap facade. */
    protected $core;
    private ?CommerceCoreAPI $api = null;
    /** @var callable():CommerceCoreAPI|null */
    private $apiProvider;

    /**
     * @param object $core the Commerce Core facade
     * @param callable|null $apiProvider how this deployment reaches the
     *   Commerce Core gateway. The default is the backend kernel, because the
     *   kernel is the only place that knows which optional features this
     *   installation binds. A deployment that owns its own container hands
     *   the resolver in, so the section never reaches for a global.
     */
    public function __construct($core, ?callable $apiProvider = null)
    {
        $this->core = $core;
        $this->apiProvider = $apiProvider;
    }

    /** Sub-tabs of this feature, in navigation order. */
    abstract public static function tabs(): array;

    /** The form key that routes a mutation to this feature. */
    abstract public static function actionKey(): string;

    /**
     * Resolve a sub-tab, falling back to the first one.
     *
     * An unknown value is not an error here: a stale bookmark should land on
     * the overview instead of a failure page.
     */
    public static function tab($value): string
    {
        $value = is_string($value) ? $value : '';
        // Late static binding: the subclass owns the sub-tabs, not the base.
        $tabs = static::tabs();
        return isset($tabs[$value]) ? $value : (string)array_key_first($tabs);
    }

    /**
     * The bound gateway.
     *
     * The kernel service is used rather than the bootstrap facade because the
     * kernel attaches the feature gateways on first resolution.
     */
    protected function api(): CommerceCoreAPI
    {
        if ($this->api === null) {
            $this->api = $this->resolveApi();
        }
        return $this->api;
    }

    /**
     * The gateway this section reads and writes through.
     *
     * The deployment hands the resolver in when it owns the container, so the
     * section and the page that opened it share one Commerce Core instance.
     * Otherwise the kernel is asked, because the kernel is the only place
     * that knows which optional features this installation binds.
     */
    private function resolveApi(): CommerceCoreAPI
    {
        if ($this->apiProvider !== null) {
            $api = ($this->apiProvider)();
            if ($api instanceof CommerceCoreAPI) return $api;
            // The deployment answered with something this panel cannot use.
            // Reaching for the global gateway instead would silently ignore
            // the answer, so the panel reports the mismatch instead.
            throw new \DomainException('The Commerce Core gateway this deployment provided cannot be used by the administration panel.');
        }
        return \WebEngine\Backend\Kernel::instance($this->coreRoot())->services()->get('commerce.api');
    }

    /** Commerce Core install root. */
    protected function coreRoot(): string
    {
        if (is_object($this->core) && method_exists($this->core, 'root')) {
            return rtrim((string)$this->core->root(), '/\\');
        }
        throw new \DomainException('Commerce Core install root is unavailable.');
    }

    /**
     * Read the data one sub-tab renders.
     *
     * @param array<string,mixed> $input the request that produced this view,
     *   when the request was a mutation. A section that refuses an input
     *   uses it to hand the operator back what they typed.
     * @return array<string,mixed>
     */
    abstract public function view(string $tab, array $query = [], array $input = []): array;

    /**
     * Perform one mutation.
     *
     * @return array<string,mixed>
     */
    abstract public function dispatch(array $input, string $actor, string $ip): array;

    /**
     * Run one gateway call and return its payload.
     *
     * A feature that is switched off, not installed or temporarily broken must
     * still render its tab, so a failure becomes an empty page with a reason
     * instead of a fatal error.
     *
     * @param callable():mixed $operation
     * @return mixed
     */
    protected function safely(callable $operation, $fallback = null)
    {
        try {
            return $operation();
        } catch (CommerceCoreException $error) {
            return is_array($fallback) ? $fallback + ['unavailable' => $error->getMessage()] : $fallback;
        } catch (\Throwable $error) {
            return is_array($fallback) ? $fallback + ['unavailable' => $this->unavailableMessage()] : $fallback;
        }
    }

    /** The human sentence shown when this feature cannot be read. */
    protected function unavailableMessage(): string
    {
        return 'This commerce feature is temporarily unavailable.';
    }

    /**
     * Confirm an irreversible action.
     *
     * A destructive admin action posts an explicit confirmation flag, exactly
     * like the rest of the AdminCP.
     */
    protected function confirm(array $input): void
    {
        $this->requireConfirmation($input);
    }

    /**
     * Render the sub-navigation for a feature tab.
     *
     * @param array<string,string> $tabs
     */
    protected static function subnav(string $base, string $queryKey, array $tabs, string $active): string
    {
        $html = '<nav class="commerce-tabs nav nav-pills flex-wrap mb-3" aria-label="Sections">';
        foreach ($tabs as $key => $label) {
            $url = $base . '&amp;' . $queryKey . '=' . rawurlencode($key);
            $html .= '<a class="nav-link' . ($key === $active ? ' active' : '')
                . '" href="' . htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"'
                . ($key === $active ? ' aria-current="page"' : '') . '>'
                . htmlspecialchars((string)$label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</a>';
        }
        return $html . '</nav>';
    }
}
