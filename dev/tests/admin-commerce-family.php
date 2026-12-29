<?php
declare(strict_types=1);
/**
 * The commerce administration surface is four OmniDragon Family members.
 *
 * Commerce Core stops being a product surface: its sections belong to named
 * family members, each member owns its own sections, and the setup,
 * warnings and modules sections are gone. This fixture proves that contract
 * offline, with synthetic services only.
 */
if(PHP_SAPI!=='cli')exit;
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';

use ZendaMod\CommerceCore\Admin\Workspace;

$checks=0;
function familyCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}

// The four family members and the sections each one owns.
$expected=[
    'commerceconfig'=>['profiles','catalog','products','currencies','transactions','queue','store','rewards','lottery','gifts'],
    'webshop'=>['webshop'],
    'playermarket'=>['market'],
    'workshop'=>['recipes'],
    'battlepass'=>['battlepass'],
];
familyCheck(count(Workspace::FAMILY)===count($expected),'Exactly five commerce family members are declared.');
foreach($expected as $member=>$tabs){
    familyCheck(isset(Workspace::FAMILY[$member]),'The family member is declared: '.$member);
    familyCheck(Workspace::FAMILY[$member]['tabs']===$tabs,'The member owns exactly its sections: '.$member);
    familyCheck(!empty(Workspace::FAMILY[$member]['title'])&&!empty(Workspace::FAMILY[$member]['description']),'The member carries a title and a description: '.$member);
    foreach($tabs as $tab){
        familyCheck(isset(Workspace::TABS[$tab]),'The section is registered: '.$tab);
        familyCheck(Workspace::tab($tab,$member)===$tab,'The member resolves its own section: '.$member.'/'.$tab);
    }
    // A member never resolves a section it does not own.
    foreach(array_keys(Workspace::TABS) as $other){
        if(in_array($other,$tabs,true))continue;
        $refused=false;
        try{Workspace::tab($other,$member);}catch(DomainException $refusal){$refused=true;}
        familyCheck($refused,'A member refuses a section it does not own: '.$member.'/'.$other);
    }
}

// Every registered section belongs to exactly one member.
$claimed=[];
foreach(Workspace::FAMILY as $member=>$definition){
    foreach($definition['tabs'] as $tab){
        familyCheck(!isset($claimed[$tab]),'A section belongs to one member only: '.$tab);
        $claimed[$tab]=$member;
    }
}
familyCheck(count($claimed)===count(Workspace::TABS),'Every registered section belongs to a member.');

// The setup, warnings and modules sections are gone.
foreach(['setup','warnings','modules'] as $retired){
    familyCheck(!isset(Workspace::TABS[$retired]),'The retired section is gone: '.$retired);
    $refused=false;
    try{Workspace::tab($retired,'commerceconfig');}catch(DomainException $refusal){$refused=true;}
    familyCheck($refused,'The retired section is not routable: '.$retired);
}

// An unknown member is refused.
$refused=false;
try{Workspace::member('not-a-member');}catch(DomainException $refusal){$refused=true;}
familyCheck($refused,'An unknown family member is refused.');
familyCheck(Workspace::member('workshop')==='workshop','A known family member is resolved.');

// The administration catalogue publishes the four members and no commerce core entry.
if(!function_exists('admincp_base')){
    function admincp_base($module=''){return '/admincp/?module='.$module;}
}
require_once $root.'/admincp/inc/module-workspace.php';
$catalog=adminmodules_catalog();
familyCheck(!isset($catalog['commerce_core']),'Commerce Core is no longer a family member.');
foreach(array_keys($expected) as $member){
    familyCheck(isset($catalog[$member]),'The family member is published in the catalogue: '.$member);
    familyCheck(($catalog[$member]['member']??'')===$member,'The catalogue entry names its member: '.$member);
    familyCheck(strpos(adminmodules_url($member),'member='.$member)!==false,'The member has its own address: '.$member);
}
familyCheck(in_array('commerceconfig',adminmodules_commerce_members(),true),'The commerce members are declared together.');
familyCheck(count(adminmodules_commerce_members())===count($expected),'All commerce members are declared.');

echo 'PASS: '.$checks." commerce family member checks. Synthetic services only; no database, HTTP or activation.\n";
