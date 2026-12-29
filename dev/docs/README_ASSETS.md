# Included assets: what is real and what is a reference

- Concept website screenshots (full size) are **visual reference materials** only. They show target appearance, layout and story but contain pre-rendered text and interface; don't set them as production `background-image` or slice them into production buttons.
- Crops inside `references/details/` are also reference views, not clean artwork.
- The `ornaments/*.svg` files are **original independent decorative layers** which may be used, scaled or edited on the real website. Check them in a browser, especially metallic detail at small sizes.
- `styles/holyknight-starter.css` is a **scoped design-token prototype**. It is not a complete WebEngine theme and must be adapted to the real CSS cascade and class names. Its source URLs are relative to its current location.
- For a convincing full result, create standalone knight, princess and cathedral assets according to `docs/ARTWORK_PRODUCTION_BRIEFS.md`. Document ownership and paths in `REDESIGN_ASSETS.md`.
