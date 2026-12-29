# Plain fixed-level Webshop products

In AdminCP → Commerce Core → Products, edit or create the product. Under
**Fixed item options**, select **Plain item / fixed level (no Excellent options)**
and set **Item level** to the raw level encoded by your server. Save the product,
then enable its Webshop listing and set its price and currency as usual.

This preset locks minimum and maximum level to Item level, removes fixed
enhancements, and disables optional Excellent, additional, skill, luck, Ancient,
Harmony, 380 and socket enhancements. Stack sizes, stackability, durability and
listing prices are not changed. Existing products are not converted automatically.
The selector is a save-time preset, not a new database column: the resulting
constraints remain effective when reopening or saving the product normally.

For a plain jewel, use raw level 0 unless your server defines another variant.
For a box at (14,11), use the raw variant level your server expects (for example,
8 through 12). A displayed box tier is not necessarily the raw item level. Create
separate product SKUs/listings to offer separate fixed variants and prices.
Active item-format level limits still apply; this preset does not bypass them.

The storefront now starts at the product level within its allowed bounds, with
no optional enhancements and only the minimum required Excellent choices. Card
tooltip, initial price, modal and omitted-option checkout use this same variant.
Zero limits are preserved by the modal rather than replaced with equipment defaults.
Submitted options remain validated server-side before charging or delivery.

Offline coverage includes (14,11) raw levels 8–12 and a (14,13) jewel at level 0:
synthetic checkout, exact card-price charging, decoded warehouse delivery, and
rejection of tampered levels/Excellent bits. No live SQL Server or HTTP access is
needed for these tests.