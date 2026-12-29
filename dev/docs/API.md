# API v1

Base URL: `http://localhost/webengineExample/api/v1`.

| Method | Path | Access | Result |
| --- | --- | --- | --- |
| GET / HEAD | `/health` | Public | Liveness, no database probe |
| GET | `/session` | Public | Current user (or null), CSRF token |
| GET | `/me` | Session | MU account ID, username, administrator flag |
| GET | `/status` | Public | Live online account count; 503 on game database failure |
| GET | `/me/characters` | Session | Only the authenticated account's characters |
| GET | `/me/social-shares` | Session | Prepared posts, platform cooldowns and private reward history |
| POST | `/me/social-shares/claim` | Session + CSRF | Award configured Community Rewards coins, once per platform every 24 hours |
| GET | `/me/discord-link` | Session | Own permanent Discord link and configured one-time reward |
| POST | `/me/discord-link/start` | Session + CSRF | Begin verified Discord authorization after permanent/public consent |
| GET | `/events?limit=12` | Public | Server clock, configured timezone, upcoming starts and five-minute activity windows |
| GET | `/market/categories` | Public | List of item categories (0-15) for marketplace filtering |
| GET | `/market/config` | Public | Public market rules: fees, limits, durations, currencies |
| GET | `/market/browse` | Public | Paginated listings with group, currency, level, and sort filters |
| GET | `/market/listings/{id}` | Public | Listing details and formatted item tooltips |
| GET | `/me/market/listings` | Session | Authenticated player's active, sold, expired, and cancelled listings |
| GET | `/me/market/history` | Session | Authenticated player's purchase history |
| GET | `/me/market/warehouse` | Session | Warehouse visual item grid with offline enforcement status |
| POST | `/me/market/list` | Session + CSRF | List item from warehouse into marketplace escrow |
| POST | `/me/market/buy` | Session + CSRF | Buy listing with atomic debit, delivery, and escrow release |
| POST | `/me/market/cancel` | Session + CSRF | Cancel active listing and return item to warehouse |
| POST | `/me/market/reclaim` | Session + CSRF | Reclaim expired listing back to warehouse |
| POST | `/admin/market/listings/{id}/cancel` | Admin + CSRF | Moderator cancellation restoring escrow to seller warehouse |
| GET | `/admin/commerce/queue` | Admin | Transactional outbox delivery queue status |
| GET | `/admin/commerce/transactions` | Admin | Recent commerce transaction records |
| POST | `/admin/commerce/queue/{id}/retry` | Admin + CSRF | Retry pending or deferred queue delivery |
| POST | `/admin/commerce/transactions/{id}/refund` | Admin + CSRF | Refund undelivered debited transaction |
| GET | `/admin/commerce/settings` | Admin | Commerce Core settings and database compatibility report |
| POST | `/admin/commerce/settings/validate` | Admin + CSRF | Validate candidate mapping and subsystem settings against database |
| POST | `/admin/commerce/settings` | Admin + CSRF | Save mapping and subsystem settings with database compatibility validation |
| GET | `/admin/modules` | Admin | Backend and website module inventory |
| GET | `/admin/modules/family` | Admin | Read-only OmniDragon Family member inventory |
| GET | `/openapi` | Public | OpenAPI 3.0.3 document |

Normal success responses use `{"data": ...}`. Errors use:

```json
{
  "error": {
    "status": 401,
    "message": "Sign in through the website first.",
    "request_id": "0123456789abcdef"
  }
}
```

Responses set `X-Request-ID`, `Cache-Control: no-store`, JSON UTF-8 content type, `nosniff` and frame denial. Database outages return JSON failures rather than silently reporting zero online players. Website maintenance and the existing IP blocklist also apply to API requests. A session may access private routes until its configured login timeout expires; expired sessions return JSON 401 rather than redirecting to HTML.

## Browser use

