<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce;

use WebEngine\Backend\Commerce\Contracts\WorkshopApplicationInterface;
use WebEngine\Backend\Commerce\Application\VaultSummary;

/** Prepared player page and session-bound submissions; game rules remain in Commerce Core. */
final class WorkshopPage
{
    public function handle(WorkshopApplicationInterface $application,string $account,string $method,array $query,array $post,array &$session,bool $csrfValid):array
    {
        // Workshop forms and receipt displays cannot cross a login/account change.
        if(($session['workshop_account']??null)!==$account){
            foreach(['workshop_requests','workshop_current','workshop_flash','workshop_receipt','workshop_selected_recipe'] as $key)unset($session[$key]);
            $session['workshop_account']=$account;
        }
        if($method==='POST'){
            $recipeId=0;$nonce=$post['workshop_nonce']??null;$gatewayAttempted=false;$hadFrozenPayload=false;
            try{
                if(!$csrfValid)throw new \DomainException('Invalid security token. Reload the page and try again.');
                if(!is_string($nonce)||!preg_match('/^[a-f0-9]{32}$/D',$nonce)||!isset($session['workshop_requests'][$nonce]))throw new \DomainException('This workshop form has expired. Reload the page.');
                $request=&$session['workshop_requests'][$nonce];$recipeId=(int)$request['recipe_id'];
                if(($request['account']??null)!==$account)throw new \DomainException('This Workshop form belongs to another account. Reload the page.');
                $hadFrozenPayload=isset($request['payload']);
                if(($post['workshop_action']??'mix')==='delivery'){
                    if(empty($request['complete'])||empty($request['result']['id']))throw new \DomainException('Select a completed mix to retry delivery.');
                    $request['result']=$application->deliver($account,(int)$request['result']['id']);
                    $session['workshop_receipt']=$nonce;
                    $session['workshop_flash']=['type'=>'info','text'=>($request['result']['status']??'')==='COMPLETED'?'Your mix delivery is complete.':'Delivery is still queued. It will retry when delivery is available.'];
                    return ['redirect'=>$recipeId,'active_tab'=>'workbench'];
                }
                $action=$post['workshop_action']??'mix';
                if(!in_array($action,['mix','recover'],true))throw new \DomainException('Select a valid Workshop action.');
                if(!empty($request['complete'])){
                    $session['workshop_receipt']=$nonce;
                    $session['workshop_flash']=['type'=>'info','text'=>'This mix was already submitted. Its result has not been rolled again.'];
                    return ['redirect'=>$recipeId,'active_tab'=>'workbench'];
                }
                if($action==='recover'){
                    if(!isset($request['payload']))throw new \DomainException('This mix has no pending submission to recover.');
                    $payload=$request['payload'];
                }else $payload=$application->submission($post);
                if($payload['recipe_id']!==$recipeId)throw new \DomainException('The selected recipe changed. Reload its form.');
                if(isset($request['payload'])&&$request['payload']!==$payload)throw new \DomainException('Retry the same pending mix before changing its ingredients.');
                if(array_diff($request['roles']??[],array_keys($payload['bindings']))!==[]||array_diff(array_keys($payload['bindings']),$request['roles']??[])!==[])throw new \DomainException('Choose the warehouse item for every preserved item and fusion donor.');
                if($payload['character']===''){
                $chars=$application->characters($account);
                    foreach($chars as $c){
                        $cName = trim((string)($c['name'] ?? $c['Name'] ?? ''));
                        if(empty($c['blocked']) && $cName !== ''){
                            $payload['character'] = $cName;
                            break;
                        }
                    }
                }
                $request['payload']=$payload;
                $gatewayAttempted=true;
                $vaultNum=(int)($payload['vault_number']??0);
                if($vaultNum>0){
                    $result=$application->execute($request['key'],$account,$recipeId,$payload['slots'],$payload['character'],$payload['bindings'],$vaultNum);
                }else{
                    $result=$application->execute($request['key'],$account,$recipeId,$payload['slots'],$payload['character'],$payload['bindings']);
                }
                $request['complete']=true;$request['result']=$result;
                $session['workshop_receipt']=$nonce;
                unset($session['workshop_current'][$recipeId]);
                // Delivery is a separate, owned retry after the mix is durably committed.
                try{$request['result']=$application->deliver($account,(int)$result['id']);}
                catch(\Throwable $deliveryError){$request['delivery_pending']=true;}
                $success=!empty($result['outcome']['success']);
                $session['workshop_flash']=['type'=>$success?'success':'info','text'=>$success?'Mix successful. Your configured rewards have been created.':'The mix failed. The configured ingredient failure rules were applied.',
                    'transaction_id'=>(int)($result['id']??0),'success'=>$success,'rate'=>(int)($result['outcome']['effective_rate']??0)];
            }catch(\DomainException $error){
                $session['workshop_flash']=['type'=>'error','text'=>$error->getMessage()];
                if($gatewayAttempted&&!$hadFrozenPayload&&($action??'mix')!=='recover'&&isset($request)&&empty($request['complete'])){
                    unset($request['payload']);$request['key']=$application->mixKey();
                }
            }catch(\Throwable $error){
                // Keep the exact key and payload after an uncertain failure; a retry cannot reroll.
                $session['workshop_flash']=['type'=>'error','text'=>'The mix could not be confirmed. Retry the same selection to recover its result.'];
                return ['redirect'=>$recipeId,'active_tab'=>'workbench','error'=>$error];
            }
            return ['redirect'=>$recipeId,'active_tab'=>'workbench'];
        }
        $recipes=$application->recipes();$selected=null;$requested=$query['recipe']??null;
        if(!isset($query['recipe'])&&($query['tab']??null)==='workbench')$requested=$session['workshop_selected_recipe']??null;
        foreach($recipes as $candidate){
            if((is_string($requested)||is_int($requested))&&(string)($candidate['id']??'')===(string)$requested){$selected=$candidate;break;}
        }
        $tab=($query['tab']??null)==='workbench'||(!isset($query['tab'])&&$selected!==null)?'workbench':'recipes';
        if($selected===null&&isset($query['recipe']))$tab='recipes';
        if($selected!==null&&$tab==='workbench')$session['workshop_selected_recipe']=(int)$selected['id'];
        $presenter=new WorkshopPresenter([$application,'itemDefinition'],$application->vocabulary());
        $recipeCards=[];foreach($recipes as $recipe)$recipeCards[]=$presenter->recipe($recipe);
        $flash=$session['workshop_flash']??null;unset($session['workshop_flash']);
        $receiptNonce=$session['workshop_receipt']??null;
        $receipt=is_string($receiptNonce)?($session['workshop_requests'][$receiptNonce]??null):null;
        $pending=[];foreach($session['workshop_requests']??[] as $pendingNonce=>$request){
            if(empty($request['complete'])&&isset($request['payload']))$pending[]=['nonce'=>$pendingNonce,'recipe_id'=>$request['recipe_id']];
        }
        // The vault a tab names is read by the one owner of the vault
        // vocabulary, so a link that names it the way every form in the
        // platform names it still shows that vault.
        $requestedVault=VaultSummary::requestedNumber($query);
        $selectedVault=$requestedVault===null?0:min(1000,$requestedVault);
        $view=['active_tab'=>$tab,'recipes'=>$recipes,'recipe_cards'=>$recipeCards,'recipe'=>$selected,
            'recipe_card'=>$selected===null?null:$presenter->recipe($selected),'flash'=>$flash,'warehouse'=>['items'=>[]],'characters'=>[],
            'selected_vault'=>$selectedVault,'vault_summary'=>null,'vaults'=>[],'vault_lookup_failed'=>false,'nonce'=>'','payload'=>['slots'=>[],'bindings'=>[],'character'=>''],'binding_roles'=>[],
            'receipt'=>is_array($receipt)?$receipt+['nonce'=>$receiptNonce]:null,'pending'=>$pending];
        if(is_array($receipt)&&!empty($receipt['result']['id'])){
            try{
                $state=$application->results($account,(int)$receipt['result']['id']);
                $view['receipt']['result']=$state;
                $view['receipt']=array_merge($view['receipt'],$presenter->receipt($state));
            }catch(\Throwable $error){
                // A display failure cannot execute a recipe or change an already committed receipt.
                $view['receipt']=array_merge($view['receipt'],['result_cards'=>[],'failure_cards'=>[],
                    'status_label'=>'Result details are temporarily unavailable. Retry delivery or reload.','success'=>$receipt['result']['outcome']['success']??null]);
            }
        }
        // The vault tabs are workbench chrome, so the list is only read when a
        // workbench is actually rendered. A failed lookup is not a vault:
        // inventing "Primary Vault #0" here would tell the player they own a
        // destination this deployment could not confirm, and the page would
        // then offer it for delivery. The page reports no vaults and says why.
        if($tab==='workbench'){
            $vaultSummary=null;$vaultLookupFailed=false;
            try{$vaultSummary=$application->vaults($account);}
            catch(\Throwable $ignoreVaultEx){$vaultSummary=null;$vaultLookupFailed=true;}
            if($vaultSummary===null)$vaultLookupFailed=true;
            $view['vault_summary']=$vaultSummary;
            $view['vaults']=is_array($vaultSummary)?($vaultSummary['vaults']??[]):[];
            $view['vault_lookup_failed']=$vaultLookupFailed;
        }
        if($selected===null||$tab!=='workbench')return $view;
        foreach($selected['components'] as $component){
            if($component['role']!=='REWARD')continue;$rules=$component['rules'];
            if(isset($rules['source']))$view['binding_roles'][$rules['source']]='Preserved item';
            foreach($rules['merge']['sources']??[] as $donor)if(!isset($view['binding_roles'][$donor]))$view['binding_roles'][$donor]='Fusion donor';
        }
        $id=(int)$selected['id'];$nonce=$session['workshop_current'][$id]??null;
        if(!is_string($nonce)||!isset($session['workshop_requests'][$nonce])){
            $nonce=bin2hex(random_bytes(16));$session['workshop_current'][$id]=$nonce;
            $session['workshop_requests'][$nonce]=['account'=>$account,'recipe_id'=>$id,'key'=>$application->mixKey(),'complete'=>false,'roles'=>array_keys($view['binding_roles'])];
            // Bound session retention, while preserving every current pending recipe.
            foreach(array_keys($session['workshop_requests']) as $old){
                if(count($session['workshop_requests'])<=20)break;
                if(!in_array($old,$session['workshop_current'],true))unset($session['workshop_requests'][$old]);
            }
        }
        if(!isset($session['workshop_requests'][$nonce]['payload'])&&($session['workshop_requests'][$nonce]['roles']??[])!==array_keys($view['binding_roles'])){
            $session['workshop_requests'][$nonce]['roles']=array_keys($view['binding_roles']);
            $session['workshop_requests'][$nonce]['key']=$application->mixKey();
        }
        $view['nonce']=$nonce;$view['payload']=$session['workshop_requests'][$nonce]['payload']??$view['payload'];
        $view['warehouse']=$selectedVault>0?$application->warehouse($account,$selectedVault):$application->warehouse($account);
        $view['characters']=$application->characters($account);
        foreach($view['warehouse']['items'] as $slot=>$item){
            $stats=$item['raw_item']??null;
            if(is_array($stats))$view['warehouse']['items'][$slot]=$presenter->item($stats,$item);
        }
        return $view;
    }
}
