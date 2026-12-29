<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Persistence;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;

/** Backend recipe definitions only. Saving never rolls a recipe or touches game items. */
class RecipeRepository
{
    private SqlConnectionInterface $db;
    private string $schema;
    private array $capabilities;
    private $validator;
    public function __construct(SqlConnectionInterface $db,string $schema='dbo',array $capabilities=[],?callable $validator=null){$this->validator=$validator;$this->db=$db;$this->schema=$schema;$this->capabilities=$capabilities;Sql::identifier($schema);}
    private function table(string $name):string{return Sql::table($this->schema,$name);}
    private function tableExists(string $name):bool
    {
        if($this->db->driver()==='synthetic')return true;
        $row=$this->db->fetchOne("SELECT OBJECT_ID(:name,'U') AS object_id",['name'=>$this->schema.'.'.$name]);
        return !empty($row['object_id']);
    }
    public function list():array
    {
        if(!$this->tableExists('ZendaWeb_recipes'))return [];
        $rows=$this->db->fetchAll('SELECT id,code,name,base_success_rate,max_success_rate,failure_behavior,active_from,active_until,is_enabled,restrictions = CAST(restrictions AS VARCHAR(MAX)) FROM '.$this->table('ZendaWeb_recipes').' ORDER BY id DESC');
        foreach($rows as &$row){
            $r=Sql::decode($row['restrictions']??'{}');
            if(($row['failure_behavior']??'')==='DOWNGRADE_RANDOM'&&(($r['failure_behavior']??'')==='DOWNGRADE_STEP'||!empty($r['downgrade_levels']))){
                $row['failure_behavior']='DOWNGRADE_STEP';
            }
            $row['workshop_type']=$r['workshop_type']??'';
            $row['category']=$r['category']??'custom_examples';
            $row['description']=$r['description']??'';
            $row['is_official']=!empty($r['is_official']);
            unset($row['restrictions']);
        }unset($row);
        return $rows;
    }
    public function get(int $id):?array
    {
        if(!$this->tableExists('ZendaWeb_recipes'))return null;
        $recipe=$this->db->fetchOne('SELECT id,code,name,base_success_rate,max_success_rate,failure_behavior,active_from,active_until,is_enabled,restrictions = CAST(restrictions AS VARCHAR(MAX)) FROM '.$this->table('ZendaWeb_recipes').' WHERE id=:id',['id'=>$id]);if(!$recipe)return null;
        $recipe['restrictions']=Sql::decode($recipe['restrictions']);$recipe['is_enabled']=(bool)$recipe['is_enabled'];
        if(($recipe['failure_behavior']??'')==='DOWNGRADE_RANDOM'&&(($recipe['restrictions']['failure_behavior']??'')==='DOWNGRADE_STEP'||!empty($recipe['restrictions']['downgrade_levels']))){
            $recipe['failure_behavior']='DOWNGRADE_STEP';
        }
        foreach(['id','base_success_rate','max_success_rate'] as $key)$recipe[$key]=(int)$recipe[$key];
        $recipe['category']=$recipe['restrictions']['category']??'custom_examples';
        $recipe['description']=$recipe['restrictions']['description']??'';
        $recipe['is_official']=!empty($recipe['restrictions']['is_official']);
        $recipe['components']=$this->db->fetchAll('SELECT role,rules_json = CAST(rules_json AS VARCHAR(MAX)),weight FROM '.$this->table('ZendaWeb_recipe_components').' WHERE recipe_id=:id ORDER BY id',['id'=>$id]);
        foreach($recipe['components'] as &$component){$component['rules']=Sql::decode($component['rules_json']);unset($component['rules_json']);$component['weight']=(int)$component['weight'];}unset($component);
        return $recipe;
    }
    public function save(array $recipe,string $actor,string $ip):array
    {
        CoreSchema::assertReady($this->db,$this->schema);
        if(!isset($recipe['restrictions'])||!is_array($recipe['restrictions']))$recipe['restrictions']=[];
        if(isset($recipe['category'])&&!isset($recipe['restrictions']['category']))$recipe['restrictions']['category']=(string)$recipe['category'];
        if(isset($recipe['description'])&&!isset($recipe['restrictions']['description']))$recipe['restrictions']['description']=(string)$recipe['description'];
        if(isset($recipe['is_official'])&&!isset($recipe['restrictions']['is_official']))$recipe['restrictions']['is_official']=(bool)$recipe['is_official'];
        $recipe=$this->validateRecipe($recipe,$this->capabilities);
        return $this->db->transaction(function()use($recipe,$actor,$ip):array{
            return $this->saveInTransaction($recipe,$actor,$ip);
        });
    }
    /** Caller owns the transaction; never used without validation. */
    private function saveInTransaction(array $recipe,string $actor,string $ip,?string &$stage=null):array
    {
            // Only fixed operation labels and validated recipe codes enter diagnostics.
            $saving='saving recipe '.$recipe['code'];
            $stage=$saving.' (reading the existing definition)';
            $before=null;$id=(int)($recipe['id']??0);
            if($id){$locked=$this->db->fetchOne('SELECT id FROM '.$this->table('ZendaWeb_recipes').' WITH (UPDLOCK,HOLDLOCK) WHERE id=:id',['id'=>$id]);if(!$locked)throw new \DomainException('Recipe not found.');$before=$this->get($id);}
            $dbBehavior=$recipe['failure_behavior'];
            if($dbBehavior==='DOWNGRADE_STEP'){
                $dbBehavior='DOWNGRADE_RANDOM';
                $recipe['restrictions']['failure_behavior']='DOWNGRADE_STEP';
            }
            $values=['code'=>$recipe['code'],'name'=>$recipe['name'],'base'=>$recipe['base_success_rate'],'maximum'=>$recipe['max_success_rate'],'failure'=>$dbBehavior,'from'=>$recipe['active_from'],'until'=>$recipe['active_until'],'restrictions'=>Sql::json($recipe['restrictions']),'enabled'=>(int)$recipe['is_enabled']];
            $stage=$saving.' (writing recipe fields)';
            if($id){$values['id']=$id;$this->db->execute('UPDATE '.$this->table('ZendaWeb_recipes').' SET code=:code,name=:name,base_success_rate=:base,max_success_rate=:maximum,failure_behavior=:failure,active_from=:from,active_until=:until,restrictions=:restrictions,is_enabled=:enabled WHERE id=:id',$values);}
            else{$insert=$this->db->fetchOne('INSERT INTO '.$this->table('ZendaWeb_recipes').' (code,name,base_success_rate,max_success_rate,failure_behavior,active_from,active_until,restrictions,is_enabled) OUTPUT INSERTED.id VALUES (:code,:name,:base,:maximum,:failure,:from,:until,:restrictions,:enabled)',$values);$id=(int)($insert['id']??0);if(!$id)throw new \RuntimeException('Could not save the recipe.');}
            $stage=$saving.' (removing old components)';
            $this->db->execute('DELETE FROM '.$this->table('ZendaWeb_recipe_components').' WHERE recipe_id=:id',['id'=>$id]);
            foreach($recipe['components'] as $index=>$component){
                $stage=$saving.' (writing component '.($index+1).' '.$component['role'].')';
                $this->db->execute('INSERT INTO '.$this->table('ZendaWeb_recipe_components').' (recipe_id,role,rules_json,weight) VALUES (:recipe,:role,:rules,:weight)',['recipe'=>$id,'role'=>$component['role'],'rules'=>Sql::json($component['rules']),'weight'=>$component['weight']]);
            }
            $stage=$saving.' (recording the recipe audit)';
            Audit::record($this->db,$this->schema,$actor,$ip,'RECIPE_SAVE','recipe:'.$id,$before??[],$recipe);
            $stage=$saving.' (reading back the saved definition)';
            return $this->get($id)??[];
    }
    /** Replace only the reserved cfgp_ recipe set, with one rollback owner. */
    public function loadProfile(array $recipes,string $actor,string $ip):int
    {
        CoreSchema::assertReady($this->db,$this->schema);
        if (!$recipes || count($recipes)>200) throw new \DomainException('Invalid Workshop profile size.');
        $validated=[];
        foreach($recipes as $recipe){
            if (!is_array($recipe) || isset($recipe['id']) || strpos((string)($recipe['code']??''),'cfgp_')!==0) throw new \DomainException('Invalid managed recipe.');
            foreach(['category','description','is_official'] as $key) if(isset($recipe[$key]))$recipe['restrictions'][$key]=$recipe[$key];
            $recipe['restrictions']['description']='Config profile managed: '.(string)($recipe['description']??'');
            $recipe=$this->validateRecipe($recipe,$this->capabilities);
            if(isset($validated[$recipe['code']])) throw new \DomainException('Duplicate profile recipe code.');
            $validated[$recipe['code']]=$recipe;
        }
        $stage='opening the profile transaction';
        try{return $this->db->transaction(function()use($validated,$actor,$ip,&$stage):int{
            $stage='reading existing managed recipes';
            $existing=$this->db->fetchAll('SELECT id,code,restrictions = CAST(restrictions AS VARCHAR(MAX)) FROM '.$this->table('ZendaWeb_recipes')." WITH (UPDLOCK,HOLDLOCK) WHERE code LIKE 'cfgp[_]%' ");
            $ids=[];
            foreach($existing as $row){
                $rules=Sql::decode($row['restrictions']??'{}');
                if(strpos((string)($rules['description']??''),'Config profile managed: ')!==0) throw new \DomainException('A manually created recipe uses a reserved cfgp_ code. Rename it before loading a profile.');
                $ids[$row['code']]=(int)$row['id'];
            }
            foreach($existing as $row){
                if(isset($validated[$row['code']]))continue;
                $stage='disabling an obsolete managed recipe';
                $this->db->execute('UPDATE '.$this->table('ZendaWeb_recipes').' SET is_enabled=0 WHERE id=:id',['id'=>(int)$row['id']]);
                Audit::record($this->db,$this->schema,$actor,$ip,'PROFILE_RECIPE_DISABLE','recipe:'.$row['id'],[],['is_enabled'=>false]);
            }
            foreach($validated as $code=>$recipe){
                $stage='saving recipe '.$code;
                if(isset($ids[$code]))$recipe['id']=$ids[$code];
                $saved=$this->saveInTransaction($recipe,$actor,$ip,$stage);
                // Prove the runtime reader can load the stored definition before
                // committing the pack or reporting success to the operator.
                if(!$saved)throw new \DomainException('The saved Workshop recipe could not be read back. The profile transaction will be rolled back.');
                $saved=$this->validateRecipe($saved,$this->capabilities);
                $expected=$recipe;
                if($expected['failure_behavior']==='DOWNGRADE_STEP')$expected['restrictions']['failure_behavior']='DOWNGRADE_STEP';
                foreach(['id','category','description','is_official'] as $key){unset($saved[$key],$expected[$key]);}
                foreach($expected as $key=>$value){
                    if(!array_key_exists($key,$saved)||$saved[$key]!=$value)throw new \DomainException('The saved Workshop recipe does not match the requested profile: '.$key.'. The profile transaction will be rolled back.');
                }
            }
            $stage='recording the profile audit';
            Audit::record($this->db,$this->schema,$actor,$ip,'WORKSHOP_PROFILE_LOAD','recipes:cfgp',[],['codes'=>array_keys($validated)]);
            $stage='committing the verified profile';
            return count($validated);
        });}catch(DatabaseOperationException $error){
            throw new \DomainException('Workshop profile failed while '.$stage.'.'.$error->diagnostic().' '.$error->guidance().' Check the Recipes tab before retrying.',0,$error);
        }
    }
    public function delete(int $id,string $actor,string $ip):bool
    {
        CoreSchema::assertReady($this->db,$this->schema);
        return $this->db->transaction(function()use($id,$actor,$ip):bool{
            $before=$this->get($id);
            if(!$before)return false;
            $this->db->execute('DELETE FROM '.$this->table('ZendaWeb_recipe_components').' WHERE recipe_id=:id',['id'=>$id]);
            $this->db->execute('DELETE FROM '.$this->table('ZendaWeb_recipes').' WHERE id=:id',['id'=>$id]);
            Audit::record($this->db,$this->schema,$actor,$ip,'RECIPE_DELETE','recipe:'.$id,$before,[]);
            return true;
        });
    }
    public function deleteMany(array $ids,string $actor,string $ip):int
    {
        $count=0;
        foreach($ids as $id){
            $id=(int)$id;
            if($id>0 && $this->delete($id,$actor,$ip)){
                $count++;
            }
        }
        return $count;
    }
    public function toggle(int $id,bool $enable,string $actor,string $ip):bool
    {
        CoreSchema::assertReady($this->db,$this->schema);
        return $this->db->transaction(function()use($id,$enable,$actor,$ip):bool{
            $before=$this->get($id);
            if(!$before)return false;
            $this->db->execute('UPDATE '.$this->table('ZendaWeb_recipes').' SET is_enabled=:enabled WHERE id=:id',['enabled'=>$enable?1:0,'id'=>$id]);
            Audit::record($this->db,$this->schema,$actor,$ip,'RECIPE_TOGGLE','recipe:'.$id,['is_enabled'=>$before['is_enabled']],['is_enabled'=>$enable]);
            return true;
        });
    }
    public function duplicate(int $id,string $actor,string $ip):array
    {
        $recipe=$this->get($id);
        if(!$recipe)throw new \DomainException('Recipe not found.');
        unset($recipe['id']);
        $baseCode=preg_replace('/_copy(_\d+)?$/','',$recipe['code']);
        $newCode=$baseCode.'_copy';
        $i=1;
        while($this->db->fetchOne('SELECT id FROM '.$this->table('ZendaWeb_recipes').' WHERE code=:code',['code'=>$newCode])){
            $i++;
            $newCode=$baseCode.'_copy_'.$i;
        }
        $recipe['code']=$newCode;
        $recipe['name']=$recipe['name'].' (Copy)';
        return $this->save($recipe,$actor,$ip);
    }
    public function findByCode(string $code): ?array
    {
        return $this->db->fetchOne('SELECT id FROM '.$this->table('ZendaWeb_recipes').' WHERE code=:code',['code'=>$code]);
    }
    private function validateRecipe(array $recipe,array $capabilities=[]):array
    {
        if ($this->validator === null) throw new \LogicException('Recipe writes require a caller-provided business validator.');
        return ($this->validator)($recipe,$capabilities);
    }
}
