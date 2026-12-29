<?php
/** Shared, native AdminCP mutation forms. */
if(!defined('access')) exit;

function admincp_e($value): string
{
    return htmlspecialchars(is_scalar($value)?(string)$value:'', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function admincp_require_post(bool $confirmation=false): void
{
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'||!csrf_validate()) {
        throw new Exception('Invalid request token. Reload this page and submit the form again.');
    }
    if($confirmation&&($_POST['admin_confirm']??null)!=='1') {
        throw new Exception('Confirm this action before submitting.');
    }
}

function admincp_action_form(string $module,array $fields,string $label,string $buttonClass='btn btn-default',string $confirm=''): string
{
    $html='<form method="post" action="'.admincp_e(admincp_base($module)).'" class="d-inline-block me-1 mb-1">'.csrf_field();
    foreach($fields as $name=>$value) {
        if(!is_scalar($value)) throw new InvalidArgumentException('Invalid action field.');
        $html.='<input type="hidden" name="'.admincp_e($name).'" value="'.admincp_e($value).'">';
    }
    if($confirm!=='') $html.='<label class="d-block small"><input type="checkbox" name="admin_confirm" value="1" required> '.admincp_e($confirm).'</label>';
    return $html.'<button type="submit" class="'.admincp_e($buttonClass).'">'.admincp_e($label).'</button></form>';
}
