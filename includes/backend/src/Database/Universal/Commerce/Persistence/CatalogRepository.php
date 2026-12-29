<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Persistence;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;

/** Immutable imports; activation is a single audited transaction, allowing instant rollback. */
final class CatalogRepository
{
    private SqlConnectionInterface $db;
    private string $schema;
    private array $tableExistsCache = [];
    private array $itemCache = [];
    public function __construct(SqlConnectionInterface $db,string $schema='dbo'){$this->db=$db;$this->schema=$schema;Sql::identifier($schema);}
    private function table(string $name):string{return Sql::table($this->schema,$name);}
    private function tableExists(string $name):bool
    {
        if($this->db->driver()==='synthetic')return true;
        if(isset($this->tableExistsCache[$name]))return $this->tableExistsCache[$name];
        $row=$this->db->fetchOne("SELECT OBJECT_ID(:name,'U') AS object_id",['name'=>$this->schema.'.'.$name]);
        return $this->tableExistsCache[$name] = !empty($row['object_id']);
    }
    public function versions():array{if(!$this->tableExists('ZendaWeb_item_catalog_versions'))return [];return $this->db->fetchAll('SELECT id,version_tag,emulator_profile,raw_file_hash,is_active,created_at FROM '.$this->table('ZendaWeb_item_catalog_versions').' ORDER BY id DESC');}
    public function active():?array{if(!$this->tableExists('ZendaWeb_item_catalog_versions'))return null;return $this->db->fetchOne('SELECT id,version_tag,emulator_profile,raw_file_hash,is_active FROM '.$this->table('ZendaWeb_item_catalog_versions').' WHERE is_active=1');}
    public function items(int $versionId,int $limit=100):array
    {
        if($versionId<1||$limit<0||$limit>50000)throw new \DomainException('Invalid catalog page.');
        if(!$this->tableExists('ZendaWeb_item_catalog'))return [];
        $top = $limit > 0 ? 'TOP ('.$limit.') ' : '';
        return array_map([self::class,'hydrate'],$this->db->fetchAll('SELECT '.$top.'id,version_id,item_group,item_index,name,width,height,slot,max_durability,max_level,class_flags = CAST(class_flags AS VARCHAR(MAX)),raw_attributes = CAST(raw_attributes AS VARCHAR(MAX)) FROM '.$this->table('ZendaWeb_item_catalog').' WHERE version_id=:version ORDER BY item_group,item_index',['version'=>$versionId]));
    }
    public function item(int $group,int $index):?array
    {
        $cacheKey = $group.':'.$index;
        if(array_key_exists($cacheKey, $this->itemCache)) return $this->itemCache[$cacheKey];
        if(!$this->tableExists('ZendaWeb_item_catalog')) return $this->itemCache[$cacheKey] = null;
        $row=$this->db->fetchOne('SELECT c.id,c.version_id,c.item_group,c.item_index,c.name,c.width,c.height,c.slot,c.max_durability,c.max_level,class_flags = CAST(c.class_flags AS VARCHAR(MAX)),raw_attributes = CAST(c.raw_attributes AS VARCHAR(MAX)) FROM '.$this->table('ZendaWeb_item_catalog').' c INNER JOIN '.$this->table('ZendaWeb_item_catalog_versions').' v ON v.id=c.version_id WHERE v.is_active=1 AND c.item_group=:group AND c.item_index=:index',['group'=>$group,'index'=>$index]);
        return $this->itemCache[$cacheKey] = ($row ? self::hydrate($row) : null);
    }
    private static function hydrate(array $row):array
    {
        foreach(['id','version_id','item_group','item_index','width','height','slot','max_durability','max_level'] as $key)if(isset($row[$key]))$row[$key]=(int)$row[$key];
        $row['group']=$row['item_group'];$row['index']=$row['item_index'];
        $row['class_flags']=Sql::decode($row['class_flags']);$row['classes']=$row['class_flags'];$row['raw_attributes']=Sql::decode($row['raw_attributes']);return $row;
    }
    public function import(array $parsed,string $tag,string $actor,string $ip):array
    {
        CoreSchema::assertReady($this->db,$this->schema);
        Sql::text($tag,50,'catalog version');
        if(!preg_match('/\A[a-z0-9_-]{1,30}\z/D',(string)($parsed['profile']??''))||!preg_match('/\A[a-f0-9]{64}\z/D',(string)($parsed['hash']??''))||!is_array($parsed['items']??null)||!$parsed['items']||count($parsed['items'])>32768)throw new \DomainException('Invalid parsed item catalog.');
        return $this->db->transaction(function()use($parsed,$tag,$actor,$ip):array{
            $this->lock();
            $found=$this->db->fetchOne('SELECT id FROM '.$this->table('ZendaWeb_item_catalog_versions').' WITH (UPDLOCK,HOLDLOCK) WHERE version_tag=:tag',['tag'=>$tag]);
            if($found)throw new \DomainException('That catalog version tag already exists.');
            $version=$this->db->fetchOne('INSERT INTO '.$this->table('ZendaWeb_item_catalog_versions').' (version_tag,emulator_profile,raw_file_hash,is_active) OUTPUT INSERTED.id VALUES (:tag,:profile,:hash,0)',['tag'=>$tag,'profile'=>$parsed['profile'],'hash'=>$parsed['hash']]);
            if(!$version||!(int)$version['id'])throw new \RuntimeException('Could not allocate a catalog version.');
            $id=(int)$version['id'];
            foreach($parsed['items'] as $item){
                $group=$item['group']??$item['item_group']??null;$index=$item['index']??$item['item_index']??null;
                foreach(['width'=>8,'height'=>32,'max_durability'=>255,'max_level'=>15] as $key=>$max){
                    if(!is_int($item[$key]??null)||$item[$key]<0||$item[$key]>$max)throw new \DomainException('Invalid catalog item '.$key.'.');
                }
                if(!is_int($group)||$group<0||$group>255||!is_int($index)||$index<0||$index>32767||$item['width']===0||$item['height']===0)throw new \DomainException('Invalid catalog item address or dimensions.');
                $this->db->execute('INSERT INTO '.$this->table('ZendaWeb_item_catalog').' (version_id,item_group,item_index,name,width,height,slot,max_durability,max_level,class_flags,raw_attributes) VALUES (:version,:group,:index,:name,:width,:height,:slot,:durability,:level,:classes,:raw)',[
                    'version'=>$id,'group'=>$group,'index'=>$index,'name'=>Sql::text((string)($item['name']??''),300,'item name'),
                    'width'=>$item['width'],'height'=>$item['height'],'slot'=>(int)($item['slot']??-1),'durability'=>$item['max_durability'],'level'=>$item['max_level'],
                    'classes'=>Sql::json($item['class_flags']??$item['classes']??[]),'raw'=>Sql::json($item['raw_attributes']??[])]);
            }
            Audit::record($this->db,$this->schema,$actor,$ip,'CATALOG_IMPORT','catalog:'.$id,[],['version_tag'=>$tag,'profile'=>$parsed['profile'],'hash'=>$parsed['hash'],'items'=>count($parsed['items'])]);
            return ['id'=>$id,'version_tag'=>$tag,'items'=>count($parsed['items']),'is_active'=>false];
        });
    }
    public function activate(int $id,string $actor,string $ip):void
    {
        CoreSchema::assertReady($this->db,$this->schema);
        if($id<1)throw new \DomainException('Choose a catalog version.');
        $this->db->transaction(function()use($id,$actor,$ip):void{
            $this->lock();$before=$this->active();
            $version=$this->db->fetchOne('SELECT v.id FROM '.$this->table('ZendaWeb_item_catalog_versions').' v WITH (UPDLOCK,HOLDLOCK) WHERE v.id=:id AND EXISTS (SELECT 1 FROM '.$this->table('ZendaWeb_item_catalog').' c WHERE c.version_id=v.id)',['id'=>$id]);
            if(!$version)throw new \DomainException('The catalog version is empty or missing.');
            $this->db->execute('UPDATE '.$this->table('ZendaWeb_item_catalog_versions').' SET is_active=0 WHERE is_active=1');
            if($this->db->execute('UPDATE '.$this->table('ZendaWeb_item_catalog_versions').' SET is_active=1 WHERE id=:id',['id'=>$id])!==1)throw new \RuntimeException('Could not activate the catalog.');
            Audit::record($this->db,$this->schema,$actor,$ip,'CATALOG_ACTIVATE','catalog:'.$id,$before??[],['id'=>$id]);
            $this->itemCache = [];
        });
    }
    /** Editing preserves the original version and raw import, creating an inactive revision. */
    public function reviseItem(int $versionId,int $group,int $index,array $changes,string $tag,string $actor,string $ip):array
    {
        CoreSchema::assertReady($this->db,$this->schema);
        Sql::text($tag,50,'catalog revision');
        $allowed=['name','width','height','slot','max_durability','max_level','class_flags'];
        if(!$changes||array_diff(array_keys($changes),$allowed))throw new \DomainException('Choose editable catalog properties.');
        foreach(['width'=>[1,8],'height'=>[1,32],'slot'=>[-1,255],'max_durability'=>[0,255],'max_level'=>[0,15]] as $key=>$bounds)
            if(isset($changes[$key])&&(!is_int($changes[$key])||$changes[$key]<$bounds[0]||$changes[$key]>$bounds[1]))throw new \DomainException('Invalid catalog revision '.$key.'.');
        if(isset($changes['name']))Sql::text($changes['name'],300,'item name');
        if(isset($changes['class_flags'])){
            if(!is_array($changes['class_flags'])||count($changes['class_flags'])>16)throw new \DomainException('Invalid class eligibility.');
            foreach($changes['class_flags'] as $flag)if(!is_int($flag)||$flag<0||$flag>4)throw new \DomainException('Invalid class eligibility.');
        }
        return $this->db->transaction(function()use($versionId,$group,$index,$changes,$tag,$actor,$ip):array{
            $this->lock();$version=$this->db->fetchOne('SELECT emulator_profile,raw_file_hash FROM '.$this->table('ZendaWeb_item_catalog_versions').' WITH (UPDLOCK,HOLDLOCK) WHERE id=:id',['id'=>$versionId]);
            $original=$this->db->fetchOne('SELECT id,version_id,item_group,item_index,name,width,height,slot,max_durability,max_level,class_flags = CAST(class_flags AS VARCHAR(MAX)),raw_attributes = CAST(raw_attributes AS VARCHAR(MAX)) FROM '.$this->table('ZendaWeb_item_catalog').' WHERE version_id=:version AND item_group=:group AND item_index=:index',['version'=>$versionId,'group'=>$group,'index'=>$index]);
            if(!$version||!$original)throw new \DomainException('Choose an existing catalog item.');
            if(in_array($version['emulator_profile'],['kayito97k','classic97d'],true)&&($changes['max_level']??(int)$original['max_level'])>11)throw new \DomainException('Classic catalog items cannot exceed +11.');
            if($this->db->fetchOne('SELECT id FROM '.$this->table('ZendaWeb_item_catalog_versions').' WHERE version_tag=:tag',['tag'=>$tag]))throw new \DomainException('That catalog version tag already exists.');
            $insert=$this->db->fetchOne('INSERT INTO '.$this->table('ZendaWeb_item_catalog_versions').' (version_tag,emulator_profile,raw_file_hash,is_active) OUTPUT INSERTED.id VALUES (:tag,:profile,:hash,0)',['tag'=>$tag,'profile'=>$version['emulator_profile'],'hash'=>$version['raw_file_hash']]);
            $id=(int)($insert['id']??0);if(!$id)throw new \RuntimeException('Could not initialize the revision.');
            $this->db->execute('INSERT INTO '.$this->table('ZendaWeb_item_catalog').' (version_id,item_group,item_index,name,width,height,slot,max_durability,max_level,class_flags,raw_attributes) SELECT :new_version,item_group,item_index,name,width,height,slot,max_durability,max_level,class_flags,raw_attributes FROM '.$this->table('ZendaWeb_item_catalog').' WHERE version_id=:old_version',['new_version'=>$id,'old_version'=>$versionId]);
            $sets=[];$params=['version'=>$id,'group'=>$group,'index'=>$index];
            foreach($changes as $column=>$value){$sets[]=Sql::identifier($column).'=:'.$column;$params[$column]=$column==='class_flags'?Sql::json($value):$value;}
            $raw=Sql::decode($original['raw_attributes']);$raw['admin_revision']=['parent_version'=>$versionId,'changes'=>$changes];$sets[]='raw_attributes=:raw';$params['raw']=Sql::json($raw);
            if($this->db->execute('UPDATE '.$this->table('ZendaWeb_item_catalog').' SET '.implode(',',$sets).' WHERE version_id=:version AND item_group=:group AND item_index=:index',$params)!==1)throw new \RuntimeException('The catalog revision failed.');
            Audit::record($this->db,$this->schema,$actor,$ip,'CATALOG_REVISE','catalog:'.$id,['source'=>$versionId,'group'=>$group,'index'=>$index],$changes);
            return ['id'=>$id,'version_tag'=>$tag,'is_active'=>false];
        });
    }
    private function lock():void
    {
        $lock=$this->db->fetchOne("DECLARE @r INT; EXEC @r=sys.sp_getapplock @Resource=:resource,@LockMode='Exclusive',@LockOwner='Transaction',@LockTimeout=5000; SELECT @r AS lock_result",['resource'=>'commerce:catalog:'.$this->schema]);
        if(!$lock||(int)$lock['lock_result']<0)throw new \RuntimeException('The item catalog is busy.');
    }
}
