<?php
if(!isLoggedIn()){\WebEngine\Backend\PublicSite\VisitorMode::render('workshop');return;}

$workshopActive = true;
if (function_exists('mconfig') && mconfig('active') !== null) {
    $workshopActive = in_array(mconfig('active'), ['1', 1, true, 'true'], true);
} elseif (function_exists('backend') && method_exists(backend(), 'config')) {
    $workshopXml = backend()->config()->xml('usercp.workshop');
    if ($workshopXml !== null && isset($workshopXml['active'])) {
        $workshopActive = in_array($workshopXml['active'], ['1', 1, true, 'true'], true);
    }
}
if (!$workshopActive) {
    message('error', function_exists('lang') ? lang('error_47', true) : 'The Workshop is currently disabled. Please try again later.');
    return;
}
try{
    // The page reads the shared application contract, so its request
    // vocabulary, bounds and vault names come from the SDK-owned item runtime.
    $workshopApplication=backend()->omniversalSdk()->itemCommerce()->workshopApplication();
    $workshopView=(new \WebEngine\Backend\Commerce\WorkshopPage())->handle($workshopApplication,(string)$_SESSION['username'],
        (string)($_SERVER['REQUEST_METHOD']??'GET'),$_GET,$_POST,$_SESSION,
        ($_SERVER['REQUEST_METHOD']??'GET')!=='POST'||csrf_validate());
    if(isset($workshopView['error']))\WebEngine\Backend\Support\ErrorHandler::report($workshopView['error'],'commerce.workshop','submit','WORKSHOP_SUBMIT_FAILED');
    if(isset($workshopView['redirect'])){
        header('Location: '.__BASE_URL__.'usercp/workshop/?tab=workbench'.($workshopView['redirect']>0?'&recipe='.(int)$workshopView['redirect']:''),true,303);return;
    }
    // A failed vault lookup is reported rather than replaced with a destination
    // the deployment could not confirm. The market and webshop pages report the
    // same failure the same way.
    if(!empty($workshopView['vault_lookup_failed'])){
        message('error','The vault list is unavailable right now. Your items are safe; please try again.');
    }
    $workshopTemplate=__PATH_TEMPLATE_ROOT__.'inc/workshop.php';
    if(!is_file($workshopTemplate))$workshopTemplate=backend()->root().'/templates/default/inc/workshop.php';
    require $workshopTemplate;
}catch(\Throwable $error){
    // The failure is read through the shared rule: a refusal the service
    // wrote for the player keeps its sentence, and a deployment that is not
    // configured keeps nothing at all.
    $failure=WebEngine\Backend\Commerce\Api\CommerceFailure::classify($error);
    $sentence=WebEngine\Backend\Commerce\Api\CommerceFailure::playerMessage($failure);
    if($sentence===null){
        WebEngine\Backend\Support\ErrorHandler::report($failure->getPrevious()??$failure,'commerce.workshop','page','WORKSHOP_PAGE_FAILED');
        $sentence='The Workshop is currently unavailable. Try again later.';
    }
    message('error',htmlspecialchars($sentence,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'));
}
