<?php
require_once dirname(__DIR__,2).'/inc/module-config.php';
?>
<header class="admin-download-heading"><span class="overview-eyebrow">PLAYER RESOURCES</span><h2>Download library</h2><p>Publish PC clients, Android APKs, patches and tools. External links only; no executable uploads.</p></header>
<?php
function saveChanges(){
    global $_POST;admincp_require_post();
    $values=admincp_validate_module_post('downloads',$_POST);
    $active=($values['setting_1']==='1');
    $showClient=($values['setting_2']==='1');
    $showPatch=($values['setting_3']==='1');
    $showTool=($values['setting_4']==='1');
    $showApk=($values['setting_5']==='1');
    $revision=(string)($_POST['download_settings_revision']??'');
    $actor=(string)($_SESSION['username']??'');

    if(function_exists('backend')&&method_exists(backend(),'omniversalSdk')){
        try{
            // The command gateway answers through the API router, and the router
            // only knows the module routes once the API is booted. The API also
            // protects a mutating command with the CSRF token of the session the
            // form was signed with.
            backend()->bootApi();
            backend()->omniversalSdk()->commands()->dispatch(new \WebEngine\Backend\Http\Request('PUT','/admin/download-settings',[
                'active'=>$active,
                'show_client_downloads'=>$showClient,
                'show_patch_downloads'=>$showPatch,
                'show_tool_downloads'=>$showTool,
                'show_apk_downloads'=>$showApk,
                'revision'=>$revision,
            ],admincfg_csrf_headers(),[],admincfg_client_ip()));
        }catch(\WebEngine\Backend\Http\Exception $e){
            throw new DomainException($e->getMessage(),$e->getCode(),$e);
        }
    }else{
        $path=__PATH_MODULE_CONFIGS__.'downloads.xml';
        if(class_exists('\\WebEngine\\Backend\\Omniversal\\DownloadSettings')&&function_exists('backend')&&method_exists(backend(),'config')){
            $settings=new \WebEngine\Backend\Omniversal\DownloadSettings(backend()->config(),backend()->logger(),$path);
            $settings->replace($active,$showClient,$showPatch,$showTool,$showApk,$revision,$actor);
        }else{
            $xml=simplexml_load_file($path);
            if(!$xml)throw new DomainException('Could not load download settings.');
            foreach(admincp_module_schema('downloads') as $field=>$rule)$xml->{$rule['key']}=$values[$field];
            if(!$xml->asXML($path))throw new DomainException('Could not save download settings.');
        }
    }
    message('success','Download settings saved.');
}
$downloadTypes=\WebEngine\Backend\PublicSite\DownloadCatalog::types();
try{
    if(isset($_POST['submit_changes']))saveChanges();
    if(isset($_POST['downloads_add_submit'])||isset($_POST['downloads_edit_submit'])){
        admincp_require_post();$prefix=isset($_POST['downloads_edit_submit'])?'downloads_edit':'downloads_add';
        $title=admincfg_text($_POST[$prefix.'_title']??null,'Download title',100);
        $description=admincfg_text($_POST[$prefix.'_desc']??'','Download description',100,false);
        $url=admincfg_url($_POST[$prefix.'_link']??null,'Download link',true);
        $size=admincp_config_number($_POST[$prefix.'_size']??null,'Download size',0,2100000000);
        $type=admincfg_choice($_POST[$prefix.'_type']??null,'Download category',array_keys($downloadTypes));
        $saved=$prefix==='downloads_edit'?editDownload(admincfg_integer($_POST['downloads_edit_id']??null,'Download ID',1,2100000000),$title,$description,$url,$size,$type):addDownload($title,$description,$url,$size,$type);
        if(!$saved)throw new DomainException('The download could not be saved.');message('success','Download saved.');
    }
    if(isset($_POST['deletelink'])){admincp_require_post(true);if(!deleteDownload(admincfg_integer($_POST['deletelink'],'Download ID',1,2100000000)))throw new DomainException('The download could not be deleted.');message('success','Download deleted.');}
}catch(Throwable $error){message('error',admincp_e($error->getMessage()));}
loadModuleConfigs('downloads');
$downloadSnapshot = null;
if (function_exists('backend') && method_exists(backend(), 'omniversalSdk')) {
    try {
        $downloadSnapshot = backend()->omniversalSdk()->downloadSettings()->snapshot();
    } catch (\Throwable $e) {}
}
?>
<div class="admin-download-library"><section class="card card-body"><h3>Page visibility</h3><p>Enable or disable PC game clients and Android APK downloads independently. Disabling a category hides it from the public page without deleting its download links. Save settings to apply changes.</p><form method="post"><?php echo csrf_field(); if ($downloadSnapshot !== null) echo '<input type="hidden" name="download_settings_revision" value="'.admincp_e($downloadSnapshot['revision']).'">'; ?>
<table class="table table-striped table-bordered module_config_tables">
<?php foreach(['active'=>'Downloads page','show_client_downloads'=>'PC game client downloads','show_apk_downloads'=>'Android APK client downloads','show_patch_downloads'=>'Show patches','show_tool_downloads'=>'Show tools'] as $index=>$label):$field=array_search($index,array_column(admincp_module_schema('downloads'),'key'),true)+1;
$visibility = $downloadSnapshot !== null ? ($downloadSnapshot[$index] ? '1' : '0') : mconfig($index);
if($index==='show_apk_downloads'&&$visibility===null)$visibility=$downloadSnapshot !== null ? ($downloadSnapshot['show_client_downloads'] ? '1' : '0') : mconfig('show_client_downloads'); ?>
<tr><th scope="row"><label for="setting_<?php echo $field; ?>"><?php echo $label; ?></label></th><td><?php echo admincfg_select('setting_'.$field,['1'=>'Enabled','0'=>'Disabled'],$visibility,false); ?></td></tr>
<?php endforeach; ?></table><button class="btn btn-success" name="submit_changes" value="1">Save settings</button></form></section>
<h3>Download links</h3>
<?php
$downloads=getDownloadsList();$downloads=is_array($downloads)?$downloads:[];
$renderDownload=static function(array $row,bool $editing)use($downloadTypes):void{
    $prefix=$editing?'downloads_edit':'downloads_add';
?>
<form class="admin-download-form" method="post" action="<?php echo admincp_e(admincp_base('modules_manager&config=downloads')); ?>">
<?php echo csrf_field();if($editing)echo '<input type="hidden" name="downloads_edit_id" value="'.(int)$row['download_id'].'">';
echo admincfg_field($prefix.'_title','Title','Name displayed on the downloads page.',admincfg_input($prefix.'_title',$row['download_title']??'','text',['maxlength'=>100,'required'=>true]));
echo admincfg_field($prefix.'_desc','Description','Brief instructions for players (100 bytes maximum).',admincfg_input($prefix.'_desc',$row['download_description']??'','text',['maxlength'=>100]));
echo admincfg_field($prefix.'_link','Download URL','A complete HTTP or HTTPS download link.',admincfg_input($prefix.'_link',$row['download_link']??'','url',['required'=>true,'maxlength'=>2048]));
echo admincfg_field($prefix.'_size','File size (MB)','Enter the download size in megabytes.',admincfg_input($prefix.'_size',$row['download_size']??'0','number',['min'=>0,'max'=>2100000000,'step'=>'0.01','required'=>true]));
echo admincfg_field($prefix.'_type','Category','Choose the section where this download appears.',admincfg_select($prefix.'_type',$downloadTypes,$row['download_type']??'1',false));
?>
<button class="btn btn-success" type="submit" name="<?php echo $prefix; ?>_submit" value="1"><?php echo $editing?'Save download':'Add download'; ?></button></form>
<?php
};
foreach($downloads as $download){
    echo '<details class="card admin-download-entry"><summary>'.admincp_e($download['download_title']).'<span>'.admincp_e($downloadTypes[(int)$download['download_type']]??'Unknown category').'</span></summary><div class="card-body">';
    $renderDownload($download,true);
    echo admincp_action_form('modules_manager&config=downloads',['deletelink'=>(int)$download['download_id']],'Delete','btn btn-danger mt-2','Delete this download link');
    echo '</div></details>';
}
?>
<div class="card"><div class="card-body"><h3>Add download</h3><?php $renderDownload([],false); ?></div></div></div>
