<?php
declare(strict_types=1);

use WebEngine\Backend\PublicSite\HomeNews;

return static function(callable $check, callable $throws): void {
    $directory = sys_get_temp_dir() . '/zenda-home-news-' . bin2hex(random_bytes(8));
    if (!mkdir($directory)) throw new RuntimeException('Unable to create owned news fixture.');
    $file = $directory . '/news_1.cache';
    try {
        $news = new HomeNews($directory, 'https://fixture.invalid:8443/cms/', '/images/');
        foreach ([0, 1, -1, PHP_INT_MAX, PHP_INT_MIN] as $id) {
            $row = $news->prepare([['news_id' => $id, 'news_title' => 'Unchanged']])[0];
            $check(strpos($row['thumbnail'], '/images/') === 0, 'Every native integer ID selects a fallback without overflow');
            $check($row['news_title'] === 'Unchanged', 'Thumbnail preparation preserves article fields');
        }
        file_put_contents($file, '<img src="/safe.webp">');
        $check($news->prepare([['news_id' => 1]])[0]['thumbnail'] === 'https://fixture.invalid:8443/safe.webp', 'Root-relative thumbnails retain origin and port, not the CMS subdirectory');
        foreach (['/cms/', '', 'not-a-url', 'https://user:pass@fixture.invalid/'] as $base) {
            $invalid = new HomeNews($directory, $base, '/images/');
            $check($invalid->prepare([['news_id' => 1]])[0]['thumbnail'] === '/images/zenda-blue-citadel.webp', 'Unusable origins use the deterministic fallback without warnings');
        }
        file_put_contents($file, '<img src="/safe.webp"><img src="https://images.invalid/cover.webp">');
        $invalid = new HomeNews($directory, '/cms/', '/images/');
        $check($invalid->prepare([['news_id' => 1]])[0]['thumbnail'] === 'https://images.invalid/cover.webp', 'An unusable local origin does not discard a later valid absolute image');
        $check(file_get_contents($file) === '<img src="/safe.webp"><img src="https://images.invalid/cover.webp">', 'Preparing thumbnails never rewrites article caches');
        $check($news->prepare([]) === [], 'Empty news remains empty');
    } finally {
        if (is_file($file)) unlink($file);
        rmdir($directory);
    }
};