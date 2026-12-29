<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Items;

final class ItemImageResolver
{
    private string $root;private string $publicBase;private string $placeholder;private $mapping;private $serve;
    private array $itemRoots = [];
    private array $categoryRoots = [];
    private bool $versioned = false;
    private array $revisions = [];
    private array $categories = [];
    private static array $deployments = [];

    /**
     * The resolver this deployment uses when nothing else is configured.
     *
     * The item artwork had two owners: this resolver, and a copy of the
     * same lookup inside the market service. The two copies did not agree -
     * they looked for different category files, they treated a symlinked
     * picture differently and they fell back to different files - so the
     * same item could show a different picture depending on which screen
     * asked for it.
     *
     * One factory means one answer. Every caller that wants the deployment's
     * artwork asks here.
     *
     * @param string|null $root the install root, used when the deployment
     *   does not declare its template directory.
     */
    public static function deploymentDefault(?string $root = null): self
    {
        $root = rtrim(str_replace('\\', '/', $root ?? dirname(__DIR__, 6)), '/');
        $defaultRoot = $root . '/templates/default/img';
        $defaultBase = (defined('__BASE_URL__') ? rtrim(__BASE_URL__, '/') : '') . '/templates/default/img';
        $templateRoot = defined('__PATH_TEMPLATE_ROOT__') ? rtrim(str_replace('\\', '/', __PATH_TEMPLATE_ROOT__), '/') . '/img' : $defaultRoot;
        $base = defined('__PATH_TEMPLATE_IMG__') ? rtrim(__PATH_TEMPLATE_IMG__, '/') : $defaultBase;
        $key = $root . '|' . $templateRoot . '|' . $base . '|' . $defaultBase;
        if (isset(self::$deployments[$key])) return self::$deployments[$key];
        $resolver = new self($templateRoot . '/items', $base . '/items', '');
        $resolver->versioned = true;
        $resolver->itemRoots = array_values(array_unique([
            [$templateRoot . '/items', $base . '/items'],
            [$defaultRoot . '/items', $defaultBase . '/items'],
        ], SORT_REGULAR));
        $resolver->categoryRoots = [];
        foreach (array_unique([[$templateRoot, $base], [$defaultRoot, $defaultBase]], SORT_REGULAR) as $theme) {
            // Designed gallery artwork wins over historical item-category copies.
            $resolver->categoryRoots[] = [$theme[0] . '/itemgallery/categories', $theme[1] . '/itemgallery/categories', false];
            $resolver->categoryRoots[] = [$theme[0] . '/items', $theme[1] . '/items', true];
        }
        $resolver->placeholder = $resolver->categoryFile('default') ?? self::embeddedPlaceholder();
        return self::$deployments[$key] = $resolver;
    }

    public function __construct(string $root,string $publicBase,string $placeholder,?callable $mapping=null,?callable $serve=null)
    {
        $this->root=rtrim($root,'/\\');$this->publicBase=rtrim($publicBase,'/');$this->placeholder=$placeholder;$this->mapping=$mapping;$this->serve=$serve;
        $this->itemRoots = [[$this->root, $this->publicBase]];
        $this->categoryRoots = [[$this->root, $this->publicBase, true]];
    }
    public function resolve(int $group,int $index, bool $categoryFallback = true):string
    {
        $asset = $this->asset($group, $index);
        return $categoryFallback || $asset['exact'] ? $asset['url'] : '';
    }

