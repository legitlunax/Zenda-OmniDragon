<?php
/** Rebuild template color tokens and visitor palettes. No database access. */
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$theme=$argv[1]??'default';
if(strcasecmp($theme,'GlobalMu')===0){require __DIR__.'/globalmu-palettes.php';exit;}
if(!preg_match('/^[a-zA-Z0-9_-]+$/D',$theme))throw new InvalidArgumentException('Invalid template.');
$options=array_slice($argv,2);
$splitOnly=in_array('--split-only',$options,true);
require_once __DIR__.'/template-frame-palettes.php';

/**
 * Write one stylesheet per color scheme. The split is taken from the
 * generated file so the per scheme files always match it, and a page only has
 * to load the scheme it displays instead of the whole catalog.
 */
function splitPaletteStylesheet(string $css,string $directory):int {
    if(!is_dir($directory))mkdir($directory,0755,true);
    $written=0;
    if(!preg_match_all('/^:root\[data-theme-color="([a-z][a-z0-9_-]*)"\]\{(.*?)^\}$/ms',$css,$matches,PREG_SET_ORDER))return 0;
    foreach($matches as $match){
        $name=$match[1];
        if(!preg_match('/^[a-z][a-z0-9_-]*$/D',$name))continue;
        $body=$match[2];
        file_put_contents($directory.'/'.$name.'.css',':root[data-theme-color="'.$name.'"]{'.$body.'}');
        ++$written;
    }
    return $written;
}

