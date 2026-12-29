<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Persistence;

final class Sql
{
    public static function identifier(string $name): string
    {
        if(!preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,127}\z/D',$name))throw new \DomainException('Invalid SQL identifier.');
        return '['.$name.']';
    }
    public static function table(string $schema,string $name): string{return self::identifier($schema).'.'.self::identifier($name);}
    public static function json(array $value): string{return json_encode($value,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}
    public static function decode($value): array
    {
        $raw = (string)$value;
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $raw)) {
            $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $raw);
            $recovered = json_decode((string)$cleaned, true, 32);
            if (is_array($recovered)) return $recovered;
        }
        $result = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($result)) throw new \RuntimeException('Stored Core data is invalid.');
        return $result;
    }
    public static function account(string $account): string
    {
        if($account===''||strlen($account)>10||preg_match('/[^A-Za-z0-9_]/D',$account))throw new \DomainException('Invalid account identity.');
        return $account;
    }
    public static function text(string $value,int $maximum,string $label): string
    {
        if($value===''||strlen($value)>$maximum||preg_match('/[\x00-\x1f\x7f]/',$value))throw new \DomainException('Invalid '.$label.'.');return $value;
    }
}
