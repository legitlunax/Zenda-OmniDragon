<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Contracts;
interface CurrencyProviderInterface
{
    public function balance(string $code, string $account, ?string $character = null, bool $lock = false): int;
    public function adjust(string $code, string $account, int $delta, ?string $character = null): int;
    public function definitions(): array;
}
