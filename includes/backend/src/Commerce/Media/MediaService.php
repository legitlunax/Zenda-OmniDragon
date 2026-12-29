<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Media;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Commerce\Domain\Items\ItemImageNormalizer;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\MediaRepository;
use WebEngine\Backend\Commerce\Security\UploadSanitizer;

/** Immutable media plus an audited database alias: a failed commit leaves the old alias intact. */
final class MediaService
{
    private MediaRepository $repository;
    private string $directory;
    private UploadSanitizer $sanitizer;
    private ItemImageNormalizer $normalizer;
    public function __construct(SqlConnectionInterface $connection, string $directory, string $schema = 'dbo', ?UploadSanitizer $sanitizer = null, ?ItemImageNormalizer $normalizer = null)
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D',$schema)) throw new \InvalidArgumentException('Invalid Core schema.');
        $this->repository=new MediaRepository($connection,$schema);$this->directory=$directory;$this->sanitizer=$sanitizer??new UploadSanitizer();$this->normalizer=$normalizer??new ItemImageNormalizer();
    }
    public function normalizer():ItemImageNormalizer{return $this->normalizer;}
    public function upload(array $upload,int $group,int $index,string $actor,string $ip): array
    {
        if ($group<0||$group>255||$index<0||$index>65535) throw new \DomainException('Choose a valid item image address.');
        $this->repository->assertIdentity($actor,$ip);
        $image=$this->sanitizer->inspect($upload,'image');
        $image=$this->normalize($image);
        if (!is_dir($this->directory) && !mkdir($this->directory,0700,true) && !is_dir($this->directory)) throw new \RuntimeException('The managed image directory is unavailable.');
        $root=realpath($this->directory);
        if ($root===false||is_link($this->directory)) throw new \RuntimeException('The managed image directory is unsafe.');
        $filename=$group.'_'.$index.'-'.$image['sha256'].'.'.$image['extension'];
        $destination=$root.DIRECTORY_SEPARATOR.$filename;
        if (is_link($destination)) throw new \RuntimeException('The managed image path is unsafe.');
        // Exclusive immutable creation. Never overwrite an existing referenced asset.
        if (!is_file($destination)) {
            $handle=@fopen($destination,'x+b');
            if (!$handle) throw new \RuntimeException('The item image could not be stored.');
            try {
                $length=strlen($image['bytes']);$offset=0;
                while ($offset<$length) { $written=fwrite($handle,substr($image['bytes'],$offset));if (!$written) throw new \RuntimeException('The item image could not be stored.');$offset+=$written; }
                if (!fflush($handle)) throw new \RuntimeException('The item image could not be stored.');
            } catch (\Throwable $error) { fclose($handle);@unlink($destination);throw $error; }
            fclose($handle);
        } elseif (!hash_equals($image['sha256'],hash_file('sha256',$destination))) throw new \RuntimeException('An existing managed image failed its integrity check.');
        $metadata=['filename'=>$filename,'sha256'=>$image['sha256'],'mime'=>$image['mime'],'group'=>$group,'index'=>$index,
            'width'=>(int)$image['width'],'height'=>(int)$image['height'],'bytes'=>strlen($image['bytes']),
            'original_width'=>(int)$image['original_width'],'original_height'=>(int)$image['original_height'],
            'original_bytes'=>(int)$image['original_bytes'],'resized'=>(bool)$image['resized']];
        // Never unlink on alias failure: another request may reference this hash.
        $this->repository->save($group,$index,$metadata,$actor,$ip);
        return $metadata;
    }
    public function find(int $group,int $index): ?array
    {
        return $this->repository->find($group,$index);
    }
    /** Absolute path of the managed file that currently serves an item address. */
    public function storedPath(int $group,int $index): ?string
    {
        $metadata=$this->find($group,$index);
        if($metadata===null)return null;
        $path=$this->directory.DIRECTORY_SEPARATOR.$metadata['filename'];
        return is_file($path)?$path:null;
    }
    public function uploadBytes(string $bytes, string $extension, int $group, int $index, string $actor, string $ip): array
    {
        if ($group < 0 || $group > 255 || $index < 0 || $index > 65535) throw new \DomainException('Choose a valid item image address.');
        $this->repository->assertIdentity($actor,$ip);
        $ext = strtolower($extension);
        if (!in_array($ext, ['png', 'webp', 'gif', 'jpg', 'jpeg'], true)) throw new \DomainException('The file extension must match an allowed format.');
        if (strlen($bytes) < 1 || strlen($bytes) > \WebEngine\Backend\Commerce\Security\UploadSanitizer::MAX_IMAGE_BYTES) throw new \DomainException('Images must contain between 1 byte and 16 MiB.');
        if (preg_match('/<\?(?:php|=)/i', $bytes)) throw new \DomainException('The image contains executable content.');
        $image = $this->normalize(['bytes' => $bytes, 'extension' => $ext, 'mime' => '', 'sha256' => '']);
        $bytes = $image['bytes'];
        $ext = $image['extension'];
        $mime = $image['mime'];
        $sha256 = $image['sha256'];
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) throw new \RuntimeException('The managed image directory is unavailable.');
        $root = realpath($this->directory);
        if ($root === false || is_link($this->directory)) throw new \RuntimeException('The managed image directory is unsafe.');
        $filename = $group . '_' . $index . '-' . $sha256 . '.' . $ext;
        $destination = $root . DIRECTORY_SEPARATOR . $filename;
        if (is_link($destination)) throw new \RuntimeException('The managed image path is unsafe.');
        if (!is_file($destination)) {
            $handle = @fopen($destination, 'x+b');
            if (!$handle) throw new \RuntimeException('The item image could not be stored.');
            try {
                $length = strlen($bytes); $offset = 0;
                while ($offset < $length) { $written = fwrite($handle, substr($bytes, $offset)); if (!$written) throw new \RuntimeException('The item image could not be stored.'); $offset += $written; }
                if (!fflush($handle)) throw new \RuntimeException('The item image could not be stored.');
            } catch (\Throwable $error) { fclose($handle); @unlink($destination); throw $error; }
            fclose($handle);
        } elseif (!hash_equals($sha256, hash_file('sha256', $destination))) throw new \RuntimeException('An existing managed image failed its integrity check.');
        $metadata = ['filename' => $filename, 'sha256' => $sha256, 'mime' => $mime, 'group' => $group, 'index' => $index,
            'width' => (int)$image['width'], 'height' => (int)$image['height'], 'bytes' => strlen($bytes),
            'original_width' => (int)$image['original_width'], 'original_height' => (int)$image['original_height'],
            'original_bytes' => (int)$image['original_bytes'], 'resized' => (bool)$image['resized']];
        $this->repository->save($group,$index,$metadata,$actor,$ip);
        return $metadata;
    }
    /** Apply the shared ingest rule so no module stores an oversized picture. */
    private function normalize(array $image): array
    {
        $normalized=$this->normalizer->normalize($image['bytes'],$image['extension']??null);
        $image['bytes']=$normalized['bytes'];
        $image['extension']=$normalized['extension'];
        $image['mime']=$normalized['mime'];
        $image['sha256']=hash('sha256',$normalized['bytes']);
        $image['width']=$normalized['width'];
        $image['height']=$normalized['height'];
        $image['original_width']=$normalized['original_width'];
        $image['original_height']=$normalized['original_height'];
        $image['original_bytes']=$normalized['original_bytes'];
        $image['resized']=$normalized['resized'];
        return $image;
    }
}
