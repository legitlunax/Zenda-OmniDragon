<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Sole SDK contract owned by the OmniDragon platform. Historical names only alias it. */
interface OmniversalSdkInterface
{
    public function data(): \WebEngine\Backend\Database\Universal\UniversalDataAccessInterface;
    public function connectionHistory(): \WebEngine\Backend\Database\Universal\ConnectionHistoryReaderInterface;
    public function gameData(): \WebEngine\Backend\Database\Universal\GameDataInterface;
    public function worldData(): \WebEngine\Backend\Database\Universal\WorldDataInterface;
    public function commands(): \WebEngine\Backend\Database\Universal\CommandGatewayInterface;
    public function tasks(): \WebEngine\Backend\Database\Universal\TaskGatewayInterface;
    /** Composition metadata only, never live readiness or authorization evidence. */
    public function architecture(): array;
    /** Registered backend module family, not a site-wide readiness certificate. */
    public function family(): array;
    /** Internal policy operations, not an authorization bypass for external callers. */
    public function apiPolicy(): ApiPolicyInterface;
    /** Private operational reads; consumers must authorize before resolving. */
    public function overviewCounts(): OverviewCountsInterface;
    public function overviewDirectory(): OverviewDirectoryInterface;
    /**
     * Game container reads and writes: character inventory, character
     * equipment, account warehouse and extended warehouse. One vocabulary for
     * every consumer, so the editor and the player pages cannot disagree about
     * what a container is.
     */
    public function playerStorage(): PlayerStorageInterface;
    /** Private player directory; consumers must apply their own channel/role authorization. */
    public function playerDirectory(): PlayerDirectoryInterface;
    /** Account bans and IP blocks; SDK availability does not grant moderation permission. */
    public function playerModeration(): PlayerModerationInterface;
    /** Configured add/subtract operations; SDK availability grants no balance permission. */
    public function playerCurrencyAdjustment(): PlayerCurrencyAdjustmentInterface;
    /** Schema-aware player edits; consumers retain channel/role and exact-target checks. */
    public function playerEditor(): PlayerEditorInterface;
    /** Owner-gated visual reads of one account; never a write contract. */
    public function playerVisual(): PlayerVisualInterface;
    /** Private currency configuration/history reader; no implied administrative permission. */
    public function playerCurrencyDirectory(): PlayerCurrencyDirectoryInterface;
    /** Currency mapping persistence; SDK availability grants no configuration permission. */
    public function currencyDefinitions(): CurrencyDefinitionsInterface;
    /** Private schema discovery; channel permissions remain the caller's responsibility. */
    public function schemaCatalog(): SchemaCatalogInterface;
    /** Shared VIP mapping configuration; consumers retain role/CSRF/audit responsibilities. */
    public function vipSettings(): VipSettingsInterface;
    /** News publishing configuration operations; single write owner with revision locking. */
    public function newsSettings(): NewsSettingsInterface;
    /** Download library configuration operations; single write owner with revision locking. */
    public function downloadSettings(): DownloadSettingsInterface;
    /** Rankings publishing configuration operations; single write owner with revision locking. */
    public function rankingSettings(): RankingSettingsInterface;
    /** Email delivery configuration operations; single write owner with revision locking. */
    public function emailSettings(): EmailSettingsInterface;
    /** General website configuration operations; single write owner with revision locking. */
    public function websiteSettings(): WebsiteSettingsInterface;
    /** Account registration, login, recovery and state; the account mechanism keeps every rule. */
    public function accounts(): AccountsInterface;
    /** Character services, panel, class change and market; the character mechanism keeps every rule. */
    public function characters(): CharactersInterface;
    /** The shared economy: currencies, wallet, prices and entitlements. */
    public function commerce(): CommerceInterface;
    /** Item commerce execution: webshop, item market, workshop and shared item/catalog mechanisms. */
    public function itemCommerce(): ItemCommerceInterface;
    /** Event schedule, event state and the saved configuration. */
    public function events(): EventsInterface;
    /** Guild creation, membership and guild language; the guild mechanism keeps every rule. */
    public function guilds(): GuildsInterface;
    /** Lottery draws, eligibility, prizes and claims; the lottery mechanism keeps every rule. */
    public function lottery(): LotteryInterface;
    /** Campaign posts and sharing rewards; the social mechanism keeps every rule. */
    public function socialSharing(): SocialSharingInterface;
    /** Discord account linking; the Discord mechanism keeps every rule. */
    public function discord(): DiscordInterface;
    /** Support tickets; the ticket authority owns activation, quotas and reply rules. */
    public function support(): SupportInterface;
    /** The castle siege event; the service owns identity proof, the window and the reward transaction. */
    public function castleSiege(): CastleSiegeInterface;
    /** Payments, orders and refunds; the shop owns the price ladder, the delivery transaction and the refund policy. */
    public function payments(): PaymentsInterface;
    /** The public site surfaces: content, branding, navigation and the home rankings. */
    public function publicSite(): PublicSiteInterface;
    /** Server profiles, drafts, activation and the published authority. */
    public function serverModes(): ServerModesInterface;
    /** The rankings definitions, entries and visibility. */
    public function rankings(): RankingsInterface;
}
