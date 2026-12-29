<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Configured currency operations; consumers authorize before resolving or invoking. */
interface PlayerCurrencyAdjustmentInterface
{
    /** Metadata diagnostics only; never a permission or readiness grant. */
    public function inspectConfiguration(int $id): array;
    /** Resolve the exact configured identifier; atomically update balance and history. */
    public function adjust(int $configId, string $identifier, int $amount, string $operation, string $staff): void;
}