Discord authorization starts with boolean `confirm_permanent: true`; the response contains `authorization_url` for the browser to visit. The server verifies the returned identity through Discord and redirects to `usercp/voteshop/?tab=discord`. The default reward is 50 vote points, configurable by the owner. The account and verified Discord identity are unique and permanent; there is no unlink route. Tokens and credentials are not exposed in state responses. See [Discord application setup and deployment](DISCORD-LINKING.md).

Social sharing claims use `campaign`, `platform` and boolean `shared` fields. They trust the player's confirmation; the server takes the reward from `socialshares.json` (`reward_points`, default 2) and fixes the cooldown at 86,400 seconds per account/platform across all campaigns. Client reward or amount fields cannot override the setting. GET state exposes the current `points` value; a successful POST returns the actual `awarded` amount. History retains the original award values, and changing the configured amount does not reset cooldowns. Cooldown conflicts return 409 with `Retry-After`. See [social sharing configuration and deployment](SOCIAL-SHARING.md).

The events response includes `server_now` and `active_window_seconds` (300). Each enabled entry has ISO 8601 `last_at`, `next_at` and `active_until`, plus a boolean `running`. Activity starts at the latest scheduled occurrence and ends exactly five minutes later. The existing `active` configuration field still means the entry is enabled. The calendar uses the server clock and periodically refreshes these timestamps; filtering does not change the returned schedule.

## Commerce Core and Player Market

Player marketplace listings and item warehouse operations are available via `/api/v1/market/*` and `/api/v1/me/market/*`:

- **Public Marketplace**:
  - `GET /market/categories`: Returns the 16 item category codes (`0` = Swords, ..., `15` = Scrolls).
  - `GET /market/config`: Returns active fee percentage, min/max prices, duration ranges, and allowed payout currencies.
  - `GET /market/browse`: Supports query filters `group`, `currency`, `level_min`, `level_max`, `seller`, `sort` (`date_desc`, `price_asc`, `price_desc`, `level_desc`), `page`, and `limit`. Each item payload includes full tooltip details (`details.name`, `quality`, `options`, `exc_options`, `width`, `height`).
  - `GET /market/listings/{id}`: Returns single listing inspection.

- **Offline Enforcement**:
  - State-changing marketplace operations (`POST /me/market/list`, `POST /me/market/buy`, `POST /me/market/cancel`, `POST /me/market/reclaim`) require the player to be disconnected from the game server (`ConnectStat = 0`). If the account is online, the API immediately halts and returns HTTP 409 Conflict.
  - `GET /me/market/warehouse`: Returns the player's 8×15 warehouse visual grid and the live `is_online` status flag.

- **Private Listings**:
  - Sellers can optionally provide a `pin` (4–32 characters). Private listings are hidden from public browse by default, and purchasers must provide the matching PIN in `POST /me/market/buy`.

- **Administration and Outbox Queue**:
  - `POST /admin/market/listings/{id}/cancel`: Allows owners/moderators to delist items and safely return them to the seller's warehouse.
  - `GET /admin/commerce/queue` & `POST /admin/commerce/queue/{id}/retry`: Inspect and retry undelivered items in the transactional outbox queue.
  - `GET /admin/commerce/transactions` & `POST /admin/commerce/transactions/{id}/refund`: Inspect and refund debited transactions.
  - `GET /admin/commerce/settings`: Inspect current Commerce Core settings and subsystem database compatibility report.
  - `POST /admin/commerce/settings/validate`: Dry-run validation of candidate mapping and subsystem settings against database schema metadata.
  - `POST /admin/commerce/settings`: Persist new mapping and subsystem settings with database compatibility validation.

Sign in through the existing website. The API shares its session cookie and CSRF field, so there is no second login or credential database. API v1 does not accept bearer tokens. No permissive CORS policy is enabled.

Administrator API routes honor the AdminCP session's IP binding and initial session-ID rotation. If the client address changes, sign in again; forwarded IPs are accepted only from explicitly configured trusted proxies.

