<?php
declare(strict_types=1);

use WebEngine\Backend\Security\AdminPolicy;
use WebEngine\Backend\ControlCenter\WorkspaceCatalog;

return static function (callable $check,callable $throws): void {
    $root=dirname(__DIR__,3);
    $admins=['Owner'=>100,'Staff'=>50,'Moderator'=>10];
    $check(AdminPolicy::allows($admins,'Owner','architecture_audit'),'Owner may access the audit dashboard through the existing policy.');
    foreach (['Staff','Moderator','Visitor'] as $user) $check(!AdminPolicy::allows($admins,$user,'architecture_audit'),'Non-owner cannot access architecture audit.');
    $catalog=new WorkspaceCatalog($root.'/admincp/modules');
    $navigation=$catalog->navigation($admins,'Owner');
    $pages=[]; foreach ($navigation as $workspace) foreach ($workspace['pages'] as $page) $pages[]=$page['module'];
    $check(in_array('architecture_audit',$pages,true),'Owner workspace navigation exposes the audit module.');
    $script=<<<'PHP'
define('access','admincp');
define('__BASE_URL__','/owned-subfolder/');
function admincp_allowed($module) { return $module==='architecture_audit'; }
function admincp_e($value) { return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8'); }
require $argv[1];
PHP;
    $process=proc_open([PHP_BINARY,'-r',$script,$root.'/admincp/modules/architecture_audit.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
    if (!is_resource($process)) throw new RuntimeException('Cannot render isolated audit page.');
    fclose($pipes[0]); $html=stream_get_contents($pipes[1]); fclose($pipes[1]); $error=stream_get_contents($pipes[2]); fclose($pipes[2]); $status=proc_close($process);
    $check($status===0 && $error==='' && strpos($html,'ILLUSTRATIVE MODEL')!==false,'Actual module renders offline and discloses illustrative scoring.');
    $check(substr_count($html,'data-pillar=')===4 && substr_count($html,'data-upgrade ')===4,'Page renders all four meters and upgrades.');
    $check(strpos($html,'/owned-subfolder/admincp/img/omnidragon-audit.svg')!==false,'Logo URL preserves subfolder deployment.');
    $check(strpos($html,'<script')===false && strpos($html,'style=')===false,'Module uses external assets without inline scripts/styles.');
    $check(strpos($html,'fieldset class="oda-upgrades" disabled')!==false,'Simulator is safely disabled without JavaScript.');
    $check(substr_count($html,'data-roadmap=')===4,'Each modeled upgrade has a native expandable delivery brief.');
    foreach (['Proposed ownership','First bounded scope','Prerequisites &amp; review gates','Delivery steps','Acceptance criteria','Evidence required / current boundary','Rollback / stop condition'] as $heading) {
        $check(substr_count($html,'<h4>'.$heading.'</h4>')===4,'Every roadmap discloses '.$heading.'.');
    }
    $check(strpos($html,'No measured score increase is awarded')!==false && strpos($html,'not verified complete')!==false,'Planner separates selected projections from verified engineering progress.');
    $logo=simplexml_load_file($root.'/admincp/img/omnidragon-audit.svg');
    $check($logo!==false && (string)$logo['viewBox']==='0 0 240 240','Original dragon asset is valid scalable SVG.');
};