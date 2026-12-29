# Product editor and migration follow-up

* Products now offer **Create copy**. Loading a copy is read-only and creates an
  unsaved new-product draft, never an edit of its source. It retains definition
  settings and limits, generates a bounded SKU, clears the title and artwork
  override, and excludes listing prices, stock, history and stored identity.
  Change the item index and save. The blank title resolves from the active
  imported Item.txt/XML catalog. If the item is not imported, supply a title.
* Product preview renders artwork once in its dedicated panel. Only product
  draft tooltip rendering omits the embedded image; package/player tooltips
  retain their existing behavior.
* Migration 005 defers the excellent-constraint SQL compilation with
  `sys.sp_executesql`, so its newly added columns exist before the constraint
  statement is compiled. Constraint discovery is scoped to the product table.
  The migrator recognizes only the two exact reviewed pre-fix checksums (LF and
  CRLF), in addition to the fixed source. Arbitrary changes remain a mismatch.
  A previously successful installation is not rerun; pending 005 uses the fix.
* No installed migration or data adoption was performed. SQL Server execution
  still requires an isolated integration rehearsal. Existing transaction,
  application-lock, audit, checksum and rollback checks remain in place.

Isolated checks: `C:\xampp\htdocs\tests\CommerceCore\run.php --keep-going`,
`C:\xampp\htdocs\dev\tests\catalog-product-form.php`,
`C:\xampp\htdocs\dev\tests\webshop-multiwarehouse.php`,
`C:\xampp\htdocs\dev\tests\admin-security.php`, and
`C:\xampp\htdocs\dev\tests\catalog-editor.js`.