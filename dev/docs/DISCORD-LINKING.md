# Community Rewards: Discord linking

Community Rewards keeps the existing `usercp/voteshop/` address, vote balances, voting history, sharing cooldowns and exchange products. The Discord tab adds a verified, permanent link and a one-time reward of **50 units** by default. Awards use the account currency selected under **AdminCP → Community Rewards → Community Currency**, shared with voting, sharing and exchanges. The registered Zenda Points currency uses the existing points ledger without transferring or resetting its balances. The owner can change the reward amount in AdminCP; existing awards retain their original amount and saved currency title.

## Application setup

1. On each database deployment, run `php dev/sql/install-discord-links.php`, then `php dev/sql/install-community-currencies.php` from the project root. They create the link table and its constraints/trigger and add history currency fields in the configured account database without changing existing balances. The Community Rewards points table must already exist. Running the installers again preserves links and balances. Do not invoke them over HTTP.
2. Open **AdminCP → Community Rewards → Discord** as the owner. Enter the Discord application's client ID and client secret. Secret fields never display saved credentials; blank preserves the saved secret, and clearing is explicit.
3. Choose **Use this website**, or select **Use a different website URL** for a production callback. Save, then copy the **Callback to register in Discord** field into the application's **OAuth2 → Redirects** in [Discord Developer Portal](https://discord.com/developers/applications). The registered URL must match the saved callback exactly. The callback is `api/discord/callback.php` under the deployed website address; localhost HTTP is accepted, and production requires HTTPS.
4. Enable Discord linking and save. Players can now open **Community Rewards → Discord**, acknowledge the permanent public link, and continue to Discord to verify ownership. Use the same Discord application credentials and the production callback when deploying files to production.

Local callback for a site installed at the web root: `http://localhost/api/discord/callback.php`.

For a production site installed at `https://mu.example/`, the callback is `https://mu.example/api/discord/callback.php`. Register both URLs in the same Discord application if you use both environments, and select **Use this website** in each site's AdminCP. The homepage itself cannot complete linking. An invalid OAuth2 `redirect_uri` error means the URL sent to Discord must be checked against the application's registered redirects, including HTTP/HTTPS, hostname, subdirectory and trailing slash.

The Discord URL Generator is not needed: Community Rewards generates its authorization URL with only the `identify` scope and a session-bound `state`. Selecting email, guild, RPC or other scopes in the portal's generator does not configure this website. Begin each attempt with **Continue with Discord** on the website.

Until credentials and the callback are configured, the tab explains that linking is unavailable and offers no authorization form. Voting, sharing and exchanging continue to work.

## Linking and reward rules

Disabling Discord linking hides the Discord tab and panel in Community Rewards. Direct links to the disabled section fall back to Voting; existing permanent links remain visible on character profiles.

Only Discord's authorization-code response can establish a link. Authorization requests use `identify`; the server exchanges the code and reads `/users/@me` over HTTPS. Access tokens, refresh tokens, authorization codes and Discord email addresses are never stored in the link table, session or application logs. See Discord's [OAuth2 documentation](https://docs.discord.com/developers/topics/oauth2) and [user resource](https://docs.discord.com/developers/resources/user).

The authorization nonce expires after ten minutes, belongs to the signed-in game account, and is consumed before verification. Changes to credentials, callback or reward settings invalidate pending authorization. The callback needs the same logged-in session, so a player who switches accounts must start linking again. Cancellation, provider errors, expired authorization and failed SQL delivery give no points.

A single SQL transaction inserts the permanent identity and credits the selected account wallet. Its `credit_reference` and `credit_name` preserve the original award currency in the private account history; older links without a saved currency title display generic points. Awards honor the selected Credits Configuration's offline protection and balance column limit. Changing wallets leaves previous balances in their original storage and does not award existing links again. Unique constraints cover the game account ID, case-insensitive account name and Discord ID. Repeating an already completed link awards zero additional points; attempting another Discord identity or using the same Discord on another game account fails. A database trigger rejects deletion and reassignment of links, including changes to their original date or reward. There is no unlink endpoint or administrative unlink control.

All current character profiles display the linked Discord username and a Discord profile link. Profiles resolve the character's current account owner privately, including after character transfers. They never add the game account name, reward amount or purchase data to the public profile. If Discord storage is temporarily unavailable, character profiles still render.

Disable new linking in AdminCP to stop future authorization. Existing permanent links remain visible. Browser storage does not hold the Discord link or enforce uniqueness; the account database is authoritative.

## Backend and checks

The module uses `discord.settings`, `discord.client`, `discord.links` and `discord.flow` services under `includes/backend/src/Discord/`. The versioned API provides authenticated `GET /me/discord-link` state and CSRF-protected `POST /me/discord-link/start` with `confirm_permanent: true`. It returns an authorization URL; the final redirect lands in the normal website callback. Account names and Discord IDs submitted by clients cannot select an identity or bypass verification. No unlink route exists.

Run `php dev/run.php --unit-only` for isolated regression checks. `dev/tests/discord-link.php` checks configuration, transport, nonce lifecycle, atomic awards and conflicts. `dev/tests/discord-link-web.php` exercises the real website controllers, AdminCP form and character profile with synthetic sessions, injected Discord responses and isolated storage. These fixtures never authorize a real Discord account or change real game balances. `php dev/tests/discord-link-sql.php` explicitly tests real SQL Server transactions and unique indexes using connection-local temporary tables; it is excluded from the standard runner.
