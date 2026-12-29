<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Items;

/** Persistence is injected; parsing never opens the installed CMS or a database. */
final class ItemCatalogService
{
    private object $repository;
    public function __construct(object $repository){$this->repository=$repository;}
    public function versions():array{return $this->repository->versions();}
    public function items(int $versionId,int $limit=100):array{return $this->repository->items($versionId,$limit);}
    public function active():?array{return $this->repository->active();}
    public function item(int $group,int $index):?array{return $this->repository->item($group,$index);}
    public function definition(int $group,int $index):?array
    {
        $row=$this->item($group,$index);
        if(is_array($row))return $row;
        // Profile metadata fallback when database catalog row is absent
        if (class_exists(\WebEngine\Backend\Game\InventoryFormats::class)) {
            try {
                $meta = \WebEngine\Backend\Game\InventoryFormats::itemMetadata($group, $index);
                if (is_array($meta)) {
                    return [
                        'item_group'=>$group,
                        'item_index'=>$index,
                        'name'=>(string)($meta['name'] ?? ('Item ('.$group.','.$index.')')),
                        'width'=>max(1, (int)($meta['x'] ?? $meta['width'] ?? 1)),
                        'height'=>max(1, (int)($meta['y'] ?? $meta['height'] ?? 1)),
                        'slot'=>(int)($meta['slot'] ?? -1),
                        'max_durability'=>255,
                        'max_level'=>15,
                        'class_flags'=>[],
                        'raw_attributes'=>$meta,
                    ];
                }
            } catch (\Throwable $ignored) {}
        }
        // Fallback default dimensions by item group when catalog row is absent
        $defaultDims=[
            0=>[1,3],1=>[2,3],2=>[1,3],3=>[2,4],4=>[2,4],5=>[1,4],
            6=>[2,2],7=>[2,2],8=>[2,3],9=>[2,2],10=>[2,2],11=>[2,2],
            12=>[3,2],13=>[1,1],14=>[1,1],15=>[1,2],
        ];
        [$w,$h]=$defaultDims[$group]??[1,1];
        return [
            'item_group'=>$group,
            'item_index'=>$index,
            'name'=>'Item ('.$group.','.$index.')',
            'width'=>$w,
            'height'=>$h,
            'slot'=>-1,
            'max_durability'=>255,
            'max_level'=>15,
            'class_flags'=>[],
            'raw_attributes'=>[],
        ];
    }
    public function dimensions(int $group,int $index):array
    {
        $def=$this->definition($group,$index);
        return [
            'width'=>max(1,(int)($def['width']??1)),
            'height'=>max(1,(int)($def['height']??1)),
        ];
    }
    public function activate(int $id,string $actor,string $ip):void{$this->repository->activate($id,$actor,$ip);}
    public function reviseItem(int $versionId,int $group,int $index,array $changes,string $tag,string $actor,string $ip):array
    {
        if($versionId<1||$group<0||$group>31||$index<0||$index>511||!preg_match('/^[A-Za-z0-9][A-Za-z0-9._ -]{0,49}$/D',$tag))throw new \DomainException('Invalid catalog revision.');
        return $this->repository->reviseItem($versionId,$group,$index,$changes,$tag,$actor,$ip);
    }
    public function importText(string $text,string $profile,string $tag,string $actor,string $ip,array $mapping=[],string $format='txt'):array
    {
        if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9._ -]{0,49}$/D',$tag))throw new \DomainException('Use a bounded catalog version tag.');
        if(!in_array($format,['txt','xml'],true))throw new \DomainException('Unsupported catalog file format.');
        $parsed=$format==='txt'?(new ItemTxtParser())->parse($text,$profile,$mapping):(new ItemXmlParser())->parse($text,$profile,$mapping);
        return $this->repository->import($parsed,$tag,$actor,$ip);
    }
}
