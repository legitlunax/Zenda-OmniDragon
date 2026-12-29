# Visitor Mode

Guests can open Item Market (`market/` or `usercp/itemmarket/`), Workshop
(`usercp/workshop/`), VIP Shop (`usercp/vipshop/`), Community Rewards (`usercp/voteshop/`), Guilds
(`usercp/guilds/`), Lottery (`lottery/`, including `usercp/lottery/`),
Support Tickets (`usercp/supporttickets/`) and Battle Pass (`battlepass/`) without being
redirected to login.

These are public feature introductions, not live account screens. Each explains
the module and offers Log in / Create account links. No fabricated listings,
draws, balances, guild memberships or tickets are presented. The visitor path
does not resolve backend services, read private account data, consume account
notices or change sessions. Guest non-GET/HEAD requests receive HTTP 403 and
never reach the action controller. Existing API authentication remains unchanged.

Signed-in controllers and module availability checks are unchanged. Public
introductions describe capabilities; they do not promise that a feature is
enabled or that an account qualifies for a reward. Visitor copy is currently
English. Real public catalogs/directories are not exposed by this change.

## Navigation

In AdminCP Website navigation, set the desired entry's **Audience** to
**Everyone** and **Status** to **Shown**. Choose **EXTRAS dropdown** or the main
menu as desired. Saved navigation is not automatically rewritten. Existing
signed-in-only entries will still be hidden from guests until you change their
audience. Account-only menus and private endpoints remain account-only.

## Implementation and tests

`PublicSite/VisitorMode` supplies presentation data; the active theme may provide
`inc/visitor-mode.php`, with a default-template fallback. The default template
loads `visitor-mode.css` on the supported guest routes. No client requests or
JavaScript are needed for the introduction.

Run `php dev/tests/visitor-mode.php` for real-controller guest GET/POST checks
with a backend stub that refuses every service access. `lottery-ui.php` also
checks the lottery guest view. These isolated fixtures do not replace
authenticated browser verification of the existing player screens.