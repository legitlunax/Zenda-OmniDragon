<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Api;

/**
 * Shared plumbing for the gateways that wrap an existing backend feature.
 *
 * A bound gateway does not reach the database itself. It resolves the service
 * that already owns the persistence and the transaction, normalizes what that
 * service returns into a payload a module can render, and keeps the error
 * boundary from {@see ApiGuard}.
 *
 * The service is resolved once and only on first use, so a module that never
 * opens the VIP store never pays for the VIP store.
 */
abstract class BoundGateway
{
    use ApiGuard;

    /** @var callable():object */
    private $factory;
    private ?object $service = null;
    private string $feature;

    /**
     * @param callable():object $factory Resolves the backend service for this feature.
     */
    public function __construct(callable $factory, string $feature)
    {
        $this->factory = $factory;
        $this->feature = $feature;
    }

    /**
     * The wrapped service, resolved lazily and only once per request.
     *
     * A missing feature is a normal, reportable state: an installation may run
     * without a lottery table, and the module must get a safe message instead
     * of a fatal error.
     */
    protected function service(): object
    {
        if ($this->service === null) {
            try {
                $service = ($this->factory)();
            } catch (CommerceCoreException $error) {
                throw $error;
            } catch (\Throwable $error) {
                throw new CommerceCoreException(
                    CommerceCoreException::UNAVAILABLE,
                    $this->unavailableMessage(),
                    $error
                );
            }
            if (!is_object($service)) {
                throw new CommerceCoreException(
                    CommerceCoreException::UNAVAILABLE,
                    $this->unavailableMessage()
                );
            }
            $this->service = $service;
        }
        return $this->service;
    }

    /** The human sentence a module shows when this feature is not installed. */
    abstract protected function unavailableMessage(): string;

    /** The feature key this gateway was registered under. */
    protected function feature(): string
    {
        return $this->feature;
    }

    /**
     * Cast a legacy value to a positive integer without inventing one.
     *
     * Legacy wallets return strings, nulls and floats for the same concept; a
     * module should not have to know that.
     */
    protected function integer($value, int $default = 0): int
    {
        return is_numeric($value) ? (int)$value : $default;
    }

    /** Drop every key whose value is null, so a payload never carries holes. */
    protected function compact(array $payload): array
    {
        return array_filter($payload, static function ($value): bool {
            return $value !== null;
        });
    }
}
