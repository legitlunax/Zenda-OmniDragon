<?php
if(!defined('access')||access!=='admincp'){http_response_code(404);exit;}
use WebEngine\Backend\Security\AdminElevation;
use WebEngine\Backend\Security\AdminPin;
use WebEngine\Backend\Security\AdminPolicy;
use WebEngine\Backend\Security\AdminRequest;
use WebEngine\Backend\Security\RateLimiter;
use WebEngine\Backend\Http\Exception as HttpException;

$admincpModule=AdminRequest::module($_GET);
AdminRequest::guard($_SERVER,$_POST,$_SESSION,__BASE_URL__);
if(!AdminPolicy::allows((array)config('admins',true),(string)$_SESSION['username'],$admincpModule,$_SERVER['REQUEST_METHOD']??'GET'))throw new HttpException(403,'Your administrator role cannot access this page.');

if(isset($_POST['admincp_lock'])){
    AdminElevation::clear();
    header('Location: '.__PATH_ADMINCP_HOME__,true,303);exit;
}
$admincpPinConfig=backend()->config()->legacy();
$admincpPinEnabled=AdminPin::isEnabled($admincpPinConfig,(string)$_SESSION['username']);
$admincpSecurityError='';
if(isset($_POST['admincp_confirm'])){
    try{
        $limiter=new RateLimiter(backend()->root().'/includes/cache/admin-security');
        $limiter->consume('admin-password-ip:'.($_SERVER['REMOTE_ADDR']??'unknown'),20,900);
        $limiter->consume('admin-password-account:'.$_SESSION['username'],10,900);
        $password=$_POST['admincp_password']??null;
        if(!is_string($password)||$password===''||strlen($password)>128||!(new common())->validateUser($_SESSION['username'],$password))throw new DomainException('The password is incorrect.');
        if($admincpPinEnabled){
            $pin=$_POST['admincp_pin']??null;
            $storedPinHash=AdminPin::configuredHash($admincpPinConfig,(string)$_SESSION['username']);
            if(!is_string($pin)||!AdminPin::verify($pin,$storedPinHash))throw new DomainException('The security PIN is incorrect.');
        }
        AdminElevation::grant();
        backend()->logger()->audit('admin.unlock',$_SESSION['username'],$admincpModule);
        header('Location: '.admincp_base($admincpModule),true,303);exit;
    }catch(DomainException $error){$admincpSecurityError=$error->getMessage();}
    catch(HttpException $error){$admincpSecurityError='Too many password attempts. Try again in 15 minutes.';http_response_code(429);}
}
$admincpUnlocked=AdminElevation::valid($_SESSION);
// Expired authorization never executes a pending configuration submission.
if(!$admincpUnlocked&&($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&!isset($_POST['admincp_confirm']))$admincpSecurityError='Confirm your password, then submit your changes again.';
if($admincpUnlocked&&($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&!isset($_POST['admincp_confirm'])){
    // Record the attempt without logging form bodies, passwords or tokens.
    backend()->logger()->audit('admin.submission',$_SESSION['username'],$admincpModule);
}
