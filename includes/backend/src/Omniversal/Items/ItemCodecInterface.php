<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal\Items;
interface ItemCodecInterface
{
    public function byteSize(): int;
    public function encode(array $item): string;
    public function decode(string $binary): ?array;
}
