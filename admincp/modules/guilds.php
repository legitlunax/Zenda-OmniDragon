<?php
require_once dirname(__DIR__).'/inc/module-workspace.php';
if(defined('__PATH_ADMINCP_MODULES__')&&empty($GLOBALS['admin_module_workspace_rendering'])){adminmodules_render('guilds');return;}
if(!defined('access')||access!=='admincp')exit;
if(function_exists('admincp_allowed')&&!admincp_allowed('guilds')){message('error','Access denied.');return;}
require_once dirname(__DIR__).'/inc/module-config.php';

$guildConfig=backend()->config()->json('guilds');
$guildSchema=[
    'creation_enabled'=>[
        'type'=>'bool','label'=>'Website guild creation',
        'description'=>'Allow players without a guild to create one through the website.'
    ],
    'recruitment_enabled'=>[
        'type'=>'bool','label'=>'Website guild joining and invitations',
        'description'=>'Allow direct joins, join requests, invitations and acceptance of pending requests or invitations. When disabled, players can still browse guilds and cancel or reject pending items.'
    ],
    'show_in_rankings'=>[
        'type'=>'bool','label'=>'Show Guilds in rankings',
        'description'=>'Show the public Guilds ranking section. This does not change guild creation, recruitment, native guild membership or Castle Siege.'
    ]
];
if(isset($_POST['save_guilds'])){
    try{
        admincp_require_post();
        $submissionSchema=$guildSchema;
        // Older open forms did not carry this presentation switch; preserve its saved value.
        if(!array_key_exists('show_in_rankings',$_POST))unset($submissionSchema['show_in_rankings']);
        $changes=admincfg_validate($submissionSchema,$_POST,$guildConfig);
        $guildConfig=backend()->config()->update('guilds',static function(array $stored)use($changes):array{return array_replace($stored,$changes);});
        message('success','Guild website settings saved.');
    }catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}
}
echo '<h1 class="page-header">Guild panel</h1><p>Control guild creation, recruitment and public ranking visibility on the website. Settings apply after saving. In-game guild actions are controlled by the game server.</p>';
echo '<form method="post">'.csrf_field().'<section class="card admin-config-card"><div class="card-body admin-config-grid">';
echo admincfg_render_fields($guildSchema,array_replace(['creation_enabled'=>false,'recruitment_enabled'=>true,'show_in_rankings'=>true],$guildConfig));
echo '</div></section><button class="btn btn-success" type="submit" name="save_guilds" value="1">Save guild settings</button></form>';