    /**
     * One read-only contract for cards, previews and API clients. Artwork does
     * not establish catalog validity. Explicit HTTP(S)/site-relative assignments
     * win, then verified mappings, then legacy files, category art, placeholder.
     * Legacy naming/format precedence is retained within each theme root.
     * @return array{url:string,exact:bool,source:string,category_url:string,placeholder_url:string,revision:string}
     */
    public function asset(int $group, int $index, ?string $assigned = null): array
    {
        $category = $this->resolveCategory($group);
        $result = ['url'=>$category, 'exact'=>false, 'source'=>$category === $this->placeholder ? 'placeholder' : 'category',
            'category_url'=>$category, 'placeholder_url'=>$this->placeholder, 'revision'=>''];
        if($group<0||$group>15||$index<0||$index>511)return array_replace($result, ['url'=>$this->placeholder,'source'=>'placeholder']);
        $assigned = trim((string)$assigned);
        if ($assigned !== '' && !$this->isPlaceholder($assigned) && $assigned !== $category && $this->safeAssignment($assigned)) {
            return array_replace($result, ['url'=>$assigned,'exact'=>true,'source'=>'assigned']);
        }
        if($this->mapping!==null){
            $metadata=($this->mapping)($group,$index);
            if(is_array($metadata)&&is_string($metadata['sha256']??null)&&preg_match('/^[a-f0-9]{64}$/D',$metadata['sha256'])){
                foreach(['webp','png','gif'] as $extension){$name=$group.'_'.$index.'-'.$metadata['sha256'].'.'.$extension;
                    $path=$this->root.DIRECTORY_SEPARATOR.$name;
                    if(($metadata['filename']??null)===$name&&$this->safeFile($this->root,$path)&&hash_equals($metadata['sha256'],(string)hash_file('sha256',$path))){
                        return array_replace($result, ['url'=>$this->serve!==null?($this->serve)($metadata):$this->publicBase.'/'.rawurlencode($name),
                            'exact'=>true,'source'=>'published','revision'=>$metadata['sha256']]);
                    }
                }
            }
        }
        foreach ($this->itemRoots as [$root, $base]) {
        foreach (['webp', 'png', 'gif', 'jpg', 'jpeg', 'svg'] as $extension) {
            foreach ([$group . '_' . $index, $group . '-' . $index, $group . DIRECTORY_SEPARATOR . $index] as $baseCandidate) {
                $path = $root . DIRECTORY_SEPARATOR . $baseCandidate . '.' . $extension;
                if ($this->safeFile($root, $path)) {
                    $urlPath = str_replace(DIRECTORY_SEPARATOR, '/', $baseCandidate . '.' . $extension);
                    return array_replace($result, ['url'=>$this->fileUrl($path, $base . '/' . str_replace('%2F', '/', rawurlencode($urlPath))),
                        'exact'=>true,'source'=>'legacy','revision'=>$this->versioned ? $this->revision($path) : '']);
                }
            }
        }
        }
        return $result;
    }

    public function resolveCategory(int $group): string
    {
        if ($group < 0 || $group > 15) return $this->placeholder;
        return $this->categories[$group] ?? ($this->categories[$group] = $this->categoryFile((string)$group, self::categorySlug($group)) ?? $this->placeholder);
    }

