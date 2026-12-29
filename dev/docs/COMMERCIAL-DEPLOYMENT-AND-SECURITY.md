# Commercial Deployment, Security & Packaging Guide

- **Author / Lead Engineer:** Gonzalo Ciocca
- **Email:** gonzalo.ciocca@hotmail.com

---

## 1. Security Architecture

### 1.1 Authentication, Sessions & CSRF
- **Password Codec (`WebEngine\Backend\Game\PasswordCodec`):** Supports plaintext, `WZ_MD5_MOD` stored procedures, MD5 hex, and salted SHA-256 (`0x` binary literals chunked into two 32-char parameters to prevent Windows ODBC driver 32-byte buffer truncation).
- **CSRF Protection:** All state-changing forms validate cryptographic 256-bit tokens (`csrf_token()`, `csrf_validate()`) using constant-time comparison (`hash_equals()`).
- **AdminCP Authorization (`WebEngine\Backend\Security\AdminPolicy`):** Role-based access matrix enforcing per-module `GET`/`POST` permissions and irreversible-action confirmation flags (`ConfirmsIrreversibleActions`).

### 1.2 SQL Injection & Identifier Hardening
- All user inputs are bound via PDO prepared statements (`?` or named parameters).
- Dynamic schema identifiers (table names, column names from compatibility mappings) are validated against strict allowlist regular expressions (`\A[A-Za-z_][A-Za-z0-9_]{0,127}\z`) and bracket-quoted (`[Identifier]`) before query assembly.

### 1.3 Payment Webhook Authenticity & Idempotency
- **PayPal, MercadoPago, Tebex, Paymentwall, Xsolla:** Webhooks verify cryptographic signatures / provider callbacks before opening any database transaction.
- **Idempotency & Replay Protection:** Order and transaction IDs are locked and checked within the transaction; duplicate callbacks return safely without double-crediting coins or VIP days.
- **VIP Downgrade Protection:** Automated rewards and packages refuse to overwrite an active higher-tier VIP subscription with a lower tier.

---

## 2. Commercial Packaging & Exposure Inventory

When preparing a customer distribution ZIP or reviewing the repository for publication, observe the following classification of paths:

| Path / Pattern | Status in `.gitignore` | Versioned in Git? | Packaging / Publication Policy |
|---|---|---|---|
| `.env.example` | Tracked (`!.env.example`) | No (new file) | Safe to ship and publish; contains only placeholder keys. |
| `.env` / `.env.*` | Ignored | No | Never commit or ship; local environment only. |
| `includes/config/private/` | Ignored | No | Contains deployment-private keys/secrets; never commit or publish. |
| `includes/config/setup-backups/` | Ignored | No | Created during local installer runs; strip before customer packaging. |
| `includes/cache/*` & `includes/logs/*` | Ignored | No | Runtime state; customer builder scaffolds empty 0-byte cache/log slots. |
| `license/` | Ignored | No | Private owner licensing/signing toolchain; never distribute to customers or public repos. |
| `dev/` & `tests/` & `docs/` | Tracked in dev repo | Yes / Untracked | Developer verification suites and architecture docs; excluded from customer ZIP by `Manifest::isDocumentation()`. |
| `includes/config/*.json` | Tracked in dev repo | Yes | In the dev workspace, may reflect local test settings. Customer builds use sanitized defaults (`dev/defaults/`) verified by `Manifest::assertCleanConfigurations()`. |

---

## 3. Public Showcase vs. Commercial Distribution Strategy

Because the full commercial product includes proprietary licensing gates (`includes/commercial-license.php`, `WebEngine\Backend\Licensing\LicenseVerifier`) and commercial templates/assets:

1. **Commercial Customer Distribution:**
   - Use the private owner builder (`Builder::generate()`) which validates `Manifest::assertCleanConfigurations()`, scaffolds empty cache/log slots, verifies all 111 runtime files and 98 AdminCP assets, and outputs a signed, hostname-bound customer package with `README.md` and `LICENSE-WebEngine.txt`.
2. **Public Technical Portfolio / GitHub Showcase (If Authorized):**
   - Never weaken or stub `LicenseVerifier` to create a public demo.
   - A public technical showcase repository can publish:
     - `README.md` and `dev/docs/ARCHITECTURE-AND-PORTFOLIO.md`
     - The `Universal` multi-database discovery & capability engine (`includes/backend/src/Database/Universal/`)
     - `CommerceCore` domain/application contracts and isolated unit test suite (`includes/commerce-core/`, `tests/CommerceCore/`)
     - Preserving both `LICENSE-WebEngine.txt` (Lautaro Angelico, MIT) and the authorship attribution of **Gonzalo Ciocca (<gonzalo.ciocca@hotmail.com>)**.

