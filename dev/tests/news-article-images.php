<?php
declare(strict_types=1);
/**
 * The pictures of an article are addressed from the site root.
 *
 * An article keeps the pictures of the template as addresses relative to the
 * site root, so the article survives a change of address. A browser reads a
 * relative address against the page it is on, and an article is served from
 * /news/33/ rather than from the site root: the cover would be looked for
 * under /news/ and the article would show a broken picture.
 *
 * This fixture proves the rule without a database, without HTTP and without
 * an installed configuration: one owner resolves the address of an article
 * picture, and the article page and the news overview both read it there.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$root = dirname(__DIR__, 2);
require $root . '/includes/backend/autoload.php';

use WebEngine\Backend\PublicSite\ArticleImages;

$checks = 0;
function articleImageCheck(bool $ok, string $label): void
{
    global $checks;
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    ++$checks;
}

$site = 'https://fixture.invalid/';
$subdirectory = 'https://fixture.invalid:8443/cms/';
$cover = 'templates/default/img/news/christmas-noble.webp';

// -- The owner resolves one picture --
$images = new ArticleImages($site);
articleImageCheck(
    $images->address($cover) === 'https://fixture.invalid/templates/default/img/news/christmas-noble.webp',
    'A picture of the template is addressed from the site root'
);
articleImageCheck(
    (new ArticleImages($subdirectory))->address($cover) === 'https://fixture.invalid:8443/cms/templates/default/img/news/christmas-noble.webp',
    'The directory the CMS lives in belongs to the site root'
);
articleImageCheck(
    $images->address('/safe.webp') === 'https://fixture.invalid/safe.webp',
    'A root relative picture belongs to the origin, not to the CMS directory'
);
articleImageCheck(
    (new ArticleImages($subdirectory))->address('/safe.webp') === 'https://fixture.invalid:8443/safe.webp',
    'A root relative picture keeps the port of the origin'
);
articleImageCheck(
    $images->address('https://images.invalid/cover.webp') === 'https://images.invalid/cover.webp',
    'A picture of another origin keeps its own address'
);
articleImageCheck($images->address('https://user:pass@example.test/private') === '', 'A picture with credentials has no address');
articleImageCheck($images->address('javascript:alert(1)') === '', 'An active source has no address');
articleImageCheck($images->address('//cdn.invalid/cover.webp') === '', 'A picture of another scheme has no address');
articleImageCheck($images->address('') === '', 'An empty source has no address');
articleImageCheck($images->address("bad\nsource.webp") === '', 'A source with control characters has no address');
foreach (['', '/cms/', 'not-a-url', 'https://user:pass@fixture.invalid/'] as $unusable) {
    articleImageCheck(
        (new ArticleImages($unusable))->address($cover) === '',
        'An unusable site root leaves the picture without an address'
    );
}

// -- The owner resolves every picture of an article --
$article = '<img src="templates/default/img/news/christmas-noble.webp" alt="" loading="lazy" width="1200" height="675" class="news-cover">'
    . '<h2>Navidad del Senor</h2><p>La nieve cubre el castillo.</p>'
    . '<img src="/safe.webp" alt="Another picture">'
    . '<img src="https://images.invalid/cover.webp" alt="A picture of another origin">';
$resolved = $images->resolve($article);
articleImageCheck(
    strpos($resolved, 'src="https://fixture.invalid/templates/default/img/news/christmas-noble.webp"') !== false,
    'The cover of the article is addressed from the site root'
);
articleImageCheck(
    strpos($resolved, 'src="https://fixture.invalid/safe.webp"') !== false,
    'A root relative picture of the article is addressed from the origin'
);
articleImageCheck(
    strpos($resolved, 'src="https://images.invalid/cover.webp"') !== false,
    'A picture of another origin keeps its own address'
);
articleImageCheck(strpos($resolved, 'width="1200"') !== false, 'The presentation of the cover survives the resolution');
articleImageCheck(strpos($resolved, 'class="news-cover"') !== false, 'The cover keeps its own class');
articleImageCheck(strpos($resolved, '<h2>Navidad del Senor</h2>') !== false, 'The body of the article survives the resolution');
articleImageCheck(
    $images->resolve('<p>An article without a picture.</p>') === '<p>An article without a picture.</p>',
    'An article without a picture is left alone'
);
articleImageCheck(
    strpos($images->resolve('<img src="javascript:alert(1)" alt="">'), 'javascript:alert(1)') !== false,
    'A picture without a usable address keeps the address the article carries'
);

// -- The article page and the news overview read the same owner --
$module = (string)file_get_contents($root . '/modules/news.php');
articleImageCheck(
    strpos($module, 'ArticleImages(__BASE_URL__))->resolve(') !== false,
    'The article page addresses the pictures of the article'
);
$overview = (string)file_get_contents($root . '/includes/backend/src/PublicSite/HomeNews.php');
articleImageCheck(
    strpos($overview, 'new ArticleImages($this->base)') !== false,
    'The news overview reads the address of a picture from the same owner'
);
articleImageCheck(
    strpos($overview, 'parse_url($this->base)') === false,
    'The news overview does not repeat the rule for addressing a picture'
);

echo 'PASS: ' . $checks . " article picture checks. Synthetic article only; no database, HTTP or activation.\n";
