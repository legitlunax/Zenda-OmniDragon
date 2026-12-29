<?php
use WebEngine\Backend\PublicSite\Content;

// Shared renderer for the owner-only Public content module.
if(!defined('access')||access!=='admincp')return;
if(!\WebEngine\Backend\Security\AdminPolicy::isOwner((array)config('admins',true),(string)($_SESSION['username']??''))){message('error','Access denied.');return;}
$publicEditor=backend()->services()->get('public.content');
$publicValues=$publicEditor->settings();
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    try{
        if(!csrf_validate())throw new DomainException('Invalid request token. Reload this page and submit the form again.');
        if(($_POST['public_content_complete']??'')!=='1')throw new DomainException('The public content form was incomplete. Reload the page before saving.');
        if(!is_array($_POST['public_content']??null))throw new DomainException('Invalid public content.');
        $next=Content::validate($_POST['public_content']);
        backend()->config()->patchLegacy(['public_content'=>$next]);
        $publicValues=$next;
        message('success','Public content saved. GameServer rules and character-service costs were not changed.');
    }catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}
}
echo '<section class="website-settings-panel" id="public-content"><header class="website-settings-panel-heading"><div><h2>Public content &amp; footer</h2><p>Start with the everyday controls below. Open advanced configuration for server information and translated text. Display settings never change GameServer rules.</p></div></header><form class="public-content-editor" method="post" action="'.admincfg_escape(admincp_base('modules_manager&config=publiccontent')).'">'.csrf_field();
echo '<div class="public-editor-intro"><span class="public-editor-badge">Easy configuration</span><h3>Homepage essentials</h3><p>Choose how much news to show and arrange the systems your players see.</p><a href="#public-footer-editor">Jump to footer configuration &darr;</a></div>';
echo admincfg_field('public_content[news_limit]','Homepage news count','Show between 1 and 20 articles.',admincfg_input('public_content[news_limit]',$publicValues['news_limit'],'number',['min'=>1,'max'=>20]));
$cardChoices=[''=>'Hidden'];foreach(Content::cardDefinitions() as $key=>$card)$cardChoices[$key]=$card[2];
echo '<fieldset data-public-card-order><legend>Homepage systems, in display order</legend><p>Position 1 appears first. Choose each system once; Hidden positions are omitted. Selected cards remain visible even when their UserCP menu entry is hidden. Services must be enabled in their own modules to use them.</p><div class="admin-config-grid">';
for($i=0;$i<count(Content::cardDefinitions());$i++){
    $buttons='<span class="public-card-order-buttons" hidden><button type="button" class="btn btn-outline-secondary btn-sm" data-public-card-move="-1" aria-label="Move position '.($i+1).' up"'.($i===0?' disabled':'').'>Move up</button><button type="button" class="btn btn-outline-secondary btn-sm" data-public-card-move="1" aria-label="Move position '.($i+1).' down"'.($i===count(Content::cardDefinitions())-1?' disabled':'').'>Move down</button></span>';
    echo admincfg_field('public_content[cards]['.$i.']','Position '.($i+1),'',admincfg_select('public_content[cards]['.$i.']',$cardChoices,$publicValues['cards'][$i]??'',false).$buttons);
}
echo '</div></fieldset><section class="public-footer-editor" id="public-footer-editor" aria-labelledby="public-footer-title"><div class="public-editor-intro"><span class="public-editor-badge">Website footer</span><h3 id="public-footer-title">A clear destination for every player</h3><p>Links are grouped into Explore, Account, Community and Legal. Empty groups disappear automatically. Unavailable services are hidden on the public site.</p></div><div class="admin-config-grid">';
foreach(['show_tagline'=>['Show brand tagline','The localized footer description below your server name.'],'show_discord'=>['Show Discord button','Uses the Discord URL from Website Settings. An empty or invalid URL hides the button.']] as $key=>$field){
    $name='public_content[footer_options]['.$key.']';
    echo admincfg_field($name,$field[0],$field[1],admincfg_select($name,['1'=>'Show','0'=>'Hide'],($publicValues['footer_options'][$key]??true)?'1':'0',false));
}
echo '</div><p class="public-editor-note">Brand name and Discord address: <a href="'.admincfg_escape(admincp_base('website_settings')).'">Website Settings</a>. Translated footer text: Advanced configuration &rsaquo; Promotional text.</p>';
$publicTables=Content::tables();
$publicTables=['footer'=>$publicTables['footer']]+$publicTables;
$publicAdvancedStarted=false;
foreach($publicTables as $table=>$definition){
    if($table==='footer'){
        echo '<details class="admin-config-card" open><summary>Footer links</summary><p>Choose a section and destination for each link. Use Move up / Move down to order links within a section. Mark Remove and save to delete a link. Add up to 100 links.</p>';
    }else{
        if(!$publicAdvancedStarted){
            $publicAdvancedStarted=true;
            echo '</section><details class="public-advanced-config"><summary>Advanced configuration</summary><p>Optional information tables and language-specific text. All easy and advanced settings are saved together, including closed sections.</p><details><summary>Server information</summary><p>In-game reset information is independent of website reset settings. Maximum stats, server capacity, master experience and normal rates use their existing settings.</p><div class="admin-config-grid">';
            foreach(Content::fields() as $key=>$field){
                $name='public_content['.$key.']';
                $control=$field[1]==='bool'?admincfg_select($name,['1'=>'Enabled','0'=>'Disabled'],$publicValues[$key]?'1':'0',false):admincfg_input($name,$publicValues[$key],$field[1]==='int'?'number':'text',$field[1]==='int'?['min'=>0,'max'=>2000000000]:['maxlength'=>300]);
                echo admincfg_field($name,$field[0],'',$control);
            }
            echo '</div></details>';
        }
        echo '<details class="admin-config-card"><summary>'.admincfg_escape($definition[0]).'</summary>';
    }
    echo '<div class="table-responsive"><table class="table"><thead><tr>';
    foreach($definition[1] as $column)echo '<th>'.admincfg_escape($column[0]).'</th>';
    echo '<th>Actions</th></tr></thead><tbody data-public-rows data-public-table="'.admincfg_escape($table).'">';
    $rows=$publicValues[$table];$rows[]=[];
    foreach($rows as $index=>$row){
        echo '<tr>';
        foreach($definition[1] as $key=>$column){
            $name='public_content['.$table.']['.$index.']['.$key.']';$value=$row[$key]??'';$type=$column[1];
            $choices=null;
            if($type==='bool')$choices=['0'=>'Disabled','1'=>'Enabled'];
            if($type==='group')$choices=['upgrade'=>'Upgrade gear','equipment'=>'Equipment','materials'=>'Materials'];
            if($type==='section')$choices=[''=>'Choose section','explore'=>'Explore','account'=>'Account','community'=>'Community','legal'=>'Legal'];
            if($type==='link'){$choices=[''=>'Choose destination'];foreach(Content::links() as $id=>$link)$choices[$id]=$link[1];}
            if($type==='locale'){$choices=[''=>'Choose language'];foreach(\WebEngine\Backend\Localization\Catalog::locales() as $code=>$details)$choices[$code]=$details[0];}
            if($type==='area'){$choices=[''=>'Choose text'];foreach(Content::promotionAreas() as $id=>$area)$choices[$id]=$area[2];}
            if($choices!==null)$control=admincfg_select($name,$choices,$type==='bool'?($value?'1':'0'):$value,false);
            else $control=admincfg_input($name,$value,in_array($type,['int','percent'],true)?'number':'text',in_array($type,['int','percent'],true)?['min'=>0,'max'=>$type==='percent'?100:2000000000]:['maxlength'=>300]);
            echo '<td><label class="sr-only" for="'.admincfg_escape($name).'">'.admincfg_escape($column[0]).'</label>'.$control.'</td>';
        }
        echo '<td><label><input type="checkbox" name="'.admincfg_escape('public_content['.$table.']['.$index.'][remove]').'" value="1"> Remove</label>';
        if($table==='footer')echo '<span class="public-row-order" hidden><button type="button" class="btn btn-outline-secondary btn-sm" data-public-row-move="-1" aria-label="Move footer link up">Move up</button><button type="button" class="btn btn-outline-secondary btn-sm" data-public-row-move="1" aria-label="Move footer link down">Move down</button></span>';
        echo '</td></tr>';
    }
    echo '</tbody></table></div><button class="btn btn-secondary" type="button" data-public-add>Add row</button></details>';
}
echo '</details><input type="hidden" name="public_content_complete" value="1"><footer class="website-settings-save public-content-save"><div><span>Publish your public content<small>Saves easy and advanced configuration together. No gameplay settings are changed.</small></span></div><button class="btn btn-primary" type="submit" name="public_content_submit" value="1">Save public content</button></footer></form></section><script src="'.admincfg_escape(__BASE_URL__.'admincp/js/public-content.js?v='.filemtime(dirname(__DIR__).'/js/public-content.js')).'" defer></script>';
