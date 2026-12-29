<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Definition persistence only. Callers retain authorization, CSRF and confirmation. */
interface CurrencyDefinitionsInterface
{
    public function create(array $definition): void;
    public function update(int $id, array $definition): void;
    public function delete(int $id): void;
}