$root=dirname(__DIR__,2).'/templates/'.$theme.'/css';
if(!is_dir($root))throw new RuntimeException('Template CSS directory missing.');
if(in_array('--frames-only',$options,true)){
    templateWriteFramePalettes($root);
    echo splitPaletteStylesheet(file_get_contents($root.'/palettes.css'),$root.'/palettes')." semantic frame palettes rebuilt without recoloring source stylesheets.\n";
    exit;
}
if($splitOnly) {
    // Split the stylesheet that is deployed. No source file is rewritten.
    $paletteFile=$root.'/palettes.css';
    if(!is_file($paletteFile))throw new RuntimeException('The generated palette stylesheet is missing.');
    $count=splitPaletteStylesheet(file_get_contents($paletteFile),$root.'/palettes');
    echo $count." color schemes split into $root/palettes.\n";
    exit;
}
function paletteHsl(array $rgb):array {
    [$r,$g,$b]=array_map(static function($v){return $v/255;},$rgb);
    $max=max($r,$g,$b);$min=min($r,$g,$b);$delta=$max-$min;$l=($max+$min)/2;
    if($delta==0)return [0,0,$l];
    $s=$delta/(1-abs(2*$l-1));
    if($max==$r)$h=fmod(($g-$b)/$delta,6);
    elseif($max==$g)$h=($b-$r)/$delta+2;
    else $h=($r-$g)/$delta+4;
    return [fmod($h*60+360,360),$s,$l];
}
function paletteRgb(float $h,float $s,float $l):array {
    $c=(1-abs(2*$l-1))*$s;$x=$c*(1-abs(fmod($h/60,2)-1));$m=$l-$c/2;
    if($h<60)$rgb=[$c,$x,0];elseif($h<120)$rgb=[$x,$c,0];elseif($h<180)$rgb=[0,$c,$x];
    elseif($h<240)$rgb=[0,$x,$c];elseif($h<300)$rgb=[$x,0,$c];else $rgb=[$c,0,$x];
    return array_map(static function($v)use($m){return (int)round(($v+$m)*255);},$rgb);
}
$tokens=[];$changed=0;
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS)) as $file){
    $path=str_replace('\\','/',$file->getPathname());
    if($file->getExtension()!=='css'||preg_match('~/(?:vendor|admin|palettes)/~',$path)||basename($path)==='palettes.css'||basename($path)==='bootstrap.css')continue;
    $source=file_get_contents($path);
    // Restore our fallbacks first so rebuilding is idempotent.
    $source=preg_replace('/var\(--theme-color-[a-f0-9]+,\s*(#[a-f0-9]+|rgba?\([^)]*\))\)/i','$1',$source);
    // Leave asset URLs, quoted strings and comments untouched.
    $parts=preg_split('~(/\*.*?\*/|url\(.*?\)|"(?:\\\\.|[^"\\\\])*"|\x27(?:\\\\.|[^\x27\\\\])*\x27)~s',$source,-1,PREG_SPLIT_DELIM_CAPTURE);
    foreach($parts as $index=>&$part){
        if($index%2)continue;
        $part=preg_replace_callback('/(?<![a-zA-Z0-9_-])(?:\#(?:[a-f0-9]{8}|[a-f0-9]{6}|[a-f0-9]{4}|[a-f0-9]{3})(?![a-zA-Z0-9_-])|rgba?\(\s*\d+(?:\.\d+)?\s*,\s*\d+(?:\.\d+)?\s*,\s*\d+(?:\.\d+)?\s*(?:,\s*[\d.]+\s*)?\))/i',static function($match)use(&$tokens){
            $literal=$match[0];$alpha=1.0;
            if($literal[0]==='#'){
                $hex=substr($literal,1);
                if(strlen($hex)<=4)$hex=implode('',array_map(static function($v){return $v.$v;},str_split($hex)));
                $rgb=[hexdec(substr($hex,0,2)),hexdec(substr($hex,2,2)),hexdec(substr($hex,4,2))];
                if(strlen($hex)===8)$alpha=hexdec(substr($hex,6,2))/255;
            }else{
                preg_match_all('/[\d.]+/',$literal,$values);$rgb=array_map('intval',array_slice($values[0],0,3));
                if(isset($values[0][3]))$alpha=(float)$values[0][3];
            }
            [$h,$s,$l]=paletteHsl($rgb);
            // Preserve semantic danger/success colors and warm item rarity colors.
            if($s>.18 && ($h<185||$h>285))return $literal;
            $key=sprintf('%02x%02x%02x',$rgb[0],$rgb[1],$rgb[2]).dechex((int)round($alpha*255));
            $tokens[$key]=[$h,$s,$l,$alpha,$literal,$rgb];
            return 'var(--theme-color-'.$key.','.$literal.')';
        },$part);
    }
    unset($part);$result=implode('',$parts);
    if($result!==file_get_contents($path)){file_put_contents($path,$result);++$changed;}
}
$palettes=json_decode(file_get_contents($root.'/palettes.json'),true,64,JSON_THROW_ON_ERROR);
// The Material Color Utilities engine owns every colour decision: the seeds
// are read in Material's HCT space, every token keeps its perceptual tone and
// the scheme roles are the ones Material publishes for that seed.
$material=templateMaterialPalette($root,$palettes,$tokens);
$css="/* Generated by dev/tools/template-palettes.php from palettes.json with the Material Color Utilities engine. */\n";
foreach($palettes as $palette){
    $name=$palette['id'];$hue=(float)$palette['hue'];$mode=$palette['mode'];
    if(!preg_match('/^[a-z][a-z0-9_-]*$/D',$name)||$hue<0||$hue>=360)throw new RuntimeException('Invalid palette definition.');
    $generated=$material['palettes'][$name]??null;
    if(!is_array($generated))throw new RuntimeException('Missing generated palette: '.$name);
    $block='';
    $block.=':root[data-theme-color="'.$name.'"]{'."\n";
    $logoFilter='none';
    if($mode==='light')$logoFilter='grayscale(1) brightness(1.7)';
    elseif($mode==='dark')$logoFilter='grayscale(1) brightness(.75) contrast(1.15)';
    elseif($mode==='neutral')$logoFilter='grayscale(1) brightness(1.3)';
    elseif($mode!=='original')$logoFilter='hue-rotate('.($hue-210).'deg)';
    $block.='--theme-logo-filter:'.$logoFilter.";\n";
    $block.='--theme-button-text:'.($generated['buttonText']??'#ffffff').";\n";
    foreach(($generated['colors']??array()) as $key=>$value)$block.='--theme-color-'.$key.':'.$value.";\n";
    foreach(($generated['frames']??array()) as $key=>$value)$block.='--theme-frame-'.$key.':'.$value.";\n";
    foreach(($generated['roles']??array()) as $role=>$value)$block.='--md-sys-color-'.strtolower(preg_replace('/([a-z0-9])([A-Z])/','$1-$2',$role)).':'.$value.";\n";
    $block.="}\n";
    $css.=$block;
}
file_put_contents($root.'/palettes.css',$css);
// The generated tokens are the one source the frames tool and the tests read.
$generatedTokens=array();
foreach($palettes as $palette){
    $generatedTokens[$palette['id']]=array(
        'frames'=>$material['palettes'][$palette['id']]['frames']??array(),
        'roles'=>$material['palettes'][$palette['id']]['roles']??array());
}
file_put_contents($root.'/palette-tokens.json',json_encode(array('generated_by'=>'dev/tools/material-palette.mjs','palettes'=>$generatedTokens),JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL);
$css=file_get_contents($root.'/palettes.css');
// Each color scheme is also written on its own so a page loads only the
// scheme it shows instead of the whole catalog.
$split=splitPaletteStylesheet($css,$root.'/palettes');
echo count($tokens)." color tokens; $changed template stylesheets updated; $split color schemes split. Palettes rebuilt for $theme.\n";
