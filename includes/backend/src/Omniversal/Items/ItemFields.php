<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal\Items;

/** Canonical, bounded values. Serials stay decimal strings even on 32-bit PHP. */
final class ItemFields
{
    public static function normalize(array $item, int $maxIndex = 511, int $maxLevel = 15, int $serialBytes = 4): array
    {
        $defaults = ['level'=>0,'durability'=>0,'serial'=>'0','skill'=>false,'luck'=>false,
            'additional'=>0,'excellent'=>0,'ancient'=>0,'harmony'=>0,'option380'=>false,'sockets'=>[]];
        foreach ($item as $key=>$value) if (!in_array($key, array_merge(['group','index','raw'], array_keys($defaults)), true)) {
            throw new \DomainException('An item property is not represented by this codec.');
        }
        $item = array_replace($defaults, $item);
        foreach (['group'=>15,'index'=>$maxIndex,'level'=>$maxLevel,'durability'=>255,'additional'=>7,
            'excellent'=>63,'ancient'=>255,'harmony'=>255] as $key=>$maximum) {
            if (!isset($item[$key]) || !is_int($item[$key]) || $item[$key] < 0 || $item[$key] > $maximum) {
                throw new \DomainException('An item property exceeds the selected format bounds.');
            }
        }
        foreach (['skill','luck','option380'] as $key) if (!is_bool($item[$key])) throw new \DomainException('Item flags must be booleans.');
        if (!is_string($item['serial']) || !preg_match('/^(0|[1-9][0-9]{0,19})$/D', $item['serial'])) throw new \DomainException('The item serial must be an unsigned decimal string.');
        self::decimalToBytes($item['serial'], $serialBytes);
        if (!is_array($item['sockets']) || ($item['sockets'] !== [] && count($item['sockets']) !== 5)
            || array_values($item['sockets']) !== $item['sockets']) throw new \DomainException('Exactly five socket bytes are required.');
        foreach ($item['sockets'] as $socket) if (!is_int($socket) || $socket < 0 || $socket > 255) throw new \DomainException('Invalid socket byte.');
        if (array_key_exists('raw',$item) && !is_string($item['raw'])) throw new \DomainException('Invalid original item bytes.');
        return $item;
    }

    public static function noModernOptions(array $item): void
    {
        if ($item['ancient'] !== 0 || $item['harmony'] !== 0 || $item['option380'] || ($item['sockets'] !== [] && $item['sockets'] !== array_fill(0,5,255))) {
            throw new \DomainException('Modern item options are unavailable in the classic format.');
        }
    }
    /**
     * The five socket bytes of a socket list.
     *
     * A catalogue stores the sockets of an item as a comma separated list of
     * the socket options it carries, and an empty list means "no sockets".
     * The codec speaks five bytes, where 255 is an empty socket, so a list
     * that names fewer options is padded with empty sockets and a list that
     * names more than five is cut to the five the format carries.
     *
     * @param mixed $value a comma separated list, or an array of bytes.
     * @return array<int,int>
     */
    public static function socketBytes($value): array
    {
        $bytes = [];
        if (is_array($value)) {
            foreach ($value as $byte) {
                if (!is_numeric($byte)) continue;
                $number = (int)$byte;
                if ($number < 0 || $number > 255) continue;
                $bytes[] = $number;
            }
        } else {
            $text = trim((string)$value);
            if ($text !== '') {
                foreach (explode(',', $text) as $part) {
                    $part = trim($part);
                    if ($part === '' || !preg_match('/\A[0-9]{1,3}\z/D', $part)) continue;
                    $byte = (int)$part;
                    if ($byte > 255) continue;
                    $bytes[] = $byte;
                }
            }
        }
        if ($bytes === []) return [];
        if (count($bytes) > 5) $bytes = array_slice($bytes, 0, 5);
        while (count($bytes) < 5) $bytes[] = 255;
        return array_values($bytes);
    }

    public static function decimalToBytes(string $decimal, int $bytes): string
    {
        if (!preg_match('/^(0|[1-9][0-9]{0,19})$/D', $decimal) || $bytes < 1 || $bytes > 8) throw new \DomainException('Invalid item serial.');
        $result = '';
        for ($i=0; $i<$bytes; $i++) {
            $quotient=''; $remainder=0;
            for ($j=0,$length=strlen($decimal); $j<$length; $j++) {
                $value=$remainder*10+(ord($decimal[$j])-48); $digit=intdiv($value,256); $remainder=$value%256;
                if ($quotient!=='' || $digit!==0) $quotient.=(string)$digit;
            }
            $result=chr($remainder).$result; $decimal=$quotient===''?'0':$quotient;
        }
        if ($decimal!=='0') throw new \DomainException('The serial exceeds the selected format width.');
        return $result;
    }

    public static function bytesToDecimal(string $binary): string
    {
        $decimal='0';
        for ($i=0,$length=strlen($binary); $i<$length; $i++) {
            $carry=ord($binary[$i]); $next='';
            for ($j=strlen($decimal)-1; $j>=0; $j--) { $value=(ord($decimal[$j])-48)*256+$carry; $next=(string)($value%10).$next; $carry=intdiv($value,10); }
            while($carry>0){ $next=(string)($carry%10).$next; $carry=intdiv($carry,10); }
            $decimal=ltrim($next,'0'); if($decimal==='')$decimal='0';
        }
        return $decimal;
    }

    public static function bytes(string $binary,int $expected):array
    {
        if (strlen($binary)!==$expected) throw new \DomainException('The item byte length does not match its codec.');
        return array_values(unpack('C*',$binary));
    }
}
