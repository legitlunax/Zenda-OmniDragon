<?php
declare(strict_types=1);
/**
 * The cover image of an article.
 *
 * The editor chooses a picture of the template, the article keeps it as its
 * own cover, and the news overview shows it. Nothing here touches the
 * database, the network or the installed configuration.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';

use WebEngine\Backend\PublicSite\HomeNews;
use WebEngine\Backend\PublicSite\NewsImages;
use WebEngine\Backend\Security\NewsContent;

$checks = 0;
$check = static function (bool $ok, string $label): void {
    global $checks;
    if (!$ok) { fwrite(STDERR, 'FAIL: ' . $label . PHP_EOL); exit(1); }
    $checks++;
};

// -- The article keeps exactly one cover -----------------------------------
$article = '<h2>Title</h2><p>Body</p>';
$withCover = NewsContent::withCover($article, 'templates/default/img/news/christmas-noble.webp');
$check(strpos($withCover, 'class="news-cover"') !== false, 'The chosen cover is the marked cover of the article.');
$check(strpos($withCover, 'templates/default/img/news/christmas-noble.webp') !== false, 'The cover carries the chosen picture.');
$check(strpos($withCover, '<h2>Title</h2>') !== false, 'The body of the article survives the cover.');
$check(NewsContent::coverOf($withCover) === 'templates/default/img/news/christmas-noble.webp', 'The cover of the article is found again.');

$replaced = NewsContent::withCover($withCover, 'templates/default/img/news/sakura-festival.webp');
$check(substr_count($replaced, 'news-cover') === 1, 'A new cover replaces the previous one instead of stacking.');
$check(NewsContent::coverOf($replaced) === 'templates/default/img/news/sakura-festival.webp', 'The article answers with the cover it was given.');
$check(strpos($replaced, 'christmas-noble') === false, 'The previous cover leaves the article.');

$without = NewsContent::withCover($replaced, '');
$check(NewsContent::coverOf($without) === '', 'An article without a chosen cover has no cover.');
$check(strpos($without, 'news-cover') === false, 'The cover leaves the article when it is not chosen.');
$check(strpos($without, '<h2>Title</h2>') !== false, 'The body of the article survives a removed cover.');

$bodyImage = '<p>Body</p><img class="photo" src="templates/default/img/news/summer-solstice.webp" alt="">';
$check(NewsContent::coverOf($bodyImage) === '', 'A picture of the body is not a cover.');
$check(strpos(NewsContent::withCover($bodyImage, 'templates/default/img/news/easter-hunt.webp'), 'class="photo"') !== false, 'A picture of the body is never replaced by the cover.');

// -- The cover survives the content the editor publishes --------------------
$sanitized = NewsContent::sanitize(NewsContent::withCover('<h2>Title</h2><p>Body</p>', 'templates/default/img/news/devil-square.webp'));
$check(NewsContent::coverOf($sanitized) === 'templates/default/img/news/devil-square.webp', 'The published article still carries its cover.');
$check(strpos($sanitized, '<script') === false, 'The published cover never carries unsafe markup.');

// -- The template offers the pictures an editor may choose -----------------
$fixture = sys_get_temp_dir() . '/webengine-news-images-' . bin2hex(random_bytes(6));
mkdir($fixture . '/news', 0700, true);
file_put_contents($fixture . '/news/christmas-noble.webp', 'x');
file_put_contents($fixture . '/news/notes.txt', 'x');
mkdir($fixture . '/news/folder', 0700, true);
try {
    $images = new NewsImages($fixture . '/news', 'https://fixture.invalid/img/news/');
    $available = $images->available();
    $check(count($available) === 1, 'Only the pictures of the template are offered.');
    $check(($available[0]['file'] ?? '') === 'christmas-noble.webp', 'The offered picture keeps its file name.');
    $check(($available[0]['url'] ?? '') === 'https://fixture.invalid/img/news/christmas-noble.webp', 'The offered picture answers with its address.');
    $check($images->owns('christmas-noble.webp') === true, 'A picture of the template may be chosen.');
    $check($images->owns('../secret.webp') === false, 'A path outside the folder may not be chosen.');
    $check($images->owns('folder/../../secret.webp') === false, 'A path that climbs out of the folder may not be chosen.');
    $check($images->owns('notes.txt') === false, 'A file that is not a picture may not be chosen.');
    $check($images->owns('missing.webp') === false, 'A picture the template does not own may not be chosen.');

    // -- The overview shows the cover of the article ------------------------
    mkdir($fixture . '/cache', 0700, true);
    file_put_contents($fixture . '/cache/news_7.cache', $withCover);
    $home = new HomeNews($fixture . '/cache', 'https://fixture.invalid/', 'https://fixture.invalid/img/');
    $prepared = $home->prepare([['news_id' => 7]]);
    $check(($prepared[0]['thumbnail'] ?? '') === 'https://fixture.invalid/templates/default/img/news/christmas-noble.webp', 'The news overview shows the cover of the article.');
} finally {
    foreach (glob($fixture . '/news/*') ?: [] as $file) if (is_file($file)) unlink($file);
    foreach (glob($fixture . '/cache/*') ?: [] as $file) if (is_file($file)) unlink($file);
    @rmdir($fixture . '/news/folder'); @rmdir($fixture . '/news'); @rmdir($fixture . '/cache'); @rmdir($fixture);
}

// -- The editor offers the choice ------------------------------------------
$editor = (string)file_get_contents($root . '/admincp/inc/news-editor.php');
$check(strpos($editor, 'name="news_cover"') !== false, 'The editor offers the cover of the article.');
$check(strpos($editor, 'NewsImages') !== false, 'The editor reads the pictures of the template.');
$check(strpos($editor, 'NewsContent::withCover') !== false, 'The editor publishes the cover it was given.');
$check(strpos($editor, 'owns(') !== false, 'The editor refuses a picture the template does not own.');

echo "PASS: " . $checks . " news cover checks. Owned fixtures only; no database, HTTP or installed configuration.\n";
