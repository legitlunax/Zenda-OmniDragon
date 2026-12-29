# Editable configuration

Existing `includes/config/*.json`, module XML, SMTP XML, PHP table mappings and timezone remain the authoritative paths used by Config Repository, legacy helpers and AdminCP. No new competing config directory is introduced. Database environment overrides continue to work. Source configuration is never modified during generation.

The builder copies only explicitly frozen clean defaults from private `commercial/defaults/`, plus reviewed table mapping PHP. It never copies installed JSON/XML, administrator mappings, setup keys/backups, sessions, cache, logs or the private Xsolla settings file. Defaults originate from the earlier sanitized example snapshot and are scrubbed/checked again. Credentials, cron keys and administrator mappings are empty; setup is uninstalled. Customer module/VIP/appearance/language settings remain editable after installation. Payment enablement must wait until customer credentials and provider deployment validation are complete.

Licensed product/edition/identity and public verification key are embedded into obfuscated code in the isolated copy, independent of editable website URLs. The signing key and build obfuscation key are never ordinary customer settings.

After deliberate source/default changes, the owner must review and refresh the manifest with `php C:\xampp\htdocs\license\private\commercial\src\owner.php manifest`. A changed source hash causes builds to fail until reviewed; no automatic fallback copies live settings.
