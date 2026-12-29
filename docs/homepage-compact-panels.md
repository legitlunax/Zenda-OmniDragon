# Homepage events and compact rankings

The homepage schedule and Top Rankings share a bounded panel height: 500px on
desktop/tablet and 480px on small screens. They have equal-width desktop columns,
stack at the existing 1100px breakpoint, and scroll their lists internally.
Headers, timezone and event paging remain outside the scrolling content.
Switching rankings does not change either panel's height. Existing artwork,
palette/frame styling, schedule polling and event paging remain in place.
Rankings advance every three seconds and loop back to the first group. Manual
arrows also wrap and restart the interval. Rotation pauses while the tab is
hidden or keyboard focus is inside the panel, so focused links are not hidden.
Single/empty groups do not start a timer.

HomeRankings reads enabled definitions through loadAll and applies rankingVisible,
including guild visibility. Each group contains at most ten entries. Rows show
position, class avatar or guild mark/shield, name, and at most one numeric metric.
The leading ORDER BY column is preferred when it matches display metadata;
otherwise the first displayable numeric column is used. Metadata such as account
IDs, class and map numbers is excluded. Missing/malformed metrics become
identity-only rows. Unknown text fields are never displayed as substitute scores.
Names, titles and values are escaped; long strings truncate inside bounded columns
and remain available through title text. Guild links use guild profile routes.

Isolated verification:

```powershell
& C:\xampp\php\php.exe C:\xampp\htdocs\dev\tests\home-ranking-compact.php
node C:\xampp\htdocs\dev\tests\home-ranking-compact-browser.js
node C:\xampp\htdocs\dev\tests\home-ranking-rotation.js
```

The browser test uses the real ranking template with synthetic player/guild/custom
data, real CSS and ranking paging JavaScript. It checks matched heights, stable
group switching and overflow at 1440, 1100, 768, 390 and 320px. It creates an owned
temporary HTML/Chrome profile and removes them afterward; screenshots are kept in
the system temporary directory. It does not bootstrap the CMS, query SQL, or
certify authenticated production routes or every possible custom query schema.