```javascript
const base = '/webengineExample/api/v1';
const session = await fetch(`${base}/session`, {credentials: 'same-origin'})
    .then(response => response.json());

const characters = await fetch(`${base}/me/characters`, {
    credentials: 'same-origin'
}).then(response => response.json());

// Administrator session required. Affects only the events API module.
const response = await fetch(`${base}/admin/modules/events`, {
    method: 'PATCH',
    credentials: 'same-origin',
    headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': session.data.csrf_token
    },
    body: JSON.stringify({enabled: false})
});
```

The `enabled` value must be a boolean (or 0/1). The system module cannot be disabled. Disabled modules have no routes on subsequent requests; this does not delete their data or disable the existing website calendar. Website module controls live in **AdminCP → Herramientas → Backend & API**.

`/me/characters` takes the account exclusively from the authenticated session. Passing a username in query parameters does not allow selecting another account. Public character/online reads honor the selected profile's table definitions.

The [Kayito 0.97k profile](KAYITO97K_PROFILE.md) uses native `Character`, `AccountCharacter` and `MEMB_STAT` tables for these reads. Account/session IDs come from WebEngine-owned account objects in that same native database, without adding a column to native `MEMB_INFO`. Server Mode metadata validates tables and views, including the account projection; Kayito must pass its addon/password-storage checks before activation. Unsupported master/Gens/union and modern event presets are unavailable for this profile. API routes, authorization and response shapes retain their existing contracts.

Default limits: 120 API requests per minute per direct/trusted-normalized client IP, and a 1 MB JSON body limit. Limit failures return HTTP 429 with `Retry-After`. Malformed JSON is 400; invalid input is 422; missing permissions are 401/403; unknown paths are 404; method mismatches are 405 with `Allow`; failed CSRF is 419.

`api/online.php` remains compatible with the old frontend and returns `{"online": 24}` on success. It uses the same policies and game read service as `/status`.

The generated OpenAPI describes active routes and declared write schemas. It is a starting contract; custom modules should supply specific response schemas before publishing external integrations.

## Inventory & Warehouse reads (Storage module, 2026-10-22)

The `storage` backend module exposes read-only container access for whichever database is currently loaded. Container geometry and item width come from discovered column metadata, so the same routes serve 10-byte (Kayito), 16-byte (MuEMU family) and evidenced 32-byte vendor layouts from one code path.

| Route | Access | Purpose |
| --- | --- | --- |
| `GET /me/characters/{name}/inventory` | session | Character inventory with equipment, bag items and geometry. |
| `GET /me/characters/{name}/equipment` | session | Equipped slots only, with slot descriptions. |
| `GET /me/warehouse` | session | Account warehouse. |
| `GET /me/extended-warehouse?vault=N` | session | Extended warehouse for one vault. |
| `GET /storage/compatibility` | session | What the loaded database actually supports. |

Every response carries its own `codec`, `item_bytes`, `layout_id`, `status`, `read_ready` and `write_ready`, so a caller can distinguish a decoded read from a layout that has not been proven. Writes are never attempted here: a slot that fails lossless re-encoding is reported `write_ready: false` with its reason rather than being written.

`GET /storage/compatibility` returns `503` until the loaded database has actually been detected. It reports the detected capability state verbatim and never falls back to per-emulator defaults, so an unprobed layout reads as unprobed rather than as a plausible guess. Distinguish the two failure modes: `verified: false` on `adapter_family` means the server family has no reviewed adapter; `status` on a container means that specific binary layout is unsupported.

Scope limits worth knowing: these routes cover the Universal storage engine. The Commerce Core multi-vault stack (`MultiWarehouseService`, vault locking and 2D bin packing) is a separate adapter-based path and is not exposed here, and the legacy AdminCP item preview in `includes/classes/class.items.php` still decodes only the Kayito 10-byte layout.