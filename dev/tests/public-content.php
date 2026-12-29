<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// All writes target this fixture's random system-temporary root. No CMS bootstrap, HTTP or SQL.
$source=dirname(__DIR__,2);
require $source.'/includes/backend/autoload.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\PublicSite\Content;
use WebEngine\Backend\PublicSite\Copy;
use WebEngine\Backend\PublicSite\HomeNews;
use WebEngine\Backend\PublicSite\Languages;
use WebEngine\Backend\Game\CharacterLimits;
$checks=0;
function contentCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function contentThrows(callable $work,string $label):void{$rejected=false;try{$work();}catch(DomainException $error){$rejected=true;}contentCheck($rejected,$label);}
function config($key,$return=true){return $GLOBALS['contentRepository']->legacy()[$key]??null;}
function backend(){return new class{public function config(){return $GLOBALS['contentRepository'];}public function services(){return $this;}public function get($id){if($id==='public.content')return $GLOBALS['contentService'];throw new RuntimeException('Unexpected fixture service');}};}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-csrf">';}
function csrf_validate(){return ($_POST['csrf_token']??'')==='fixture-csrf';}
function admincp_base($module=''){return __BASE_URL__.'admincp/?module='.$module;}
function message($type,$text){$GLOBALS['contentMessages'][]=[$type,$text];}
function isLoggedIn(){return false;}
function check_value($value){return $value!==null&&$value!=='';}
function templateBuildNavbar(){echo '<ul></ul>';}
function contentDom(string $html):DOMXPath{$document=new DOMDocument();$prior=libxml_use_internal_errors(true);$document->loadHTML('<meta charset="utf-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($prior);return new DOMXPath($document);}
function contentClean(string $path,string $owner):void{
    $resolved=str_replace('\\','/',(string)realpath($path));$root=str_replace('\\','/',(string)realpath($owner));
    if($root===''||($resolved!==$root&&strpos($resolved,$root.'/')!==0))throw new RuntimeException('Refusing cleanup outside owned fixture');
    foreach(new DirectoryIterator($path) as $item)if(!$item->isDot()){if($item->isDir()&&!$item->isLink())contentClean($item->getPathname(),$owner);else unlink($item->getPathname());}rmdir($path);
}
$temporary=sys_get_temp_dir().'/webengine-public-content-'.bin2hex(random_bytes(8));
foreach(['config/modules','news','languages/en','languages/es','languages/zz','templates/default'] as $directory)mkdir($temporary.'/'.$directory,0700,true);
define('access','admincp');define('__BASE_URL__','https://fixture.invalid/sub/');
define('__PATH_LANGUAGES__',$source.'/includes/languages/');define('__PATH_TEMPLATES__',$temporary.'/templates/');
define('__PATH_TEMPLATE_IMG__',__BASE_URL__.'templates/default/img/');define('__PATH_NEWS_CACHE__',$temporary.'/news/');
$previous=set_error_handler(static function($severity,$message,$file,$line){throw new ErrorException($message,0,$severity,$file,$line);});
try{
    $contentRepository=new Repository($temporary.'/config');
    $contentRepository->save('webengine',['server_name'=>'Fixture Realm','language_default'=>'en','social_link_discord'=>'','maximum_online'=>250,'server_info_masterexp'=>'60x','server_info_exp'=>'90x','server_info_drop'=>'25%','preserved_extension'=>['enabled'=>true],'admins'=>['Owner'=>100,'Admin'=>50]]);
    $contentRepository->save('characterpanel',['active'=>true,'actions'=>['addstats'=>['max_stats'=>50000]]]);
    $contentRepository->save('vipshop',['active'=>false]);$contentRepository->save('voteshop',['active'=>true]);
    $contentRepository->save('supporttickets',['active'=>true]);$contentRepository->save('guilds',['active'=>true,'max_members'=>32]);
    $newsReads=0;
    $contentService=new Content($contentRepository,$source,static function($limit)use(&$newsReads){++$newsReads;return array_fill(0,12,['news_id'=>1,'news_title'=>base64_encode('Synthetic article'),'news_author'=>'Fixture','news_date'=>1000,'thumbnail'=>'https://fixture.invalid/image.webp']);});
    $data=$contentService->read('en',false);
    contentCheck($newsReads===0&&$data['news']===[],'Non-home pages never resolve article readers');
    contentCheck($data['discord']===''&&!$data['chat']['enabled'],'Blank Discord settings hide both invitation and unconfigured chat');
    contentCheck(array_column($data['cards'],'key')===['vip','support','vote'],'Selected cards remain visible when a destination service is disabled');
    contentCheck(!in_array('vip',array_column($data['footer']['account'],'key'),true),'Disabled store is also hidden in the footer');
    contentCheck(count($data['palettes'])>0,'Prepared shell includes the template palettes');
    contentCheck($data['default_palette']==='blue','Missing scheme settings use blue');
    $contentRepository->patchLegacy(['template_color_scheme'=>'gold']);
    contentCheck($contentService->read('en',false)['default_palette']==='gold','Prepared public shell receives the administrator-selected scheme');
    $contentRepository->patchLegacy(['template_color_scheme'=>'removed-scheme']);
    contentCheck($contentService->read('en',false)['default_palette']==='blue','Unavailable schemes fall back safely to blue');
    $contentRepository->patchLegacy(['template_color_scheme'=>'blue']);
    $data=$contentService->read('en',true);contentCheck($newsReads===1&&count($data['news'])===4,'Homepage count retains the compatibility default');
    $information=$contentService->information('es',[0=>['Wizard'],16=>['Knight'],17=>['Advanced Knight']]);
    contentCheck($information['capacity']===250&&$information['master']==='60x'&&$information['max_stats']===50000,'Information uses authoritative capacity, master experience and stat configuration');
    contentCheck($information['guild_members']===32&&$information['classes']===['Wizard','Knight'],'Guild limits and active base classes come from configuration');
    $neutralClasses=$contentService->information('en',[0=>['Class 0'],16=>['Class 16'],17=>['Class 17'],240=>['Class 240']]);
    contentCheck($neutralClasses['classes']===['Dark Wizard','Dark Knight','Crusader'],'Neutral numeric class placeholders are published as the standard English class names');
    contentCheck(strpos($information['commands'][0]['description'],'Mueve')!==false,'Default commands retain localized descriptions');
    contentCheck($information['mixes'][1]['icon']==='fa-medal','Compatibility recipe icons remain template presentation');
    $contentRepository->save('guilds',['active'=>false,'show_in_rankings'=>true,'max_members'=>32]);
    contentCheck(in_array('guilds',array_column($contentService->read('en',false)['footer']['explore'],'key'),true),'Public Guild Center visibility remains independent of the account guild panel');
    contentCheck(CharacterLimits::allocation(49000,['max_stats'=>50000])===1000&&CharacterLimits::allocation(0,['max_stats'=>65535])===32767,'Forms distinguish remaining capacity and per-request allocation');
    contentCheck(CharacterLimits::maximum([])===32767,'Missing stat configuration uses the existing allocation ceiling');
    $settings=Content::defaults();$settings['cards']=['vote','','support','vote'];$settings['news_limit']=2;
    $settings['commands']=[['command'=>'/custom','en'=>'Custom command','es'=>'Comando propio','pt'=>'Comando próprio']];
    $settings['maps']=[['name'=>'<script>map</script>','level'=>99,'zen'=>123]];
    $settings['mixes']=[['name'=>'Custom recipe','rate'=>73,'group'=>'materials']];
    $settings['footer']=[['section'=>'legal','link'=>'rules'],['section'=>'explore','link'=>'info']];
    $settings['promotions']=[['locale'=>'es','area'=>'footer_tag','text'=>'Texto propio']];
    $clean=Content::validate($settings);contentCheck($clean['cards']===['vote','support'],'Card ordering, empty positions and duplicates normalize safely');
    $boundary=$settings;$boundary['maps']=array_fill(0,100,['name'=>'Map','level'=>1,'zen'=>0]);$boundary['maps'][]=['name'=>''];
    contentCheck(count(Content::validate($boundary)['maps'])===100,'A full table can save with its extra empty editor row');
    $boundary['maps'][100]=['name'=>'Map','level'=>1,'zen'=>0];
    contentThrows(static function()use($boundary){Content::validate($boundary);},'More than 100 populated rows is rejected');
    $contentRepository->patchLegacy(['public_content'=>$clean,'community_chat_enabled'=>true,'community_chat_server'=>'1511111111111111111','community_chat_channel'=>'1522222222222222222','social_link_discord'=>'https://discord.invalid/custom']);
    $data=$contentService->read('es',true);
    contentCheck(count($data['news'])===2&&array_column($data['cards'],'key')===['vote','support'],'Saved homepage settings control count and order');
    contentCheck(array_keys($data['footer'])===['legal','explore']&&$data['copy']['footer']['tag']==='Texto propio','Footer order and locale-specific promotional text use saved settings');
    contentCheck($data['chat']['enabled']&&$data['chat']['server']==='1511111111111111111','Only configured public chat IDs reach the view');
    $contentRepository->save('backend',['modules'=>['legacy_disabled'=>['usercp/voteshop']]]);
    contentCheck(array_column($contentService->read('en',false)['cards'],'key')===['vote','support'],'Backend route switches do not silently remove selected cards');
    $contentRepository->save('backend',['modules'=>['legacy_disabled'=>[]]]);
    $contentRepository->save('usercp',[['link'=>'usercp/voteshop','active'=>false],['link'=>'usercp/supporttickets','active'=>false]]);
    contentCheck(array_column($contentService->read('en',false)['cards'],'key')===['vote','support'],'Hidden UserCP menu entries do not hide independently selected homepage cards');
    $contentRepository->save('voteshop',['active'=>false]);
    contentCheck(array_column($contentService->read('en',false)['cards'],'key')===['vote','support'],'Inactive Community Rewards remains visible when selected in Public content');
    foreach([
        static function($s){$s['mixes'][0]['rate']=101;return $s;},
        static function($s){$s['footer'][0]['link']='javascript:alert(1)';return $s;},
        static function($s){$s['commands'][0]['command']=[];return $s;},
        static function($s){$s['news_limit']=21;return $s;},
        static function($s){$s['cards']=[[]];return $s;},
        static function($s){$s['promotions'][0]['area']='not-allowed';return $s;},
    ] as $mutate)contentThrows(static function()use($mutate,$settings){Content::validate($mutate($settings));},'Malformed public content is rejected before saving');
    foreach(['javascript:alert(1)','//example.test','https://user:pass@example.test/'] as $url)contentCheck(Content::url($url)==='','Unsafe community URL is rejected');
    file_put_contents($temporary.'/languages/en/language.php','<?php');file_put_contents($temporary.'/languages/es/language.php','<?php');
    contentCheck(array_keys(Languages::installed($temporary.'/languages'))===['en','es'],'Language menu discovers complete installed dictionaries only');
    contentCheck(Copy::get('navigation','zz')===Copy::get('navigation','en'),'Missing public translation uses English fallback');
    foreach(Languages::installed(__PATH_LANGUAGES__) as $locale=>$details){
        $flag=$source.'/templates/default/img/'.$details[1];
        contentCheck($details[1]!==''&&is_file($flag)&&getimagesize($flag)!==false,'Installed language has a valid bundled flag: '.$locale);
    }
    $_SESSION=['language_display'=>'en'];$preferenceCopy=Copy::get('preferences','en');$preferencePalettes=$data['palettes'];
    ob_start();include $source.'/templates/default/inc/navigation.php';$navigation=ob_get_clean();
    contentCheck(strpos($navigation,'muex-lang-dropdown')===false,'Disabled visitor selector is absent from actual navigation');
    $contentRepository->patchLegacy(['language_switch_active'=>true]);
    ob_start();include $source.'/templates/default/inc/navigation.php';$navigation=ob_get_clean();
    contentCheck(contentDom($navigation)->query('//ul[@id="muex-language-menu"]/li')->length===count(Languages::installed(__PATH_LANGUAGES__)),'Enabled navigation uses the installed language inventory');
    $publicContentData=['default_palette'=>'gold'];ob_start();include $source.'/templates/default/inc/navigation.php';$goldNavigation=ob_get_clean();unset($publicContentData);
    contentCheck(contentDom($goldNavigation)->query('//select[@id="mu-template-color"]/option[@value="gold" and @selected]')->length===1,'Native public selector preselects the administrator scheme before JavaScript');
    // Actual module markup is rendered using prepared synthetic content and fixed records.
    $_SESSION=['language_display'=>'es'];$custom=['character_class'=>[0=>['Wizard'],16=>['Knight']]];
    ob_start();include $source.'/modules/info.php';$html=ob_get_clean();$xpath=contentDom($html);
    contentCheck(strpos($html,'Comando propio')!==false&&strpos($html,'Custom recipe')!==false&&strpos($html,'73%')!==false,'Information renders configured commands and recipe rates');
    contentCheck(strpos($html,'&lt;script&gt;map&lt;/script&gt;')!==false&&$xpath->query('//script[not(@src)]')->length===1,'Stored display text is escaped while existing tabs remain');
    $custom=['character_class'=>[0=>['Class 0'],16=>['Class 16']]];
    ob_start();include $source.'/modules/info.php';$neutralHtml=ob_get_clean();
    contentCheck(strpos($neutralHtml,'Dark Wizard')!==false&&strpos($neutralHtml,'Dark Knight')!==false&&strpos($neutralHtml,'Class 0')===false&&strpos($neutralHtml,'Class 16')===false,'The information page publishes class names instead of numeric placeholders');
    $publicContentData=$data;
    ob_start();include $source.'/templates/default/inc/modules/footer.php';$footer=ob_get_clean();
    contentCheck(strpos($footer,'Texto propio')!==false&&strpos($footer,'privacy')===false,'Footer renders only configured link groups and localized copy');
    contentCheck(contentDom($footer)->query('//nav[@aria-label]//ul/li/a')->length===array_sum(array_map('count',$data['footer'])),'Footer uses labeled navigation and semantic link lists');
    $footerInput=Content::defaults();unset($footerInput['footer_options']);
    contentCheck(Content::validate($footerInput)['footer_options']===['show_tagline'=>true,'show_discord'=>true],'Legacy submissions preserve visible footer defaults');
    $footerInput['footer_options']=['show_tagline'=>'0','show_discord'=>'0'];
    contentCheck(Content::validate($footerInput)['footer_options']===['show_tagline'=>false,'show_discord'=>false],'Footer visibility options validate as booleans');
    $footerInput['footer_options']['show_discord']='invalid';
    contentThrows(static function()use($footerInput){Content::validate($footerInput);},'Invalid footer visibility is rejected');
    $publicContentData['discord']='https://discord.com/invite/fixture';
    $publicContentData['footer_options']=['show_tagline'=>false,'show_discord'=>false];
    $publicContentData['footer']['legal']=[];
    ob_start();include $source.'/templates/default/inc/modules/footer.php';$hiddenFooter=ob_get_clean();
    contentCheck(strpos($hiddenFooter,'Texto propio')===false&&strpos($hiddenFooter,'zf-discord')===false,'Footer visibility controls hide tagline and Discord button');
    contentCheck(contentDom($hiddenFooter)->query('//nav[not(.//li)]')->length===0,'Empty footer groups do not render navigation panels');
    $publicContentData['footer_options']=['show_tagline'=>true,'show_discord'=>true];
    ob_start();include $source.'/templates/default/inc/modules/footer.php';$visibleFooter=ob_get_clean();
    contentCheck(contentDom($visibleFooter)->query('//a[contains(@class,"zf-discord") and @rel="noopener noreferrer"]')->length===1,'Enabled footer button renders a safe external Discord link');
    $publicContentData['discord']='javascript:alert(1)';
    ob_start();include $source.'/templates/default/inc/modules/footer.php';$unsafeFooter=ob_get_clean();
    contentCheck(strpos($unsafeFooter,'javascript:')===false,'Unsafe Discord URLs never render');
    // Thumbnail parser reads only owned news files and never evaluates their HTML.
    $news=new HomeNews($temporary.'/news/',__BASE_URL__,__PATH_TEMPLATE_IMG__);
    file_put_contents($temporary.'/news/news_1.cache','<img src="javascript:alert(1)"><img src="/safe.webp">');
    contentCheck($news->prepare([['news_id'=>1]])[0]['thumbnail']==='https://fixture.invalid/safe.webp','News parser rejects unsafe sources and preserves root-relative URL semantics');
    file_put_contents($temporary.'/news/news_1.cache','<img src="https://user:pass@example.test/private"><img src="client.webp">');
    contentCheck($news->prepare([['news_id'=>1]])[0]['thumbnail']===__BASE_URL__.'client.webp','News parser rejects embedded credentials and resolves local images');
    // Render and submit the actual public-content form over the owned repository.
    require_once $source.'/admincp/inc/configuration.php';$_SERVER['REQUEST_METHOD']='GET';$_POST=[];$_SESSION['username']='Owner';$GLOBALS['admin_module_workspace_rendering']=true;
    ob_start();include $source.'/admincp/modules/publiccontent.php';$formHtml=ob_get_clean();$form=contentDom($formHtml);$pairs=[];
    contentCheck($form->query('//section[@id="public-footer-editor"]//tbody[@data-public-table="footer"]')->length===1,'Footer editor is directly accessible in easy configuration');
    contentCheck($form->query('//details[contains(@class,"public-advanced-config") and not(@open)]')->length===1,'Advanced configuration is collapsed without disabling its fields');
    contentCheck($form->query('//select[@name="public_content[footer_options][show_tagline]"]')->length===1&&$form->query('//select[@name="public_content[footer_options][show_discord]"]')->length===1,'Both footer visibility settings are editable');
    foreach($form->query('//input|//select') as $control){
        $name=$control->getAttribute('name');if($name===''||$control->getAttribute('type')==='checkbox')continue;
        if($control->tagName==='select'){$selected=$form->query('./option[@selected]',$control);$option=$selected->length?$selected->item(0):$form->query('./option',$control)->item(0);$value=$option?$option->getAttribute('value'):'';}else $value=$control->getAttribute('value');
        $pairs[]=rawurlencode($name).'='.rawurlencode($value);
    }
    parse_str(implode('&',$pairs),$post);$post['public_content_submit']='1';
    contentCheck($form->query('//form[contains(@action,"module=modules_manager") and contains(@action,"config=publiccontent")]')->length===1,'The actual module form submits to Public content in Module settings');
    contentCheck($form->query('//form')->length===1&&$form->query('//button[@type="submit"]')->length===1,'Public content has one independent form and one clear save action');
    contentCheck($form->query('//*[@data-public-card-move]')->length===12,'Each native homepage position also offers accessible move controls');
    $ordered=['guilds_panel','rankings_system','calendar','vote','support','vip'];
    $post['public_content']['cards']=$ordered;
    $post['public_content']['promotions'][]=['locale'=>'en','area'=>'card_guilds_panel_description','text'=>'Custom guild description'];
    $post['public_content']['promotions'][]=['locale'=>'en','area'=>'card_rankings_system_description','text'=>'Custom ranking description'];
    $post['public_content']['promotions'][]=['locale'=>'en','area'=>'systems_title','text'=>'Custom homepage systems heading'];
    $post['public_content']['promotions'][]=['locale'=>'en','area'=>'hero_heading','text'=>'Configured hero <heading>'];
    $post['public_content']['promotions'][]=['locale'=>'en','area'=>'hero_text','text'=>'Configured hero & description'];
    foreach(['vipshop','guilds','voteshop','supporttickets','events'] as $module)$contentRepository->save($module,['active'=>false]);
    foreach(['events','newrankings'] as $module)file_put_contents($temporary.'/config/modules/'.$module.'.xml','<?xml version="1.0"?><config><active>0</active></config>');
    $contentRepository->save('backend',['modules'=>['legacy_disabled'=>['usercp/voteshop','usercp/vipshop','usercp/supporttickets','usercp/guilds','events','newrankings']]]);
    $gatedConfig=[];
    foreach(glob($temporary.'/config/*.json') as $file)if(basename($file)!=='webengine.json')$gatedConfig[$file]=hash_file('sha256',$file);
    $before=$contentRepository->legacy();$_SERVER['REQUEST_METHOD']='POST';$_POST=$post;$contentMessages=[];
    ob_start();include $source.'/admincp/modules/publiccontent.php';ob_end_clean();
    contentCheck(($contentMessages[0][0]??null)==='success'&&$contentRepository->legacy()['preserved_extension']===$before['preserved_extension'],'Actual form save preserves unrelated configuration');
    foreach($gatedConfig as $file=>$hash)contentCheck(hash_file('sha256',$file)===$hash,'Saving selected cards leaves destination activation and menu/route settings unchanged: '.basename($file));
    $fresh=new Content(new Repository($temporary.'/config'),$source);
    $prepared=$fresh->read('en',false);
    contentCheck(array_column($prepared['cards'],'key')===$ordered,'A fresh website request receives all six selected cards despite inactive services and hidden/disabled routes');
    contentCheck($prepared['cards'][0]['description']==='Custom guild description'&&$prepared['cards'][1]['description']==='Custom ranking description','Guild/ranking promotions target their real description keys');
    foreach(['en','es','pt','ru','cn','ja','vi','hi'] as $locale){
        foreach($fresh->read($locale,false)['cards'] as $card)contentCheck($card['title']!==''&&$card['description']!=='','Every selectable system has localized title and description: '.$locale.' '.$card['key']);
    }
    $publicContentData=$prepared;$online_players=0;$homeEventData=['config'=>['timezone'=>'UTC'],'page_size'=>6,'now'=>new DateTimeImmutable('2026-10-15T12:00:00Z'),'events'=>[],'active_seconds'=>300];
    ob_start();include $source.'/templates/default/inc/modules/home.php';$homepage=ob_get_clean();$homepageDom=contentDom($homepage);$rendered=[];
    foreach($homepageDom->query('//a[contains(concat(" ",normalize-space(@class)," ")," gb-system-card ")]') as $card)foreach($ordered as $key)if(strpos($card->getAttribute('class'),'gb-system-'.$key)!==false)$rendered[]=$key;
    contentCheck($rendered===$ordered,'The actual homepage renders every saved system in the same display order without missing phrase warnings');
    contentCheck(strpos($homepage,'Custom guild description')!==false&&strpos($homepage,'Custom ranking description')!==false&&$homepageDom->query('//header[@class="gb-systems-heading"]/h2[text()="Custom homepage systems heading"]')->length===1,'All card descriptions and the configurable systems heading are visible');
    if(is_file($source.'/templates/GlobalMu/inc/modules/home.php')){
    ob_start();include $source.'/templates/GlobalMu/inc/modules/home.php';$globalMuHome=ob_get_clean();$globalMuDom=contentDom($globalMuHome);$globalMuCards=[];
    foreach($globalMuDom->query('//a[contains(concat(" ",normalize-space(@class)," ")," gb-system-card ")]') as $card)foreach($ordered as $key)if(strpos($card->getAttribute('class'),'gb-system-'.$key)!==false)$globalMuCards[]=$key;
    contentCheck($globalMuCards===$ordered&&strpos($globalMuHome,'Custom guild description')!==false&&strpos($globalMuHome,'Custom homepage systems heading')!==false,'GlobalMu renders the exact cards, descriptions and heading saved through the actual AdminCP form');
    contentCheck(strpos($globalMuHome,'Configured hero &lt;heading&gt;')!==false&&strpos($globalMuHome,'Configured hero &amp; description')!==false,'GlobalMu hero fields save through the actual Public Content form and render escaped');
    }else echo 'SKIP: Optional GlobalMu template is not installed; default template remains fully tested.'.PHP_EOL;
    $keyboardPost=$post;unset($keyboardPost['public_content_submit']);$_POST=$keyboardPost;$contentMessages=[];
    ob_start();include $source.'/admincp/modules/publiccontent.php';ob_end_clean();
    contentCheck(($contentMessages[0][0]??null)==='success','Keyboard/native submissions save even when no submit-button name is sent');
    $_POST=$post;$_POST['public_content']['cards']=array_fill(0,6,'');$contentMessages=[];
    ob_start();include $source.'/admincp/modules/publiccontent.php';ob_end_clean();
    $publicContentData=(new Content(new Repository($temporary.'/config'),$source))->read('en',false);
    ob_start();include $source.'/templates/default/inc/modules/home.php';$hiddenHome=ob_get_clean();
    contentCheck($publicContentData['cards']===[]&&strpos($hiddenHome,'class="gb-systems"')===false,'Hiding every system removes the empty homepage section');
    if(is_file($source.'/templates/GlobalMu/inc/modules/home.php')){
    ob_start();include $source.'/templates/GlobalMu/inc/modules/home.php';$hiddenGlobalMuHome=ob_get_clean();
    contentCheck(strpos($hiddenGlobalMuHome,'class="gb-systems"')===false,'GlobalMu also hides the systems section after every card is hidden through AdminCP');
    }
    $_POST=$post;ob_start();include $source.'/admincp/modules/publiccontent.php';ob_end_clean();
    $before=$contentRepository->legacy();$_POST['csrf_token']='invalid';$contentMessages=[];
    ob_start();include $source.'/admincp/modules/publiccontent.php';ob_end_clean();
    contentCheck($contentRepository->legacy()===$before&&($contentMessages[0][0]??null)==='error','Invalid CSRF cannot save public content');
    $_POST=$post;unset($_POST['public_content_complete']);$contentMessages=[];
    ob_start();include $source.'/admincp/modules/publiccontent.php';ob_end_clean();
    contentCheck($contentRepository->legacy()===$before&&($contentMessages[0][0]??null)==='error','Truncated form input cannot erase catalog rows');
    $_POST=$post;$_SESSION['username']='Admin';$contentMessages=[];
    ob_start();include $source.'/admincp/modules/publiccontent.php';$denied=ob_get_clean();
    contentCheck(($contentMessages[0][1]??null)==='Access denied.'&&$contentRepository->legacy()===$before,'Nonowners cannot write through a direct module URL');
    $_SESSION['username']='Owner';
    if(in_array('--capture',$argv,true)){
        define('__PATH_ADMINCP_MODULES__',$source.'/admincp/modules/');require_once $source.'/admincp/inc/module-workspace.php';
        $_SERVER['REQUEST_METHOD']='GET';$_POST=[];
        ob_start();adminmodules_render('publiccontent');$modulePreview=ob_get_clean();
        $modulePreview=preg_replace('~(<details\b[^>]*><summary>.*?</summary>).*?</details>~s','$1</details>',$modulePreview);
        echo 'CAPTURE:'.json_encode(['module'=>$modulePreview,'home'=>$homepage,'root'=>'file:///'.str_replace('\\','/',$source).'/'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
    }
    if(in_array('--preview',$argv,true)){
        $preview=$source.'/dev/artifacts/public-content-preview-'.bin2hex(random_bytes(6));
        if(!is_dir($preview))mkdir($preview,0700,true);
        $css='file:///'.str_replace('\\','/',$source).'/';
        $publicCss='';foreach(['vendor/bootstrap-3.4.1.css','muex-theme.css','modules.css','global-blue.css','components/template.css','components/shared.css','components/info.css'] as $sheet)$publicCss.='<link rel="stylesheet" href="'.$css.'templates/default/css/'.$sheet.'">';
        file_put_contents($preview.'/information.html','<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'.$publicCss.'<body class="muex-body"><main style="max-width:1200px;margin:24px auto">'.$html.'</main></body>');
        $navCss=$publicCss.'<link rel="stylesheet" href="'.$css.'templates/default/css/navigation.css">';
        $navPreview=str_replace(__PATH_TEMPLATE_IMG__,$css.'templates/default/img/',$navigation);
        file_put_contents($preview.'/navigation.html','<!doctype html><html lang="en" data-theme-color="blue"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'.$navCss.'<body class="muex-body">'.$navPreview.'<script src="'.$css.'templates/default/js/navigation.js"></script></body></html>');
        $adminCss='';foreach(['style.min.css','components/shared.css','components/admin-configuration.css','components/admin-website.css','components/admin-gaming.css','components/admin-palette.css'] as $sheet)$adminCss.='<link rel="stylesheet" href="'.$css.'admincp/css/'.$sheet.'">';
        file_put_contents($preview.'/settings.html','<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'.$adminCss.'<body class="admincp-compact"><main style="padding:24px"><section class="admin-website-settings">'.$formHtml.'</section></main></body>');
        echo 'Preview: '.$preview.PHP_EOL;
    }
    echo 'PASS: '.$checks.' public content, actual form, localization, feature visibility and thumbnail checks. Owned configuration only.'.PHP_EOL;
}finally{restore_error_handler();contentClean($temporary,$temporary);}
