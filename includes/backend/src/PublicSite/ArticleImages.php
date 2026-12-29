<?php
declare(strict_types=1);
namespace WebEngine\Backend\PublicSite;

/**
 * The addresses of the pictures an article carries.
 *
 * An article keeps the pictures of the template as addresses relative to the
 * site root, so the article survives a change of address: the CMS may be
 * served from another address tomorrow and the picture travels with the
 * article. A browser reads a relative address against the page it is on, and
 * an article is served from /news/33/ rather than from the site root, so the
 * picture would be looked for under /news/. This reader resolves those
 * addresses once, for every page that shows an article.
 */
final class ArticleImages
{
    private string $base;

    public function __construct(string $base)
    {
        $this->base = $base;
    }

    /**
     * The address of one picture of an article.
     *
     * An empty string means the picture has no address this deployment can
     * serve: an unsafe source, a source of another origin or scheme, or a
     * local picture that the site root cannot address.
     */
    public function address(string $source): string
    {
        $source = trim($source);
        if ($source === '' || preg_match('/[\x00-\x20\\\\]/', $source) === 1) {
            return '';
        }
        if (preg_match('~^https?://~i', $source) === 1) {
            return Content::url($source);
        }
        if (preg_match('~^(?:[a-z][a-z0-9+.-]*:|//)~i', $source) === 1) {
            // Another origin or another scheme is not ours to rewrite.
            return '';
        }
        if ($source[0] === '/') {
            // A root relative picture belongs to the origin, not to the
            // directory the CMS may live in.
            $origin = $this->origin();
            return $origin === '' ? '' : $origin . $source;
        }
        // A picture of the template travels with the article: it is addressed
        // from the site root.
        return $this->siteRoot() === '' ? '' : $this->siteRoot() . $source;
    }

    /**
     * The article content with every picture addressed from the site root.
     *
     * A picture this deployment cannot address keeps the address the article
     * carries: the reader of the article then sees the same picture the
     * editor chose, instead of an address that points nowhere.
     */
    public function resolve(string $html): string
    {
        if ($html === '' || stripos($html, '<img') === false) {
            return $html;
        }
        return (string)preg_replace_callback(
            '~(<img\b[^>]*?\bsrc\s*=\s*)(["\'])(.*?)\2~is',
            function (array $match): string {
                $address = $this->address(html_entity_decode($match[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($address === '') {
                    return $match[0];
                }
                return $match[1] . $match[2] . htmlspecialchars($address, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . $match[2];
            },
            $html
        );
    }

    /** The origin of the site, without the directory the CMS may live in. */
    private function origin(): string
    {
        $parts = parse_url($this->base);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || Content::url($this->base) === '') {
            return '';
        }
        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /** The site root, when this deployment can address it. */
    private function siteRoot(): string
    {
        if (Content::url($this->base) === '') {
            return '';
        }
        return substr($this->base, -1) === '/' ? $this->base : $this->base . '/';
    }
}
