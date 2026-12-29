# Standalone Lottery page

Lottery now lives at the internal route `lottery/`. Guests see a Visitor Mode
introduction; live draws and account actions require a signed-in account.
My Account no longer loads lottery data or embeds the lottery panel.
Draw eligibility, account ownership, CSRF validation, claims and reward rules
remain in the existing gateway and POST adapter. The legacy `usercp/lottery/`
action URL remains supported and returns to `lottery/` after submission.

## Add Lottery to Navbar Extras

In **AdminCP → Website navigation**, add an entry with:

- **Link type:** Website page
- **Website page:** Website — Lottery
- **Translated label:** Lottery — `menu_txt_lottery`
- **Icon:** Lottery (ticket)
- **Menu group:** EXTRAS dropdown
- **Audience:** Signed-in players (or Everyone, if guests should see the link
  and be asked to log in)
- **Status:** Shown
- Choose the display order, then save.

Existing saved navbar entries are not rewritten and no lottery link is added
automatically. Lottery administration stays in its existing module settings.
The page displays an empty state when no draws or pending rewards are available;
existing award history is still shown on this dedicated page.

Verification uses `dev/tests/lottery-ui.php`, `dev/tests/lottery.php`, and
`dev/tests/admin-config-ux.php` with synthetic services/configuration. These do
not replace authenticated browser verification or exercise installed SQL data.