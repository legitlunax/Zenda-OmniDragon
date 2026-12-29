<?php
declare(strict_types=1);
namespace WebEngine\Backend\Security;

/** Preserve article formatting while excluding active content from the shared website origin. */
final class NewsContent
{
    private const TAGS=['p','h1','h2','h3','h4','h5','h6','strong','b','em','i','u','s','small','span','div','br','hr','ul','ol','li','blockquote','pre','code','a','img','table','thead','tbody','tfoot','tr','th','td'];
    private const DROP=['script','style','iframe','object','embed','form','input','button','textarea','select','option','svg','math','link','meta','base'];
    public static function sanitize(string $html): string
    {
        if(strlen($html)>1048576||preg_match('//u',$html)!==1)throw new \DomainException('News content must be valid UTF-8 text of up to 1 MB.');
        $document=new \DOMDocument('1.0','UTF-8');$document->resolveExternals=false;$document->substituteEntities=false;
        $before=libxml_use_internal_errors(true);
        try{
            $document->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>',LIBXML_NONET);
            $body=$document->getElementsByTagName('body')->item(0);
            if(!$body)return '';
            $stylesheet='';
            foreach(iterator_to_array($document->getElementsByTagName('style')) as $style){
                if(strlen($stylesheet)+strlen($style->textContent)<=65536)$stylesheet.=self::stylesheet($style->textContent);
            }
            self::clean($body);
            $result='';foreach($body->childNodes as $node)$result.=$document->saveHTML($node);
            if($stylesheet!==''&&trim($result)!==''){
                $scope='we-news-'.substr(hash('sha256',$stylesheet),0,16);
                $elements=[];foreach($body->childNodes as $node)if($node instanceof \DOMElement||trim($node->textContent)!=='')$elements[]=$node;
                $wrapped=count($elements)===1&&$elements[0] instanceof \DOMElement&&$elements[0]->tagName==='div'&&$elements[0]->getAttribute('class')===$scope;
                if(!$wrapped)$result='<div class="'.$scope.'">'.$result.'</div>';
                $style=$document->createElement('style');$style->appendChild($document->createTextNode(self::stylesheet($stylesheet,$scope)));
                $result=$document->saveHTML($style).$result;
            }
            return trim($result);
        }finally{libxml_clear_errors();libxml_use_internal_errors($before);}
    }
    /**
     * The cover image an article carries, if it has one.
     *
     * The cover is the picture the news overview shows for the article. It is
     * marked with its own class so an editor can replace it without touching
     * the pictures the author placed inside the body.
     */
    public static function coverOf(string $html): string
    {
        if($html==='')return '';
        $document=self::document($html);
        if($document===null)return '';
        foreach($document->getElementsByTagName('img') as $image){
            if(!self::hasClass($image,'news-cover'))continue;
            return trim($image->getAttribute('src'));
        }
        return '';
    }

    /**
     * The article content with exactly one cover image: the chosen one.
     *
     * A cover that is not chosen any more leaves the article, and the body
     * the author wrote stays exactly as it was.
     */
    public static function withCover(string $html, string $cover): string
    {
        $content=trim(self::withoutCover($html));
        $cover=trim($cover);
        if($cover==='')return $content;
        return '<img class="news-cover" src="'.htmlspecialchars($cover,ENT_QUOTES,'UTF-8')
            .'" alt="" loading="lazy" width="1200" height="675">'.$content;
    }

    /** The article content without its cover image. */
    public static function withoutCover(string $html): string
    {
        if($html==='')return '';
        $document=self::document($html);
        if($document===null)return $html;
        $removed=false;
        foreach($document->getElementsByTagName('img') as $image){
            if(!self::hasClass($image,'news-cover'))continue;
            $image->parentNode->removeChild($image);
            $removed=true;
        }
        if(!$removed)return $html;
        $body=$document->getElementsByTagName('body')->item(0);
        if(!$body)return '';
        $result='';foreach($body->childNodes as $node)$result.=$document->saveHTML($node);
        return trim($result);
    }

    private static function document(string $html): ?\DOMDocument
    {
        $document=new \DOMDocument('1.0','UTF-8');$document->resolveExternals=false;$document->substituteEntities=false;
        $before=libxml_use_internal_errors(true);
        try{
            $document->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>',LIBXML_NONET);
            return $document;
        }catch(\Throwable $error){return null;}
        finally{libxml_clear_errors();libxml_use_internal_errors($before);}
    }

