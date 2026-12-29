<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('access','index');define('__BASE_URL__','https://fixture.invalid/');define('__PATH_TEMPLATE_ROOT__',dirname(__DIR__,2).'/templates/default/');
require_once dirname(__DIR__,2).'/includes/backend/autoload.php';
function isLoggedIn(){return true;}function check_value($value){return $value!==null&&$value!=='';}function csrf_validate(){return false;}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-token">';}
function message($type,$text){echo '<div class="alert alert-'.$type.'">'.$text.'</div>';}
function redirect(...$args){throw new RuntimeException('Unexpected redirect.');}
function backend(){return new class{function services(){return new class{function get($key){if($key!=='legacy.support')throw new RuntimeException('Unexpected service.');return $GLOBALS['fixtureSupport'];}};}};}
final class SupportInterfaceFixture{
 public $admin=false;public $rows=[];public $open=1;public $calls=[];public $missing=false;public $closed=false;
 function isActive(){return true;}function isAdminAccount($name){return $this->admin;}function userOpenTickets($id){$this->calls[]=['count',$id];return $this->open;}function maxOpenTickets(){return 5;}
 function moduleTitle(){return 'Support Tickets';}
 function replyMinLength(){return 3;}function replyMaxLength(){return 1000;}function categories(){return ['General','Account'];}
 function getUserTickets($id,$limit){$this->calls[]=['list',$id,$limit];return $this->rows;}
 function adminCounts(){return ['total'=>2,'open_count'=>1,'closed_count'=>1];}
 function getAllTickets($status,$limit){$this->calls[]=['team',$status,$limit];return $this->rows;}
 function displayName($name){return $name==='HiddenStaff'?'Administrator':$name;}
 function getTicketById($id,$owner=null){$this->calls[]=['ticket',$id,$owner];return $this->missing?null:array_replace($this->rows[0],['status'=>$this->closed?'closed':'open']);}
 function getTicketReplies($id){$this->calls[]=['replies',$id];return [['is_admin'=>1,'username'=>'HiddenStaff','message'=>'Reply <script>alert(1)</script>','created_at'=>'2026-10-03 15:05:00']];}
}
$checks=0;function supportUiCheck($condition,$message){global $checks;if(!$condition)throw new RuntimeException($message);++$checks;}
function supportUiRender($action='list',array $query=[],array $post=[],$admin=false,$open=1,$missing=false,$closed=false){
 $service=new SupportInterfaceFixture();$service->admin=$admin;$service->open=$open;$service->missing=$missing;$service->closed=$closed;
 $service->rows=[['id'=>7,'subject'=>'Subject <img src=x onerror=alert(1)>','category'=>'General','username'=>'Player','status'=>'open','last_reply_is_admin'=>1,'reply_count'=>1,'message'=>'Original <b>message</b>','created_at'=>'2026-10-03 15:00:00','updated_at'=>'2026-10-03 15:05:00'],['id'=>8,'subject'=>'Closed ticket','category'=>'Account','username'=>'Player','status'=>'closed','last_reply_is_admin'=>0,'reply_count'=>0,'message'=>'Old message','created_at'=>'2026-10-02 12:00:00','updated_at'=>'2026-10-02 12:00:00']];
 $GLOBALS['fixtureSupport']=$service;$_SESSION=['userid'=>19,'username'=>'Player','language_display'=>$query['language']??'en'];$_GET=array_replace(['action'=>$action,'ticket'=>7],$query);$_POST=$post;$_SERVER['REQUEST_METHOD']=$post?'POST':'GET';
 if(!empty($query['empty_fixture']))$service->rows=[];
 ob_start();require dirname(__DIR__,2).'/modules/usercp/supporttickets.php';$html=ob_get_clean();
 $dom=new DOMDocument();$before=libxml_use_internal_errors(true);$dom->loadHTML('<?xml encoding="UTF-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($before);
 return [$html,new DOMXPath($dom),$service];
}
foreach(['en','es','pt'] as $language){
 [$html,$dom,$service]=supportUiRender('list',['language'=>$language]);
 supportUiCheck($dom->query('//a[contains(@class,"st-ticket-row")]')->length===2,'Both recent tickets render in '.$language);
 supportUiCheck($dom->query('//a[contains(@class,"st-ticket-row")]//img')->length===0&&strpos($html,'&lt;img')!==false,'Subjects escape HTML in '.$language);
 supportUiCheck($dom->query('//section[@id="admin"]')->length===0,'Player inbox excludes team tools in '.$language);
 supportUiCheck(in_array(['list',19,50],$service->calls,true),'List ownership comes from the authenticated account in '.$language);
 supportUiCheck(!preg_match('/<style\b|\bstyle=|\bonsubmit=/i',$html),'Template styles and scripts remain external in '.$language);
}
[$html,$dom]=supportUiRender('list',['my_status'=>'closed']);supportUiCheck($dom->query('//a[contains(@class,"st-ticket-row")]')->length===1&&strpos($html,'Closed ticket')!==false,'Closed filter works without JavaScript.');
[$html,$dom]=supportUiRender('list',['my_status'=>'open']);supportUiCheck($dom->query('//a[contains(@class,"st-ticket-row")]')->length===1&&strpos($html,'Team replied')!==false,'Open filter retains staff response state.');
[$html,$dom,$service]=supportUiRender('manage');supportUiCheck(!array_filter($service->calls,static function($call){return $call[0]==='ticket'||$call[0]==='team';}),'Players cannot use the manage action to read unrestricted tickets.');
[$html,$dom,$service]=supportUiRender('view');
supportUiCheck(in_array(['ticket',7,19],$service->calls,true),'Player conversation requests enforce owner ID.');
supportUiCheck($dom->query('//article[contains(@class,"st-message")]')->length===2,'Original message and staff reply share the conversation.');
supportUiCheck(strpos($html,'HiddenStaff')===false&&strpos($html,'Administrator')!==false,'Staff account identities are masked.');
supportUiCheck($dom->query('//script|//article//b')->length===0&&strpos($html,'&lt;script&gt;')!==false,'Conversation text escapes HTML.');
supportUiCheck($dom->query('//button[@name="submit_reply"]')->length===1&&$dom->query('//input[@name="csrf_token"]')->length===1,'Open player thread retains the protected reply form.');
supportUiCheck($dom->query('//textarea[@name="reply" and @minlength="3" and @maxlength="1000"]')->length===1,'Reply controls use configured length limits.');
[$html,$dom]=supportUiRender('view',[],[],false,1,false,true);supportUiCheck($dom->query('//textarea[@name="reply"]')->length===0&&strpos($html,'conversation is closed')!==false,'Closed tickets display state without a reply form.');
[$html,$dom,$service]=supportUiRender('view',[],[],false,1,true);supportUiCheck(strpos($html,'Ticket not found.')!==false&&!array_filter($service->calls,static function($call){return $call[0]==='replies';}),'Missing or inaccessible tickets never load replies.');
[$html,$dom,$service]=supportUiRender('list',[],[],true);supportUiCheck($dom->query('//section[@id="admin"]')->length===0&&in_array(['list',19,50],$service->calls,true)&&!array_filter($service->calls,static function($call){return $call[0]==='team';}),'My tickets shows and loads only the personal inbox for staff.');
supportUiCheck($dom->query('//nav[contains(@class,"st-navigation")]/a[@aria-current="page"]')->length===1&&$dom->query('//nav/a[@aria-current="page"]')->item(0)->textContent==='My tickets','Personal tab alone is highlighted.');
[$html,$dom,$service]=supportUiRender('list',['m'=>'admin'],[],true);supportUiCheck($dom->query('//section[@id="admin"]')->length===1&&$dom->query('//a[contains(@class,"st-ticket-row")]')->length===0&&in_array(['team',null,500],$service->calls,true)&&!array_filter($service->calls,static function($call){return $call[0]==='list';}),'Team tab shows and loads only the staff inbox.');
supportUiCheck($dom->query('//nav/a[@aria-current="page"]')->length===1&&$dom->query('//nav/a[@aria-current="page"]')->item(0)->textContent==='Team inbox','Team tab alone is highlighted.');
[$html,$dom,$service]=supportUiRender('list',['m'=>'admin','status'=>'closed'],[],true);supportUiCheck(in_array(['team','closed',500],$service->calls,true)&&$dom->query('//a[contains(@class,"st-ticket-row")]')->length===0,'Team status filters preserve the selected inbox.');
[$html,$dom,$service]=supportUiRender('list',['m'=>'admin']);supportUiCheck($dom->query('//section[@id="admin"]')->length===0&&in_array(['list',19,50],$service->calls,true)&&!array_filter($service->calls,static function($call){return $call[0]==='team';}),'Players cannot select or load the staff inbox through query parameters.');
[$html,$dom,$service]=supportUiRender('manage',[],[],true);
supportUiCheck(in_array(['ticket',7,null],$service->calls,true),'Only staff requests unrestricted conversation data.');
supportUiCheck($dom->query('//button[@name="submit_admin_reply"]')->length===1&&$dom->query('//button[@name="submit_admin_status"]')->length===1,'Staff reply and status actions remain available.');
supportUiCheck($dom->query('//form[@data-support-confirm]//input[@name="confirm_delete" and @required]')->length===1,'Destructive action requires an explicit checkbox and confirmation.');
supportUiCheck(strpos($html,'HiddenStaff')===false&&$dom->query('//input[@name="csrf_token"]')->length===3,'All staff mutations are protected and mask staff identities.');
[$html,$dom]=supportUiRender('new',[],['subject'=>'Saved "subject" <x>','message'=>'Retained <text>','category'=>'Account']);
supportUiCheck($dom->query('//input[@name="subject"]')->item(0)->getAttribute('value')==='Saved "subject" <x>','Failed submission retains an escaped subject.');
supportUiCheck($dom->query('//textarea[@name="message"]')->item(0)->textContent==='Retained <text>','Failed submission retains message text.');
supportUiCheck($dom->query('//option[@selected and @value="Account"]')->length===1,'Failed submission retains its category.');
supportUiCheck($dom->query('//textarea[@name="message" and @maxlength="1000"]')->length===1,'Creation uses the configured message length.');
[$html,$dom]=supportUiRender('new',[],[],false,5);supportUiCheck($dom->query('//button[@name="submit_ticket" and @disabled]')->length===1&&strpos($html,'limit reached')!==false,'Ticket capacity is visible and disables creation at the limit.');
[$html,$dom]=supportUiRender('list',['empty_fixture'=>true]);supportUiCheck($dom->query('//div[contains(@class,"st-empty")]//a')->length===1&&strpos($html,'No tickets here yet')!==false,'An empty inbox offers a clear creation action.');
echo "PASS: $checks support interface checks. Synthetic tickets only; no live account or ticket writes.\n";
