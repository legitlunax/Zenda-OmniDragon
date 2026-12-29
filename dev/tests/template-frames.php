<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);$checks=0;
$check=static function(bool $ok,string $message)use(&$checks):void{if(!$ok)throw new RuntimeException($message);++$checks;};
require $root.'/dev/tools/template-frame-palettes.php';
$contract=require $root.'/dev/tools/template-frame-contract.php';
$seen=[];
foreach($contract as $tier=>$slots)foreach($slots as $slot=>$selectors)foreach(array_filter(explode(',',$selectors)) as $selector){
    $check(!isset($seen[$selector]),'Duplicate frame owner '.$selector);$seen[$selector]=$slot;
}
foreach(['.pp-identity-card','.pr-achievements','.gb-events-card','.server-switch-btn','.commerce-product-inner'] as $selector)$check(($seen[$selector]??'')==='after','Occupied before slot: '.$selector);
foreach(['.armory-slot','.mu-grid-cell','.workshop-grid-cell','.alert','.wg-success'] as $selector)$check(!isset($seen[$selector]),'Functional/nested element decorated: '.$selector);
foreach(['default','game'] as $theme){
    $base=$root.'/templates/'.$theme.'/css';
    $palettes=json_decode(file_get_contents($base.'/palettes.json'),true,512,JSON_THROW_ON_ERROR);
    $combined=file_get_contents($base.'/palettes.css');
    foreach($palettes as $palette){
        $css=file_get_contents($base.'/palettes/'.$palette['id'].'.css');
        $tokens=templateFrameTokens($palette,$base);
        $check(strpos($css,$tokens)!==false,'Stale semantic tokens ('.$theme.'): '.$palette['id']);
        preg_match('/^:root\[data-theme-color="'.preg_quote($palette['id'],'/').'"\]\{(.*?)^\}/ms',$combined,$match);
        $check($css===':root[data-theme-color="'.$palette['id'].'"]{'.$match[1].'}','Split palette differs from fallback ('.$theme.'): '.$palette['id']);
        foreach(['start','end','line','glow','glow-hover','card-start','card-end','card-line','card-glow','control-start','control-end','control-line','control-glow','separator','focus','error','success','warning'] as $token)$check(strpos($css,'--theme-frame-'.$token.':')!==false,'Missing '.$token.' ('.$theme.')');
    }
    $frames=file_get_contents($base.'/components/containers.css');
    $check(strpos($frames,'!important')===false,'Frames must not escalate !important ('.$theme.')');
    $check(strpos($frames,'mask-composite:exclude')!==false&&strpos($frames,'pointer-events:none')!==false,'Missing safe gradient mask ('.$theme.')');
    $check(strpos($frames,'@supports')!==false&&strpos($frames,'border-color:var(--mu-frame-line)')!==false,'Missing solid fallback ('.$theme.')');
    $check(strpos($frames,'prefers-reduced-motion')!==false&&strpos($frames,'forced-colors')!==false,'Missing accessibility alternatives ('.$theme.')');
    $check(!preg_match('/#[a-f0-9]{6}\b/i',$frames),'Palette colors leaked into components ('.$theme.')');
    $check(strpos($frames,'height:2px')===false,'Obsolete top stripe remains ('.$theme.')');
    $check(strpos($frames,'filter:')===false,'Expensive filter in frames ('.$theme.')');
    $styles=file_get_contents($root.'/templates/'.$theme.'/inc/stylesheets.php');
    $check(substr_count($styles,"'components/containers.css'")===1,'Duplicate frame stylesheet load ('.$theme.')');
    $check(strpos($styles,"\$cssFiles[]='components/containers.css'")>strpos($styles,"\$cssFiles[]='components/home-systems.css'"),'Frames must follow route styles ('.$theme.')');
    if($theme==='game'){
        $check(is_file($base.'/game-theme.css'),'Missing game-theme.css');
        $check(strpos($styles,"\$cssFiles[]='game-theme.css'")!==false,'Missing game-theme.css registration');
        $check(strpos($styles,"\$cssFiles[]='components/containers.css'")>strpos($styles,"\$cssFiles[]='game-theme.css'"),'Frames must follow game-theme.css');
    }
}
echo 'PASS: '.$checks.' semantic palette, frame ownership and asset-order checks. No installed bootstrap/HTTP/SQL.'.PHP_EOL;