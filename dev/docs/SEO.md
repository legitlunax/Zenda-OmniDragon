# Public search and sharing

Public pages now render distinct titles and descriptions, a preferred canonical URL, the actual website language, Open Graph/Twitter sharing cards and JSON-LD for the site, publisher, pages and cached news articles. The existing homepage layout is preserved. No artificial ratings or popularity counts are generated.

In AdminCP **Website settings**, set **Public website URL** to the preferred production origin, including any installation subfolder. When that field is empty the site detects its own origin from the request, so an installation inside a subfolder keeps its own base path. The maintenance page is only the offline redirect destination; it is never published as the origin. **Sharing preview image** optionally replaces the existing default artwork. Keep the website title and description accurate for the actual season and rates.

`/sitemap.xml` lists enabled public modules and published news, with absolute URLs. `/robots.txt` derives its sitemap URL and private-directory paths from the same public URL. Login, registration, account services and unknown routes render `noindex`; they can be crawled so search engines can read that directive. Administration, APIs, internal files, installation and webhook directories are excluded from crawling. Missing pages and news articles return HTTP 404 instead of a homepage redirect.

## Published origin

One origin is published everywhere: the configured **Public website URL** when it is a valid absolute URL, and otherwise the origin detected from the request. `Seo::origin()` owns that decision, and `robots.php`, `sitemap.php` and the public pages all resolve through it, so a sitemap can never advertise a foreign host and a subfolder installation keeps its own base path in every canonical URL, sitemap entry and `Disallow` rule.

After deploying these files to the production domain, verify domain ownership in Google Search Console and submit the sitemap URL that `/robots.txt` publishes. Check indexing reports and publish useful original news and guides; search visibility and community growth also depend on content, reputation and promotion. Session-based language switching shares one canonical URL; hreflang alternates are not advertised without dedicated language URLs.

Implementation follows [Google's SEO starter guide](https://developers.google.com/search/docs/fundamentals/seo-starter-guide), [canonical URL guidance](https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls) and [sitemap guidance](https://developers.google.com/search/docs/crawling-indexing/sitemaps/build-sitemap). Run `php dev/tests/seo.php` for isolated metadata checks, `php dev/tests/public-origin.php` for the published-origin, subfolder and host-literal checks, and `php dev/tests/seo-http.php` for public GET checks on the local XAMPP installation.