    private function categoryFile(string $name, ?string $slug = null): ?string
    {
        foreach ($this->categoryRoots as [$root, $base, $legacy]) {
        foreach (['svg', 'png', 'webp', 'gif'] as $extension) {
            $candidates = $legacy ? ['categories/'.$name, 'categories/category_'.$name, 'categories/'.($slug ?? $name), 'category_'.$name, $name] : [$name, $slug ?? $name];
            foreach (array_unique($candidates) as $candidate) {
                $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $candidate) . '.' . $extension;
                if ($this->safeFile($root, $path)) {
                    return $this->fileUrl($path, $base . '/' . str_replace('%2F', '/', rawurlencode($candidate . '.' . $extension)));
                }
            }
        }
        }
        return null;
    }

    private function safeFile(string $root, string $path): bool
    {
        if (!is_file($path) || is_link($path)) return false;
        $realRoot = realpath($root); $realPath = realpath($path);
        if ($realRoot === false || $realPath === false) return false;
        // Reject symlinked parent directories as well as symlinked files.
        for ($parent = dirname($path); strlen($parent) >= strlen($root); $parent = dirname($parent)) {
            if (is_link($parent)) return false;
            if ($parent === dirname($parent)) break;
        }
        return strncmp($realPath, $realRoot . DIRECTORY_SEPARATOR, strlen($realRoot) + 1) === 0;
    }

    private function revision(string $path): string
    {
        // One digest per unchanged file per request; size/mtime alone misses
        // same-second, same-size replacements after an upload.
        clearstatcache(true, $path);
        $key = $path . '|' . filemtime($path) . '|' . filesize($path);
        return $this->revisions[$key] ?? ($this->revisions[$key] = substr((string)hash_file('sha256', $path), 0, 16));
    }

    public function invalidate(): void
    {
        $this->revisions = []; $this->categories = []; clearstatcache();
        if ($this->versioned) $this->placeholder = $this->categoryFile('default') ?? self::embeddedPlaceholder();
    }

    public static function invalidateDeploymentAssets(): void
    {
        foreach (self::$deployments as $resolver) $resolver->invalidate();
    }

    private function fileUrl(string $path, string $url): string
    {
        return $this->versioned ? $url . '?v=' . $this->revision($path) : $url;
    }

    private function safeAssignment(string $url): bool
    {
        if (preg_match('/[\x00-\x20\\\\]/', $url) || strpos($url, '//') === 0) return false;
        $scheme = parse_url($url, PHP_URL_SCHEME);
        if ($scheme !== null && $scheme !== false) return in_array(strtolower($scheme), ['http','https'], true);
        return strpos($url, '/') === 0 && strpos(rawurldecode($url), '..') === false;
    }

    private static function embeddedPlaceholder(): string
    {
        return 'data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect x="4" y="4" width="56" height="56" rx="8" fill="#0e172a" stroke="#64748b"/><path d="m18 42 10-12 8 8 6-6 8 14H14z" fill="#94a3b8"/><circle cx="23" cy="21" r="5" fill="#38bdf8"/></svg>');
    }

    /** Escaped HTML attributes; no executable handlers or filesystem paths. */
    public static function attributes(array $asset): string
    {
        $out = ' data-commerce-image';
        foreach (['category_url'=>'data-commerce-category', 'placeholder_url'=>'data-commerce-placeholder'] as $key=>$attribute) {
            $out .= ' '.$attribute.'="'.htmlspecialchars((string)($asset[$key] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"';
        }
        return $out;
    }

    public static function scriptTag(): string
    {
        $base = defined('__BASE_URL__') ? rtrim(__BASE_URL__, '/') : '';
        $path = dirname(__DIR__, 6) . '/templates/default/js/commerce-images.js';
        $css = dirname(__DIR__, 6) . '/templates/default/css/commerce-images.css';
        return '<link rel="stylesheet" href="'.htmlspecialchars($base.'/templates/default/css/commerce-images.css?v='.(is_file($css) ? filemtime($css) : '1'), ENT_QUOTES, 'UTF-8').'">'
            . '<script src="'.htmlspecialchars($base.'/templates/default/js/commerce-images.js?v='.(is_file($path) ? filemtime($path) : '1'), ENT_QUOTES, 'UTF-8').'" defer></script>';
    }

    /**
     * Whether a resolved picture is the deployment's placeholder.
     *
     * The resolver always answers with a picture, so an editor that wants to
     * tell an operator "this item has no artwork of its own" has to ask
     * whether the answer it got is the placeholder.
     */
    public function isPlaceholder(string $url): bool
    {
        return $url !== '' && ($url === $this->placeholder || preg_match('~/items/categories/default\.svg(?:\?.*)?$~', $url) === 1);
    }

    public static function categorySlug(int $group): string
    {
        $slugs = [
            0 => 'sword',
            1 => 'axe',
            2 => 'mace',
            3 => 'spear',
            4 => 'bow',
            5 => 'staff',
            6 => 'shield',
            7 => 'helm',
            8 => 'armor',
            9 => 'pants',
            10 => 'gloves',
            11 => 'boots',
            12 => 'wings',
            13 => 'accessories',
            14 => 'jewels',
            15 => 'scrolls',
        ];
        return $slugs[$group] ?? 'default';
    }
}
