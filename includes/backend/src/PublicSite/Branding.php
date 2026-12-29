<?php
declare(strict_types=1);
namespace WebEngine\Backend\PublicSite;
use WebEngine\Backend\Config\Repository;

final class Branding
{
    private Repository $config;
    private BrandAssets $assets;
    public function __construct(Repository $config, BrandAssets $assets) { $this->config=$config; $this->assets=$assets; }
    public static function color($value): string
    {
        if (!is_string($value) || ($value !== '' && !preg_match('/\A#[a-f0-9]{6}\z/Di', $value))) throw new \DomainException('Use a six-digit hexadecimal color, or leave blank for the selected palette.');
        return strtolower($value);
    }
    public static function contrast(string $hex): string
    {
        $channels = array_map(static function($value) { $v=hexdec($value)/255; return $v<=0.04045?$v/12.92:pow(($v+0.055)/1.055,2.4); }, str_split(substr($hex, 1), 2));
        $l=0.2126*$channels[0]+0.7152*$channels[1]+0.0722*$channels[2];
        return ($l+0.05)/0.05 >= 1.05/($l+0.05) ? '#000000' : '#ffffff';
    }
    /** Preview validates the same inputs as publish but writes neither configuration nor files. */
    public function prepare(array $input, array $files): array
    {
        $uploads=0;
        foreach (['logo','favicon','background'] as $purpose) if (isset($files[$purpose]) && is_array($files[$purpose]) && ($files[$purpose]['error'] ?? null) !== UPLOAD_ERR_NO_FILE) ++$uploads;
        if ($uploads > 1) throw new \DomainException('Upload one replacement image per submission.');
        $patch=['brand_accent'=>self::color($input['brand_accent'] ?? ''), 'brand_assets'=>$this->config->legacy()['brand_assets'] ?? []];
        if (!is_array($patch['brand_assets'])) $patch['brand_assets']=[];
        $images=[];
        foreach (['logo','favicon','background'] as $purpose) {
            if (($input['remove_'.$purpose] ?? '') === '1') unset($patch['brand_assets'][$purpose]);
            if (!isset($files[$purpose])) continue;
            if (!is_array($files[$purpose])) throw new \DomainException('Invalid image upload.');
            if (($files[$purpose]['error'] ?? null) === UPLOAD_ERR_NO_FILE) continue;
            $images[$purpose]=$this->assets->upload($purpose, $files[$purpose]);
        }
        return ['patch'=>$patch, 'images'=>$images];
    }
    public function save(array $prepared, string $revision): void
    {
        $this->config->update('webengine', function(array $stored) use ($prepared, $revision): array {
            Repository::assertRevision($stored, $revision);
            $patch=$prepared['patch'];
            $patch['brand_accent']=self::color($patch['brand_accent'] ?? '');
            if (!is_array($patch['brand_assets'] ?? null)) throw new \DomainException('Invalid brand asset references.');
            foreach ($patch['brand_assets'] as $purpose=>$asset) {
                if (!in_array($purpose, ['logo','favicon','background'], true) || !is_array($asset) || !BrandAssets::filename($asset['filename'] ?? null)) throw new \DomainException('Invalid brand asset reference.');
            }
            if (array_diff(array_keys($patch), ['brand_accent','brand_assets'])) throw new \DomainException('Unsupported branding setting.');
            foreach ($prepared['images'] as $purpose=>$image) {
                if (!in_array($purpose, ['logo','favicon','background'], true)) throw new \DomainException('Unsupported asset purpose.');
                $patch['brand_assets'][$purpose]=$this->assets->publish($image);
            }
            return array_replace($stored, $patch);
        });
    }
}