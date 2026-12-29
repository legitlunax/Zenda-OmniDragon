<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Api;

/**
 * One error boundary for every gateway method.
 *
 * The gateway is the only place that decides what a module is allowed to see
 * when something goes wrong, so the rule is declared once instead of being
 * repeated in every method. The rule itself lives in CommerceFailure, because
 * a page and an HTTP module have to answer the same failure the same way, and
 * they do not both enter through a gateway method.
 */
trait ApiGuard
{
    /**
     * Run one gateway operation behind the shared error boundary.
     *
     * @param callable():mixed $operation
     * @return mixed
     */
    protected function guard(callable $operation, string $errorCode = CommerceCoreException::REJECTED)
    {
        try {
            return $operation();
        } catch (CommerceCoreException $error) {
            throw $error;
        } catch (\DomainException $error) {
            // A business rule. The message is written for the person who acts on it.
            // A rule the player has to act on keeps its identity as well, because
            // the page has to recognise it and not only repeat it.
            $failure = CommerceFailure::classify($error);
            if ($errorCode !== CommerceCoreException::REJECTED) {
                $failure = new CommerceCoreException($errorCode, $failure->getMessage(), $error, $failure->ruleId());
            }
            throw $failure;
        } catch (\InvalidArgumentException $error) {
            throw CommerceFailure::classify($error);
        } catch (\Throwable $error) {
            // An unexpected failure never leaks a driver message, table name or credential.
            throw CommerceFailure::classify($error);
        }
    }
}
