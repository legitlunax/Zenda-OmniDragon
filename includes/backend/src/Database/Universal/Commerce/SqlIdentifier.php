<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce;
final class SqlIdentifier
{
    public static function quote(string $value): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $value)) throw new \DomainException('Invalid commerce schema identifier.');
        return '['.$value.']';
    }
    public static function database(string $value): string
    {
        if ($value === '' || strlen($value)>128 || preg_match('/[\x00-\x1f\x7f]/', $value)) throw new \DomainException('Invalid commerce database mapping.');
        return '['.str_replace(']', ']]', $value).']';
    }
    public static function account(string $value): void
    {
        if (!preg_match('/^[A-Za-z0-9_]{1,10}$/D', $value)) throw new \DomainException('Invalid commerce account.');
    }
    public static function character(string $value): void
    {
        $value = trim($value);
        if ($value === '' || strlen($value)>32 || preg_match('/[\x00-\x1f\x7f]/', $value)) throw new \DomainException('Invalid commerce character.');
    }
    public static function integer($value, int $maximum = PHP_INT_MAX): int
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^(?:0|[1-9][0-9]*)$/D', (string)$value)) throw new \DomainException('Invalid commerce numeric value.');
        $limit = (string)$maximum;
        if (strlen((string)$value)>strlen($limit) || (strlen((string)$value)===strlen($limit) && strcmp((string)$value,$limit)>0)) throw new \DomainException('Commerce numeric value exceeds its limit.');
        return (int)$value;
    }
}