    private static function hasClass(\DOMElement $element, string $class): bool
    {
        foreach(preg_split('/\s+/',trim($element->getAttribute('class')))?:[] as $name)
            if($name===$class)return true;
        return false;
    }

    private static function clean(\DOMNode $parent): void
    {
        foreach(iterator_to_array($parent->childNodes) as $node){
            if($node instanceof \DOMComment){$parent->removeChild($node);continue;}
            if(!$node instanceof \DOMElement)continue;
            $tag=strtolower($node->tagName);
            if(in_array($tag,self::DROP,true)){$parent->removeChild($node);continue;}
            self::clean($node);
            if(!in_array($tag,self::TAGS,true)){
                while($node->firstChild)$parent->insertBefore($node->firstChild,$node);
                $parent->removeChild($node);continue;
            }
            $attributes=[];foreach(iterator_to_array($node->attributes) as $attribute)$attributes[$attribute->name]=$attribute->value;
            foreach(array_keys($attributes) as $attribute)$node->removeAttribute($attribute);
            if($tag==='a'&&isset($attributes['href'])&&self::url($attributes['href'])){
                $node->setAttribute('href',$attributes['href']);
                if(($attributes['target']??'')==='_blank'){$node->setAttribute('target','_blank');$node->setAttribute('rel','noopener noreferrer');}
            }
            if($tag==='img'){
                if(!isset($attributes['src'])||!self::url($attributes['src'])){$parent->removeChild($node);continue;}
                $node->setAttribute('src',$attributes['src']);$node->setAttribute('alt',substr($attributes['alt']??'',0,500));$node->setAttribute('loading','lazy');
                foreach(['width','height'] as $attribute)if(isset($attributes[$attribute])&&preg_match('/\A[1-9][0-9]{0,3}\z/D',$attributes[$attribute]))$node->setAttribute($attribute,$attributes[$attribute]);
            }
            if(isset($attributes['title']))$node->setAttribute('title',substr($attributes['title'],0,500));
            if(isset($attributes['class'])&&strlen($attributes['class'])<=200&&preg_match('/\A[A-Za-z0-9_-]+(?:\s+[A-Za-z0-9_-]+)*\z/D',$attributes['class']))$node->setAttribute('class',$attributes['class']);
            if(isset($attributes['id'])&&preg_match('/\A[A-Za-z_][A-Za-z0-9_-]{0,99}\z/D',$attributes['id']))$node->setAttribute('id',$attributes['id']);
            if(isset($attributes['style'])){
                $style=self::css($attributes['style']);
                if($style!=='')$node->setAttribute('style',$style);
            }
            if(in_array($tag,['td','th'],true))foreach(['colspan','rowspan'] as $attribute)if(isset($attributes[$attribute])&&preg_match('/\A[1-9][0-9]{0,2}\z/D',$attributes[$attribute]))$node->setAttribute($attribute,$attributes[$attribute]);
        }
    }
    /** Parse bounded stylesheet rules and prefix each selector with its article wrapper. */
    private static function stylesheet(string $source,string $scope='',int $depth=0): string
    {
        if(strlen($source)>65536||$depth>3)return '';
        $source=preg_replace('~/\*.*?\*/~s','',$source);
        $result='';$offset=0;$rules=0;$size=strlen($source);
        while($offset<$size&&$rules++<256){
            $open=strpos($source,'{',$offset);if($open===false)break;
            $selector=trim(substr($source,$offset,$open-$offset));
            $nesting=1;$close=$open+1;
            for(;$close<$size;$close++){
                if($source[$close]==='{')$nesting++;
                if($source[$close]==='}'&&--$nesting===0)break;
            }
            if($nesting!==0)break;
            $body=substr($source,$open+1,$close-$open-1);$offset=$close+1;
            if(preg_match('/\A@media\s+(?:screen\s+and\s+)?\((?:min|max)-width\s*:\s*[0-9]{1,4}px\)(?:\s+and\s+\((?:min|max)-width\s*:\s*[0-9]{1,4}px\))*\z/iD',$selector)){
                $inner=self::stylesheet($body,$scope,$depth+1);
                if($inner!=='')$result.=preg_replace('/\s+/',' ',$selector).'{'.$inner.'}';
                continue;
            }
            $declarations=self::css($body);if($declarations==='')continue;
            $selectors=[];
            $suffix='(?:[.#][a-z_][a-z0-9_-]*|:(?:hover|focus|first-child|last-child|nth-child\((?:[1-9][0-9]{0,2}|odd|even)\)))';
            $atom='(?:(?:'.implode('|',self::TAGS).'|\*)(?:'.$suffix.')*|(?:'.$suffix.')+)';
            foreach(explode(',',$selector) as $item){
                $item=trim(preg_replace('/\A\.we-news-[a-f0-9]{16}\s+/','',trim($item)));
                if(strlen($item)>300||!preg_match('/\A'.$atom.'(?:\s*(?:[>+~]\s*|\s+)'.$atom.')*\z/iD',$item))continue;
                $selectors[]=($scope!==''?'.'.$scope.' ':'').preg_replace('/\s+/',' ',$item);
            }
            if($selectors)$result.=implode(',',$selectors).'{'.$declarations.'}';
        }
        return $result;
    }
    /** Allow article presentation values without URLs, executable CSS or page overlays. */
    private static function css(string $source): string
    {
        if(strlen($source)>4096)return '';
        $color='(?:#[a-f0-9]{3,8}|[a-z]{3,20}|(?:rgb|rgba|hsl|hsla)\([0-9.%+,\s-]+\))';
        $length='(?:0|(?:[0-9]{1,3}(?:\.[0-9]{1,2})?|\.[0-9]{1,2})(?:px|pt|em|rem|%))';
        $rules=[
            'color'=>$color,'background-color'=>$color,'background'=>$color,
            'font-size'=>$length,'font-weight'=>'(?:normal|bold|bolder|lighter|[1-9]00)',
            'font-style'=>'(?:normal|italic|oblique)','font-family'=>'[a-z0-9 ,\x22\x27-]{1,150}',
            'text-align'=>'(?:left|right|center|justify|start|end)',
            'text-decoration'=>'(?:none|underline|line-through|overline)',
            'text-transform'=>'(?:none|uppercase|lowercase|capitalize)',
            'line-height'=>'(?:normal|[0-9](?:\.[0-9]{1,2})?|'.$length.')',
            'letter-spacing'=>'(?:normal|'.$length.')',
            'width'=>$length,'max-width'=>$length,'height'=>'(?:auto|'.$length.')',
            'border-radius'=>$length.'(?:\s+'.$length.'){0,3}',
            'border-color'=>$color,'border-width'=>$length,
            'border-style'=>'(?:none|solid|dashed|dotted|double)',
            'border'=>$length.'\s+(?:solid|dashed|dotted|double)\s+'.$color,
            'vertical-align'=>'(?:top|middle|bottom|baseline)',
            'display'=>'(?:block|inline|inline-block|flex|inline-flex|grid)',
            'flex-direction'=>'(?:row|column|row-reverse|column-reverse)',
            'flex-wrap'=>'(?:wrap|nowrap)',
            'justify-content'=>'(?:start|end|center|flex-start|flex-end|space-between|space-around|space-evenly)',
            'align-items'=>'(?:start|end|center|flex-start|flex-end|stretch|baseline)',
            'gap'=>$length.'(?:\s+'.$length.')?',
        ];
        foreach(['margin','padding'] as $property){
            $unit=$property==='margin'?'(?:auto|'.$length.')':$length;
            $rules[$property]=$unit.'(?:\s+'.$unit.'){0,3}';
            foreach(['top','right','bottom','left'] as $side)$rules[$property.'-'.$side]=$unit;
        }
        $clean=[];
        foreach(explode(';',$source) as $declaration){
            $parts=explode(':',$declaration,2);if(count($parts)!==2)continue;
            $property=strtolower(trim($parts[0]));$value=trim($parts[1]);
            if(!isset($rules[$property])||preg_match('/[\\\\{}<>@!]/',$value))continue;
            if(preg_match('~\A(?:'.$rules[$property].')\z~iD',$value))$clean[$property]=$value;
        }
        $result=[];foreach($clean as $property=>$value)$result[]=$property.':'.$value;
        return implode(';',$result);
    }
    private static function url(string $url): bool
    {
        if($url===''||strlen($url)>2048||preg_match('/[\x00-\x20\x7f\\\\]/',$url))return false;
        $parts=parse_url($url);if(!is_array($parts)||isset($parts['user'])||isset($parts['pass']))return false;
        if(isset($parts['scheme']))return in_array(strtolower($parts['scheme']),['http','https'],true)&&!empty($parts['host']);
        return !isset($parts['host'])&&strpos($url,'//')!==0&&strpos(rawurldecode($url),'..')===false;
    }
}
