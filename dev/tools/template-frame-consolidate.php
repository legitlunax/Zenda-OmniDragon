<?php
/** One-time, idempotent retirement of the old top-stripe and border overrides. */
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2).'/templates/default/css';$changed=0;
$files=['global-blue.css','modules.css','item-market.css','footer-blue.css','site-experience.css','newrankings.css','components/hall-of-fame.css','muex-theme.css'];
foreach($files as $name){
    $path=$root.'/'.$name;$source=file_get_contents($path);
    $result=preg_replace_callback('/([^{}]+)\{([^{}]*)\}/s',static function(array $m)use($name):string{
        $selector=trim(preg_replace('~/\*.*?\*/~s','',$m[1]));$body=$m[2];
        if($name==='footer-blue.css'&&$selector==='.zf-brand:before,.zf nav:before')return '';
        if($name==='newrankings.css'&&$selector==='.nr-hero:after')return '';
        if($name==='components/hall-of-fame.css'&&$selector==='.nr-fame .hof-hero:after')return '';
        if($name==='muex-theme.css'&&$selector==='.server-switch-btn::before')return '';
        // Retire only paint overrides owned by the new shared frame layer.
        $paint=false;
        if($name==='global-blue.css'&&in_array($selector,[
            '.panel,.card,.page-content,.mu-account-panel,.mu-usercp-card,.character-action,.wg-card',
            '.btn-primary,.mu-usercp-btn','.form-control:focus,input:focus,select:focus,textarea:focus',
        ],true))$paint=true;
        if($name==='modules.css'&&in_array($selector,['.card','.form-control','.form-control:focus','.btn-primary','.btn-primary:hover','.mu-register-card .form-control:focus','.mu-register-card .btn-primary','.mu-register-card .btn-primary:hover'],true))$paint=true;
        if($name==='item-market.css'&&preg_match('/form-control|ws-select-control/',$selector))$paint=true;
        if($paint){
            $body=preg_replace('/(?<![\w-])(?:border-color|box-shadow)\s*:[^;{}]+;?/i','',$body);
            $body=preg_replace('/(border\s*:[^;{}]*?)\s*!important\s*;/i','$1;',$body);
            if($name==='item-market.css')$body=preg_replace('/outline\s*:\s*none\s*!important\s*;/i','',$body);
        }
        if($name==='site-experience.css'&&strpos($selector,':focus-visible')!==false)$body=preg_replace('/outline:2px solid var\(--gb-cyan\)!important/','outline:2px solid var(--theme-frame-focus)',$body);
        if(trim($body)==='')return '';
        return $m[1].'{'.$body.'}';
    },$source);
    if($name==='global-blue.css')$result=str_replace('--gb-line:var(--theme-color-339dff3b,rgba(51,157,255,.23))','--gb-line:var(--theme-frame-separator,var(--theme-color-339dff3b,rgba(51,157,255,.23)))',$result);
    $result=preg_replace('/^[\t ]+$/m','',$result);
    if($result!==$source){file_put_contents($path,$result);++$changed;}
}
echo 'PASS: '.$changed.' legacy decoration sources consolidated.'.PHP_EOL;