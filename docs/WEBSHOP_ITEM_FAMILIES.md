# Webshop item families

Products & Packages uses the active server item catalog for names and dimensions.
Create a product, configure its sale preset, then publish a Webshop channel listing.
No preset creates products or changes existing listings automatically.

## Presets

- **Jewel / box / miscellaneous** locks the configured raw item level and disables
  equipment enhancements. Use it for individual jewels, reward boxes and other
  non-equipment items. Select group and index from the deployed item definitions.
- **Non-Excellent equipment** clears fixed Excellent bits and all Excellent
  allowances while preserving independently configured Luck, Additional and other
  allowances.
- **Wings / cape** conservatively retains level, Additional and Luck allowances,
  while disabling Skill, Excellent, Ancient, Harmony, 380 and sockets. Wing
  generations differ: use **Use the allowances below** to explicitly configure
  options verified for your deployed server. A group number does not prove wing
  option compatibility.

For **Box of Kundun +5**, enter the raw encoded level required by your server's
item definitions. A displayed tier is not necessarily the raw level byte. The
fixed preset preserves that level; it does not infer a mapping from the title.

## Stacks

Only enable `is_stackable` when the server supports it for that item. Configure
the permitted quantities in `stack_sizes`, for example `[1,10,20,30]`. The
storefront offers those choices, not an unrestricted quantity input. Each stack
occupies one item footprint; this is not a bulk-purchase item count.

The configured durability is preferred as the initial stack quantity when it is
allowed. Otherwise the first allowed quantity is used. Known compressed jewel
definitions encode x10/x20/x30 as raw levels 0/1/2. Final encoded levels still
must satisfy the product's level bounds. Disable stacking to retain a fixed
raw item instead of invoking compressed-jewel quantity encoding.

Optional `stack_unit_price` pricing uses the encoded stack quantity. Without
that explicit rule, the configured listing price is retained. Invalid and
unconfigured quantities are rejected server-side.

## Verification boundary

Offline tests cover request normalization, presets, stack bounds, classic and
modern validation, 10/16-byte encode/decode round trips, and checkout DOM behavior.
32-byte validation does not certify an unknown vendor layout: writes still
require the existing evidenced deployment codec. No live purchase or inventory
mutation is part of these tests.