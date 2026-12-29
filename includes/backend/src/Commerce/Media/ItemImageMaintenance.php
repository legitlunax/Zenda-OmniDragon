<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Media;

use WebEngine\Backend\Commerce\Domain\Items\ItemImageNormalizer;

/**
 * Brings artwork that was stored before the ingest rule existed back under the
 * same budget, so the store, the webshop and the media cache always show one
 * lightweight picture per item address.
 */
final class ItemImageMaintenance
{
    private string $itemsDirectory;
    private string $mediaDirectory;
    private ItemImageNormalizer $normalizer;
    /** @var callable|null */
    private $mediaAliasUpdater;

    public function __construct(
        string $itemsDirectory,
        string $mediaDirectory,
        ItemImageNormalizer $normalizer,
        ?callable $mediaAliasUpdater = null
    ) {
        $this->itemsDirectory = rtrim(str_replace('\\', '/', $itemsDirectory), '/');
        $this->mediaDirectory = rtrim(str_replace('\\', '/', $mediaDirectory), '/');
        $this->normalizer = $normalizer;
        $this->mediaAliasUpdater = $mediaAliasUpdater;
    }

    /**
     * Normalize the artwork published in the public template directory.
     *
     * @return array{scanned:int,changed:int,bytes_before:int,bytes_after:int,details:array<int,array<string,mixed>>}
     */
    public function normalizePublicImages(bool $apply = false): array
    {
        $report = ['scanned' => 0, 'changed' => 0, 'bytes_before' => 0, 'bytes_after' => 0, 'details' => []];
        $root = realpath($this->itemsDirectory);
        if ($root === false || !is_dir($root)) return $report;
        $entries = @scandir($root);
        if (!is_array($entries)) return $report;
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $path = $root . DIRECTORY_SEPARATOR . $entry;
            if (!is_file($path) || is_link($path)) continue;
            $extension = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
            if (!in_array($extension, ['png', 'webp', 'gif', 'jpg', 'jpeg'], true)) continue;
            if (!preg_match('/^([0-9]{1,2})[-_]([0-9]{1,5})\.(?:png|webp|gif|jpg|jpeg)$/i', $entry, $matches)) continue;
            $report['scanned']++;
            $bytes = @file_get_contents($path);
            if (!is_string($bytes) || $bytes === '') continue;
            if (!$this->normalizer->isImage($bytes)) continue;
            $normalized = $this->normalizer->normalize($bytes, $extension);
            if ($normalized['bytes'] === $bytes && $normalized['extension'] === $extension) continue;
            $report['changed']++;
            $report['bytes_before'] += strlen($bytes);
            $report['bytes_after'] += strlen($normalized['bytes']);
            $report['details'][] = [
                'file' => $entry,
                'group' => (int)$matches[1],
                'index' => (int)$matches[2],
                'from' => $normalized['original_width'] . 'x' . $normalized['original_height'] . ' ' . strlen($bytes) . 'B',
                'to' => $normalized['width'] . 'x' . $normalized['height'] . ' ' . strlen($normalized['bytes']) . 'B ' . $normalized['extension'],
            ];
            if (!$apply) continue;
            $base = (string)pathinfo($entry, PATHINFO_FILENAME);
            $target = $root . DIRECTORY_SEPARATOR . $base . '.' . $normalized['extension'];
            if (is_link($target)) continue;
            if (@file_put_contents($target, $normalized['bytes'], LOCK_EX) !== strlen($normalized['bytes'])) continue;
            if ($target !== $path && is_file($path)) @unlink($path);
        }
        return $report;
    }

    /**
     * Normalize the managed media files and refresh their database alias.
     *
     * @return array{scanned:int,changed:int,bytes_before:int,bytes_after:int,details:array<int,array<string,mixed>>}
     */
    public function normalizeManagedImages(bool $apply = false): array
    {
        $report = ['scanned' => 0, 'changed' => 0, 'bytes_before' => 0, 'bytes_after' => 0, 'details' => []];
        $root = realpath($this->mediaDirectory);
        if ($root === false || !is_dir($root)) return $report;
        $entries = @scandir($root);
        if (!is_array($entries)) return $report;
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $path = $root . DIRECTORY_SEPARATOR . $entry;
            if (!is_file($path) || is_link($path)) continue;
            if (!preg_match('/^([0-9]{1,2})_([0-9]{1,5})-([a-f0-9]{64})\.(?:png|webp|gif)$/i', $entry, $matches)) continue;
            $report['scanned']++;
            $bytes = @file_get_contents($path);
            if (!is_string($bytes) || $bytes === '') continue;
            $normalized = $this->normalizer->normalize($bytes, strtolower(pathinfo($entry, PATHINFO_EXTENSION)));
            if ($normalized['bytes'] === $bytes) continue;
            $report['changed']++;
            $report['bytes_before'] += strlen($bytes);
            $report['bytes_after'] += strlen($normalized['bytes']);
            $report['details'][] = [
                'file' => $entry,
                'group' => (int)$matches[1],
                'index' => (int)$matches[2],
                'from' => $normalized['original_width'] . 'x' . $normalized['original_height'] . ' ' . strlen($bytes) . 'B',
                'to' => $normalized['width'] . 'x' . $normalized['height'] . ' ' . strlen($normalized['bytes']) . 'B ' . $normalized['extension'],
            ];
            if (!$apply || $this->mediaAliasUpdater === null) continue;
            $updated = ($this->mediaAliasUpdater)((int)$matches[1], (int)$matches[2], $normalized['bytes'], $normalized['extension']);
            if (!is_string($updated) || $updated === '') continue;
            $replacement = $root . DIRECTORY_SEPARATOR . $updated;
            if (is_file($replacement) && $replacement !== $path) @unlink($path);
        }
        return $report;
    }
}
