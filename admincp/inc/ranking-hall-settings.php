<?php
/** Existing module workspace owns routing; this controller patches only public switches. */
if(!defined('access')||access!=='admincp')exit;
if(!isset($hallSettingsName,$hallSettingsTitle)||!in_array($hallSettingsName,['halloffame','hallofhonor'],true))throw new DomainException('Choose an available Hall module.');
if(function_exists('admincp_allowed')&&!admincp_allowed($hallSettingsName)){message('error','Access denied.');return;}
require_once __DIR__.'/module-config.php';
$hallDefaults=['active'=>true,'show_in_rankings'=>true];
$hallSettings=backend()->config()->json($hallSettingsName,$hallDefaults);
$hallSchema=[
    'active'=>['type'=>'bool','label'=>'Enable '.$hallSettingsTitle,'description'=>'Allow this module to display its existing public information.'],
    'show_in_rankings'=>['type'=>'bool','label'=>'Show in rankings','description'=>'Include this module in the public rankings section. Disabling visibility preserves its saved settings and data.'],
];
if(isset($_POST['save_ranking_hall'])){
    try{
        admincp_require_post();
        $hallChanges=admincfg_validate($hallSchema,$_POST,$hallSettings);
        $hallSettings=backend()->config()->update($hallSettingsName,static function(array $stored)use($hallChanges):array{return array_replace($stored,$hallChanges);},$hallDefaults);
        message('success',$hallSettingsTitle.' settings saved.');
    }catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}
}
echo '<h1 class="page-header">'.admincfg_escape($hallSettingsTitle).'</h1>';
echo '<p>Control module availability and rankings visibility. Existing ranking definitions and verified purchase records are preserved.</p>';
echo '<form method="post">'.csrf_field().'<section class="card admin-config-card"><div class="card-body admin-config-grid">';
echo admincfg_render_fields($hallSchema,array_replace($hallDefaults,$hallSettings));
echo '</div></section><button class="btn btn-success" type="submit" name="save_ranking_hall" value="1">Save settings</button></form>';
