# Commerce Core image assets

`Domain/Items/ItemImageResolver` is the sole filename resolver. `asset(group,
index, assignedUrl)` returns `url`, `exact`, `source`, `category_url`,
`placeholder_url`, and `revision`. Source is assigned, published, legacy,
category, or placeholder. `resolve()` and `resolveCategory()` remain string APIs;
`resolve(group, index, false)` returns only exact artwork, or an empty string.
`Api/ItemGateway::imageAsset()` exposes the same structured contract.

## Precedence and safety

1. Where a consumer supports an explicit assignment, a nonempty HTTP(S) or
   site-root-relative URL wins. Executable schemes, protocol-relative URLs,
   whitespace, backslashes and traversal are rejected. A known generic fallback
   is not an assignment. Remote existence cannot be established without a
   request; browser fallback handles broken responses without server-side fetches.
2. A resolver configured with mapping/serving callbacks keeps the existing
   content-addressed mapping contract: exact address/hash filename, SHA-256
   verification, safe local file, then the supplied serving callback.
3. Legacy files: active theme, then default theme. Within each root, formats
   remain WebP, PNG, GIF, JPG, JPEG, SVG; each format checks underscore, hyphen,
   then nested `group/index`. Exact default-theme artwork beats active category
   artwork. Files and parent directories must not be symlinks or escape the root.
4. Category representation: active theme then default theme; designed
   `img/itemgallery/categories` art before historical `img/items` candidates.
   Numeric, category-prefixed and slug variants remain supported. Category 9's
   existing numeric shorts SVG is not edited or copied.
5. Generic category SVG, with a self-contained SVG data URI if no generic file
   exists. A failed final browser response hides the image without retries.

Filesystem roots come from the installation/template root; URLs come from
`__BASE_URL__` and `__PATH_TEMPLATE_IMG__`, including subdirectories. Default
publication/gallery storage remains unchanged; theme overrides intentionally
precede it. No asset trees are copied. Only the default theme is installed in
the inspected workspace; alternate-theme tests use temporary synthetic trees.

Asset availability never establishes catalog support. Validators and catalog
lookups are unchanged. Tooltip HTML uses shared artwork metadata and its bounded
category/placeholder fallback chain. The payload's legacy `image` string remains
exact-only. Font Awesome action symbols and recipe currencies remain separate
presentation concepts; item artwork no longer falls back to category font icons.

## Browser and cache contract

`ItemImageResolver::attributes()` emits escaped, scoped data attributes;
`scriptTag()` loads shared CSS/JS. `CommerceImages.apply(image, asset)` resets
dynamic images; `CommerceImages.attributes(asset)` supports generated markup.
The capture-phase error listener handles dynamic descendants without observers,
tries each URL at most once, and ignores non-Commerce images. Server-rendered
failures predating deferred script load are checked at DOM ready. Existing
thumbnail/card/picker/preview container dimensions remain in their own styles;
shared styling only enforces contain fitting and the terminal hidden state.

Deployment file URLs carry a content revision. Digests are memoized per file
stat identity per request, not per card; category lookups are memoized too.
Atomic publication clears all deployment resolver caches, including same-size,
same-second replacements. Mapping verification remains strict. Injected custom
resolvers retain unversioned string compatibility. Publication normalization,
atomic rename, deterministic underscore naming and path checks are unchanged.

The recipe workspace already loads all active catalog items (`items(id, 0)`).
Its server-rendered map adds resolved assets to that existing read-only payload,
plus draft-only exact addresses and 16 categories. No per-card requests are
made. Addresses typed outside that map display category representation; they do
not invent a filename or acquire validity. Full metadata repeats fallbacks per
entry; very large catalogs may warrant a deduplicated map in a later change.

## Verification

### Tooltip UI correction (October 22, 2026)

Tooltip HTML now renders one bounded image from `image_asset`, including category
SVG/placeholder fallbacks, instead of legacy category font icons. The exact-only
`image` string field remains unchanged for API compatibility. Webshop live previews
no longer prepend a separate image outside that HTML. The admin maker retains its
dedicated preview image and suppresses the duplicate inside its tooltip container.
Market tooltips dismiss on pointer exit and Escape. Automated fixtures cover these
contracts; authenticated visual verification is still required.

- `tests/CommerceCore/Unit/ImageAssetsTest.php`: naming, metadata, precedence,
  invalid addresses, mappings/integrity, revision replacement and generic fallback.
- `dev/tests/commerce-image-themes.php`: temporary active/default trees,
  subdirectory URLs and atomic publication invalidation.
- `dev/tests/commerce-images.js`: capture handler, dynamic reset, terminal
  failure, duplicate candidates, scope, and recipe no-filename-guess contract.
- Existing catalog-card/package/recipe fixtures assert shared URLs and metadata.

Tests are isolated source/DOM/service fixtures, not authenticated browser
verification. No migration, installed-data adoption, maintenance command, bulk
rewrite or cleanup is required by this change.