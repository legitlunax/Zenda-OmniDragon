<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}

/**
 * The commerce mode control on the OmniDragon SDK page.
 *
 * The page is the operator's window into the SDK, so the owner's choice between
 * safe mode and unsafe mode belongs here. The mode itself is a policy of the
 * universal draft, so the control records it there and nowhere else.
 *
 * Synthetic only: no database, no HTTP, no activation and no installed
 * configuration.
 */
define('access','admincp');
require_once dirname(__DIR__,2).'/includes/backend/autoload.php';
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-token">';}
require_once dirname(__DIR__,2).'/admincp/inc/omnidragon.php';

$checks=0;
function modeCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$message);$checks++;}
function modeReject(callable $operation,string $message):void{
    try{$operation();}catch(DomainException $error){modeCheck(true,$message);return;}
    throw new RuntimeException('Expected rejection: '.$message);
}
function renderModeCard(array $commerce):string{
    ob_start();
    admin_omnidragon_commerce_mode_card($commerce,'/admincp/?module=backend&tab=omniversal');
    return (string)ob_get_clean();
}

$configured=['draft'=>'safe','active'=>'safe','revision'=>'fixture-revision','draft_present'=>true];
$markup=renderModeCard($configured);
modeCheck(strpos($markup,'Commerce mode')!==false,'The SDK page states the commerce mode');
modeCheck(strpos($markup,'Safe mode')!==false && strpos($markup,'Unsafe mode')!==false,'The SDK page offers both modes');
modeCheck(strpos($markup,'name="commerce_mode"')!==false,'The mode is a posted choice');
modeCheck(strpos($markup,'value="safe" selected')!==false,'Safe mode is the default choice');
modeCheck(strpos($markup,'name="commerce_mode_evidence"')!==false,'The owner statement is asked for');
modeCheck(strpos($markup,'name="commerce_mode_confirm"')!==false,'The owner has to confirm the mode');
modeCheck(strpos($markup,'name="revision" value="fixture-revision"')!==false,'The form carries the configuration revision');
modeCheck(strpos($markup,'name="commerce_mode_action"')!==false,'The form carries its own action');
modeCheck(strpos($markup,'name="commerce_complete" value="1"')!==false,'The form satisfies the commerce mutation guard');
modeCheck(strpos($markup,'csrf_token')!==false,'The form carries the CSRF token');
modeCheck(strpos($markup,'offline-account proof')!==false,'Unsafe mode states that the offline proof still runs');
modeCheck(strpos($markup,'byte layout')!==false,'Unsafe mode states that the byte layout is unchanged');
modeCheck(strpos($markup,'Active contract')!==false && strpos($markup,'Staged draft')!==false,'The card reports both contracts separately');
// The mode and the switches are one decision, so they are one form.
modeCheck(strpos($markup,'name="commerce_enabled"')!==false,'The card carries the commerce enable switch');
modeCheck(strpos($markup,'name="commerce_subsystem_storage"')!==false,'The card carries the storage and economy switch');
modeCheck(strpos($markup,'name="commerce_subsystem_recipes"')!==false,'The card carries the workshop switch');
modeCheck(strpos($markup,'item serial generator')!==false,'The card states what unsafe mode allows for the item serial generator');

$unsafeMarkup=renderModeCard(['draft'=>'unsafe','active'=>'unsafe','revision'=>'fixture-revision','draft_present'=>true]);
modeCheck(strpos($unsafeMarkup,'value="unsafe" selected')!==false,'An unsafe contract preselects unsafe mode');
modeCheck(strpos($unsafeMarkup,'Unsafe')!==false,'The card reports the unsafe mode of the contract');

$withoutDraft=renderModeCard(['draft'=>null,'active'=>null,'revision'=>'fixture-revision','draft_present'=>false]);
modeCheck(strpos($withoutDraft,'no universal draft')!==false,'A deployment without a draft is told what is missing');
modeCheck(strpos($withoutDraft,'<form')===false,'Without a draft there is no form to submit a mode');
modeCheck(strpos($withoutDraft,'Not configured')!==false,'An unconfigured contract is reported as not configured');

// The action is routed by the owner-gated administration module.
$moduleSource=(string)file_get_contents(dirname(__DIR__,2).'/admincp/modules/backend.php');
modeCheck(strpos($moduleSource,"commerce_mode_action")!==false,'The administration module routes the commerce mode action');
modeCheck(strpos($moduleSource,'setCommerceMode')!==false,'The administration module records the mode through the draft runtime');
modeCheck(strpos($moduleSource,'commerce_mode_confirm')!==false,'The administration module requires the owner confirmation');
modeCheck(strpos($moduleSource,'AdminPolicy::isOwner')!==false,'The administration module keeps the owner gate');
modeCheck(strpos($moduleSource,"omniversal.commerce_settings")!==false,'The administration module audits the change');
modeCheck(strpos($moduleSource,'setCommerceToggles')!==false,'The administration module records the commerce switches through the draft runtime');
modeCheck(strpos($moduleSource,'commerce_enabled')!==false,'The administration module reads the commerce enable switch');
modeCheck(strpos($moduleSource,'Guard::mutation')!==false,'The administration module keeps the mutation guard');

$pageSource=(string)file_get_contents(dirname(__DIR__,2).'/admincp/inc/omnidragon.php');
modeCheck(strpos($pageSource,'admin_omnidragon_commerce_mode_card')!==false,'The SDK page renders the commerce mode card');

// The mode is a policy of the draft, so it is stored there and nowhere else.
$modeSource=(string)file_get_contents(dirname(__DIR__,2).'/includes/backend/src/Omniversal/Commerce/CommerceMode.php');
modeCheck(strpos($modeSource,"DRAFT_KEY = 'commerce_mode'")!==false,'The mode is a named key of the draft');

echo 'PASS: '.$checks.' commerce mode control checks. Presentation and source only; no database, HTTP, activation or installed configuration.'.PHP_EOL;
