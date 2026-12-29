# Commerce Core Media Pipeline

Status: implemented  
Scope: Commerce Core catalog, media store, WebShop gallery import, webshop rendering

## Problem

Item artwork reached the site through three different paths and each one kept its
own copy of the original file:

| Path | Old behaviour | Result |
|---|---|---|
| AdminCP catalog upload | `MediaService::upload()` stored the uploaded bytes verbatim, and the AdminCP copied the raw upload into `templates/default/img/items/` | a high definition upload stayed on disk at full size |
| AdminCP gallery import | `GalleryAssetService::applyToItem()` wrote the reference file verbatim | the same problem, plus JPEG artwork that the resolver could not serve |
| WebShop rendering | the catalog card used `mu-card-item-img`, a class no stylesheet defines | the picture rendered at its natural size inside a 120px card |

The webshop therefore served multi hundred kilobyte artwork at full resolution,
and every module that stored an image re-implemented the same copy logic.

## Solution

### 1. One ingest rule

`ZendaMod\CommerceCore\Domain\Items\ItemImageNormalizer` is the only place that
decides what an item image looks like when it enters the system.

| Input | Output |
|---|---|
| Fits the budget (edge and weight) | stored byte for byte, no re-encode, no quality loss |
| Edge above the budget | downscaled to the budget edge, aspect ratio preserved |
| Weight above the budget | re-encoded at the same dimensions |
| Oversized **and** heavy | downscaled and re-encoded |
| JPEG or other non web format | re-encoded to PNG or WebP so the resolver can serve it |

Re-encoding writes a lossless PNG and a high quality WebP and keeps the smaller
one, so a flat sprite stays a small PNG and a photograph becomes a small WebP.
Palette artwork keeps its transparent index: the transparency is restored before
the picture is resampled, and the alpha channel survives the re-encode.

The ingest rule is applied by:

- `MediaService::upload()` — AdminCP upload of a new picture.
- `MediaService::uploadBytes()` — programmatic and gallery imports.
- `GalleryAssetService::applyToItem()` — WebShop Reference gallery import.
- `ItemImagePublisher::publish()` — writing the public copy.
- `ItemImageMaintenance` — bringing artwork that predates the rule back under it.

### 2. One publisher, one file per address

`ZendaMod\CommerceCore\Admin\ItemImagePublisher` writes the public copy in
`templates/default/img/items/<group>_<index>.<ext>`. The publisher removes the
other raster files of the same address, so a re-upload replaces the artwork
instead of leaving a shadowed high definition copy next to it.

`Bootstrap::publishItemImage()` publishes the managed picture of an address, so
the media store and the public directory always show the same normalized file.

### 3. One budget, configured once

Commerce Core settings carry the media budget:

```json
{
  "media": {
    "max_image_edge": 512,
    "max_image_bytes": 262144
  }
}
```

Both values are validated by `Settings::validate()`:

| Setting | Range | Meaning |
|---|---|---|
| `max_image_edge` | 64 – 4096 pixels | longest side kept for a stored picture |
| `max_image_bytes` | 16 KiB – 8 MiB | weight above which a picture is re-encoded even when it already fits |

AdminCP → Commerce Core → Catalog → **Media & Artwork** edits the budget and
triggers the normalization of the artwork that is already stored.

### 4. Bounded rendering

`templates/default/inc/webshop.php` renders the catalog card with the styled
`mu-item-img` class, the same class the item market uses. `item-market.css`
constrains it to 80 × 80 pixels with `object-fit: contain`, and a second rule
bounds every picture inside a `.mu-card-visual` so a high definition upload can
never overflow the card, whichever module rendered the markup.

### 5. Maintenance

```bash
php dev/tools/normalize-item-images.php --dry-run   # report only
php dev/tools/normalize-item-images.php --apply      # rewrite the artwork
```

The tool normalizes the public template directory in place and re-stores managed
media files through the media service, so the database alias of every managed
picture stays valid.

## Input limits

The input limit and the stored size are two different things:

| Limit | Value | Where |
|---|---|---|
| Upload size | 16 MiB | `UploadSanitizer::MAX_IMAGE_BYTES` |
| Upload dimensions | 4096 × 4096 | `UploadSanitizer::MAX_IMAGE_EDGE` |
| Stored dimensions | 512 px longest side | `media.max_image_edge` |
| Stored weight | 256 KiB | `media.max_image_bytes` |

A high definition upload is accepted and normalized. The webshop never stores
or serves the original.

## Verification

`dev/tests/webshop-multiwarehouse.php` covers the contract:

- artwork inside the budget is stored byte for byte;
- high definition artwork is downscaled to the budget and gets smaller;
- a transparent sprite keeps its transparency;
- a photograph is re-encoded into a publishable and lighter format;
- a file that is not a picture is rejected;
- publishing replaces the previous artwork instead of shadowing it;
- the resolver serves the published picture;
- the settings accept the budget and reject an out of range value;
- the webshop renders the styled class and the stylesheet bounds the picture.

## Extending the system

A new module that stores item artwork uses the same two services:

```php
$normalizer = $core->itemImageNormalizer();          // the shared ingest rule
$publisher  = $core->itemImagePublisher();            // the shared public copy

$normalized = $normalizer->normalize($bytes, 'png'); // one budget, one format
$published  = $publisher->publishNormalized($group, $index, $normalized);
```

Nothing else has to know about pixel budgets, re-encoding or shadowed files.
