# Default rankings page

AdminCP Rankings Settings lists Overview, available built-in ranking pages
(Hall of Fame, Hall of Honor, Castle Siege), and enabled dynamic rankings that
pass the public visibility rules. Hidden guild rankings are not offered.

A missing/deleted/hidden default is shown with a warning and a usable Overview
selection, never a disabled selected placeholder. Saving Overview clears the
stored slug. Reading settings does not rewrite configuration. Public rankings
fall back to Overview for empty, malformed, or unavailable defaults.

Saving requires POST, CSRF, complete typed fields, an available selection, and
the configuration revision from the rendered form. Stale tabs must reload.
The XML writer locks, preserves unrelated nodes, replaces duplicate controlled
nodes, and uses same-directory temporary-file replacement. The configuration
directory must permit lock/temp creation and replacement. The repository cache
is invalidated after a successful save so the same response shows the new value.

Verification from `C:\xampp\htdocs`:

```powershell
& C:\xampp\php\php.exe C:\xampp\htdocs\dev\tests\ranking-default-settings.php
& C:\xampp\php\php.exe C:\xampp\htdocs\dev\tests\ranking-visibility-controller.php
```

The settings fixture runs the actual controller and configuration repository
against owned temporary XML; all ranking dependencies are synthetic. It removes
its fixture files afterward. No installed settings, accounts, or SQL are touched.
These tests do not certify authenticated browser behavior or live MSSQL.