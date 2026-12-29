<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce;

/** Lexical conversion, not interpolation. Values remain native prepared bindings. */
final class ParameterBindings
{
    /** PDO_ODBC sends longer character parameters through the failing long-data path (HY010). */
    private const ODBC_CHUNK=4000;

    /**
     * PDO_ODBC asks SQLDescribeParam for each marker. Markers inside expressions such as
     * CONVERT(varbinary(max),?,2) or COALESCE(?,0) are described wrongly, strings above 4000
     * characters fail, non-ASCII text is transcoded through the ANSI code page and 64-bit integers
     * or booleans are rejected. Every value therefore receives an explicit, chunked SQL type.
     * Only fixed SQL fragments are generated; every value remains a bound parameter.
     */
    public static function odbcTyped($value):array
    {
        if($value===null)return ['NULL',[]];
        if(is_bool($value))return ['CAST(CAST(? AS varchar(1)) AS bit)',[$value?'1':'0']];
        if(is_int($value)){
            if($value>=-2147483648&&$value<=2147483647)return ['CAST(? AS int)',[$value]];
            return ['CAST(CAST(? AS varchar(20)) AS bigint)',[(string)$value]];
        }
        if(is_float($value)){
            if(!is_finite($value))throw new \InvalidArgumentException('Invalid commerce SQL binding.');
            return ['CAST(CAST(? AS varchar(40)) AS float)',[sprintf('%.17G',$value)]];
        }
        if(!is_string($value))throw new \InvalidArgumentException('Invalid commerce SQL binding.');
        if(preg_match('/[^\x00-\x7F]/',$value)){
            if(!mb_check_encoding($value,'UTF-8'))throw new \InvalidArgumentException('Commerce SQL text must be UTF-8.');
            // ASCII hex of UTF-16LE is independent of the ODBC client code page.
            [$hex,$chunks]=self::odbcChunks(bin2hex(mb_convert_encoding($value,'UTF-16LE','UTF-8')));
            return ['CONVERT(nvarchar(max),CONVERT(varbinary(max),'.$hex.',2))',$chunks];
        }
        if(strlen($value)<=self::ODBC_CHUNK)return ['CAST(? AS varchar('.self::ODBC_CHUNK.'))',[$value]];
        return self::odbcChunks($value);
    }

    private static function odbcChunks(string $ascii):array
    {
        $chunks=$ascii===''?['']:str_split($ascii,self::ODBC_CHUNK);
        $typed='CAST(? AS varchar('.self::ODBC_CHUNK.'))';
        // varchar(max) on the first operand prevents the 8000-character concatenation limit.
        $sql='(CONVERT(varchar(max),'.$typed.')'.str_repeat('+'.$typed,count($chunks)-1).')';
        return [$sql,$chunks];
    }

    /** @param callable|null $expand Optional transport typing: value => [SQL fragment, bindings]. */
    public static function normalize(string $sql,array $params,?callable $expand=null):array
    {
        $named=[];$positional=[];$namedInput=false;$positionalInput=false;
        foreach($params as $key=>$value){
            if(!is_scalar($value)&&$value!==null)throw new \InvalidArgumentException('Invalid commerce SQL binding.');
            if(is_int($key)){$positionalInput=true;$positional[$key]=$value;}
            elseif(is_string($key)){
                $namedInput=true;$name=ltrim($key,':');
                if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D',$name)||array_key_exists($name,$named))throw new \InvalidArgumentException('Invalid commerce named binding.');
                $named[$name]=$value;
            }else throw new \InvalidArgumentException('Invalid commerce SQL binding.');
        }
        if($namedInput&&$positionalInput)throw new \InvalidArgumentException('Mixed commerce SQL bindings are unsupported.');
        if($positionalInput&&array_keys($positional)!==range(0,count($positional)-1))throw new \InvalidArgumentException('Commerce positional bindings must be consecutive.');
        $output='';$bindings=[];$used=[];$mode=null;$length=strlen($sql);$index=0;
        for($i=0;$i<$length;$i++){
            $char=$sql[$i];$next=$i+1<$length?$sql[$i+1]:'';
            if($char==="'"||$char==='"'||$char==='['){
                $end=$char==='['?']':$char;$output.=$char;$closed=false;
                for($i++;$i<$length;$i++){
                    $output.=$sql[$i];
                    if($sql[$i]===$end){if($i+1<$length&&$sql[$i+1]===$end){$output.=$sql[++$i];continue;}$closed=true;break;}
                }
                if(!$closed)throw new \InvalidArgumentException('Unterminated commerce SQL literal.');
                continue;
            }
            if($char==='-'&&$next==='-'){
                for(;$i<$length;$i++){$output.=$sql[$i];if($sql[$i]==="\n")break;}continue;
            }
            if($char==='/'&&$next==='*'){
                $depth=1;$output.='/*';$i+=2;
                for(;$i<$length;$i++){
                    $pair=substr($sql,$i,2);
                    if($pair==='/*'){$depth++;$output.=$pair;$i++;continue;}
                    if($pair==='*/'){$depth--;$output.=$pair;$i++;if($depth===0)break;continue;}
                    $output.=$sql[$i];
                }
                if($depth!==0)throw new \InvalidArgumentException('Unterminated commerce SQL comment.');continue;
            }
            if($char===':'&&$next===':'){$output.='::';$i++;continue;}
            if($char===':'&&preg_match('/[A-Za-z_]/',$next)){
                if($mode==='positional'||$positionalInput)throw new \InvalidArgumentException('Mixed commerce SQL placeholders are unsupported.');$mode='named';$name='';
                for($i++;$i<$length&&preg_match('/[A-Za-z0-9_]/',$sql[$i]);$i++)$name.=$sql[$i];$i--;
                if(!array_key_exists($name,$named))throw new \InvalidArgumentException('A commerce named binding is missing.');
                $val=$named[$name];$used[$name]=true;
                $isParam=(bool)preg_match('/@[A-Za-z0-9_]+\s*=\s*$/D',$output);
                if($expand!==null&&!$isParam){
                    [$frag,$parts]=$expand($val);
                    $output.=$frag;
                    foreach($parts as $p)$bindings[]=$p;
                }else{
                    $bindings[]=$val;$output.='?';
                }
                continue;
            }
            if($char==='?'){
                if($mode==='named'||$namedInput)throw new \InvalidArgumentException('Mixed commerce SQL placeholders are unsupported.');$mode='positional';
                if(!array_key_exists($index,$positional))throw new \InvalidArgumentException('A commerce positional binding is missing.');
                $val=$positional[$index++];
                $isParam=(bool)preg_match('/@[A-Za-z0-9_]+\s*=\s*$/D',$output);
                if($expand!==null&&!$isParam){
                    [$frag,$parts]=$expand($val);
                    $output.=$frag;
                    foreach($parts as $p)$bindings[]=$p;
                }else{
                    $bindings[]=$val;$output.='?';
                }
                continue;
            }
            $output.=$char;
        }
        if(count($used)!==count($named)||$index!==count($positional))throw new \InvalidArgumentException('Unused commerce SQL bindings are unsupported.');
        return [$output,$bindings];
    }
}
