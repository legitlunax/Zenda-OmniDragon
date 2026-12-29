# Community Rewards social sharing

Vote-site redirect follow-up, 2026-10-13: the shared external redirect helper now preserves complete HTTP/HTTPS links instead of sending them to the internal-path validator. Community Rewards voting, its reward/cooldown rules and social-sharing destinations retain their existing behavior. See [verification and scope](URL-REDIRECTS-2026-10-13.md).

Community Rewards includes prepared posts for Facebook, X, WhatsApp, Telegram and Reddit. Captions are preconfigured in English, Spanish and Portuguese, using the operator's own public server link as the production link. The player's selected website language chooses the caption.

The interface has Voting, Sharing and Exchanging tabs with shared account balances above them. Activity histories stay in their matching sections. Tabs support keyboard navigation, browser back, direct links and ordinary page navigation when JavaScript is unavailable. Failed and successful submissions reopen the section where the action happened.

Players open the share destination, publish or send the prepared content, check the confirmation box and claim the **configured reward** in the account currency selected under **AdminCP → Community Rewards → Community Currency**. The default award is **2 units**. Voting, social sharing, Discord linking and exchanges use that same wallet. The registered Zenda Points currency uses the existing `ZendaWeb_VOTESHOP_POINTS` rows and preserves their balances. A selected Credits Configuration supplies the displayed currency title; the legacy wallet option uses `voteshop.json` (`points_name`). Opening a link and copying text award nothing. Claims use goodwill: no external account login, proof review or verification is performed.

Each account can claim once on **each platform every rolling 24 hours**. All campaigns on that platform share the cooldown. New captions, campaign IDs, reward amounts, another browser or another device do not reset it. With five enabled platforms, an account can earn five times the configured amount per 24 hours (10 coins at the default). A reward becomes available again exactly 86,400 seconds after its previous claim.

## Administration

Disabling sharing rewards hides the Sharing tab and panel. Direct links to the disabled section fall back to Voting.

Open **AdminCP → Community Rewards → Social Sharing**. Enable/disable rewards, campaigns or individual platforms, change the public server link, edit each translated caption, and optionally add an HTTPS image/video link. Up to 12 campaigns are supported. Leave a new row's campaign ID blank to omit it. Disabling Community Rewards also disables these rewards.

Set **Reward (currency name)** to the amount awarded for each confirmed share. This setting applies to every campaign and platform. It accepts whole numbers from 1 to 2,100,000,000; disable sharing rewards to stop awards. Saving a new amount changes future claims and the displayed offers while keeping existing platform cooldowns and historical award amounts. Awards respect the selected currency's balance column limit and offline protection. Changing the selected wallet keeps prior balances in their original storage and does not reset sharing cooldowns.

Facebook opens a link share dialog and offers the caption for copying. X, WhatsApp and Telegram open their prepared-message sharing destinations. Reddit opens a link submission with the campaign URL and a prepared title, limited to 300 Unicode characters. An optional campaign media link provides artwork or video to use. No post is published automatically by the CMS.

Platform references: [X Web Intents](https://docs.x.com/x-for-websites/web-intents/overview), [Telegram sharing buttons](https://core.telegram.org/widgets/share), [WhatsApp click to chat](https://faq.whatsapp.com/5913398998672934).

## Backend and deployment

Content and the global `reward_points` integer live in `includes/config/socialshares.json`. Configurations that omit `reward_points` retain the default of 2. The modular backend services are `social.campaigns` and `social.rewards`, implemented in `includes/backend/src/SocialSharing/`. The website controller and API call the same reward service; caption and button behavior live in the active template's commerce partial, CSS and JavaScript.

Older deployed configurations are adapted in memory: Instagram and TikTok offers are removed, and a missing Reddit post inherits the existing campaign captions and URL. Existing platform toggles, reward amount, account balances, cooldowns and historical claims remain intact. Reddit can be enabled or disabled in AdminCP like the other platforms. Removed platforms cannot receive new rewards; their previous claim history is retained.

The reward transaction locks the account and its stable points row (or its missing primary-key range), checks the latest platform claim, then updates the selected wallet and writes the award amount, currency reference and currency title to history together. Errors roll back balance creation, the award and cooldown history. The currency layer uses qualified table names on that same connection when the wallet belongs to the other configured SQL Server database. Duplicate requests cannot award a second reward. The server takes the reward from its validated configuration and fixes the interval at 86,400 seconds; client fields cannot override either value.

Install or upgrade the history table in the database containing `ZendaWeb_VOTESHOP_POINTS`:

```powershell
C:\xampp\php\php.exe dev/sql/install-social-shares.php
C:\xampp\php\php.exe dev/sql/install-community-currencies.php
```

The installers follow the configured database/environment overrides and are safe to rerun. Social sharing installation creates `dbo.ZendaWeb_SOCIAL_SHARES`, upgrades the older fixed-two-coins constraint to accept configurable amounts, and adds Reddit to the supported history platforms. The community currency installation adds nullable currency reference/title fields to existing community history tables. The history constraint still permits existing Instagram and TikTok records. Existing balances, claims and cooldowns are preserved. Rerun both against the production configuration when deploying this update; uploading PHP/JSON files does not upgrade SQL tables. If the history table is unavailable, the sharing section shows an unavailable state and the existing exchange remains accessible.

Private API routes:

| Method | Path under `/api/v1` | Behavior |
| --- | --- | --- |
| GET | `/me/social-shares` | Prepared posts, account cooldowns and the account's latest 12 sharing rewards |
| POST | `/me/social-shares/claim` | Claim the configured amount using `campaign`, `platform` and boolean `shared` |

POST requires the existing signed-in session and its CSRF token. The account comes exclusively from that session. Cooldown conflicts return HTTP 409 with `Retry-After`; invalid posts or missing confirmation return 422; missing CSRF returns 419. History does not expose another account's claims or raw account fields.

The GET response exposes the current reward as `points`, each post's `points`, and the selected wallet's `currency_name`. A successful claim returns its actual `awarded` amount, new balance and currency name. New history entries retain their `points`, `credit_reference` and `credit_name` even after the administrator changes the wallet or its title. Older entries without a saved currency title display as generic points.

## Checks

`php dev/tests/social-sharing.php` covers prepared content, reward configuration/defaults and invalid values, balance limits, exact cooldown boundaries, account isolation, all campaigns sharing a platform cooldown, rollback, API identity/CSRF, client reward tampering and real template rendering in three languages with synthetic data. It verifies that changing the amount preserves cooldowns, history and actual-award success messages. `social-sharing-ui.js` checks copying, fallback behavior, duplicate form submission and browser-history restoration. Both are registered in `dev/run.php` (JavaScript through `--node`).

`php dev/tests/social-sharing-sql.php` is an explicit SQL integration test. It writes only connection-local temporary tables and verifies database rollback, the 24-hour boundary and a normal vote interleaved with a social reward. It never modifies real account balances. It is excluded from the default runner.
