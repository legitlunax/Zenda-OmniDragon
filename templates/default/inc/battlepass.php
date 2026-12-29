<?php
/**
 * Battle Pass Template View - Altar of Ascension (Omniversal SDK Module)
 * OmniDragon CMS
 */
if (!defined('access')) exit;

/**
 * The battle pass phrases.
 *
 * The page speaks the language of the reader: the catalog owns every string
 * it shows, and the English catalog is the fallback for a language that has
 * not been translated yet.
 */
$battlePassPhrases = \WebEngine\Backend\Localization\Catalog::runtime()->group('battlepass');
$bpT = static function (string $key, array $replace = []) use ($battlePassPhrases): string {
    $text = (string)($battlePassPhrases[$key] ?? $key);
    return $replace === [] ? $text : str_replace(array_keys($replace), array_values($replace), $text);
};

$logoUrl = __PATH_TEMPLATE_IMG__ . 'battlepass/battlepass.webp';
$initialCharactersJson = !empty($battlePassBootstrapCharacters)
    ? json_encode($battlePassBootstrapCharacters, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
    : 'null';

$bpPayload = isset($battlePassBootstrapPayload) && is_array($battlePassBootstrapPayload)
    ? $battlePassBootstrapPayload
    : [
        'isAuthenticated' => false,
        'account' => '',
        'liveBackend' => false,
        'ajaxEndpoint' => '?page=battlepass&ajax=1',
        'config' => null,
        'player' => null,
        'characters' => $battlePassBootstrapCharacters ?? [],
    ];
// The interface reads the same phrases the page shows, so a language reaches
// both without two translations of one sentence.
$bpPayload['phrases'] = $battlePassPhrases;

$bpConfig = is_array($bpPayload['config'] ?? null) ? $bpPayload['config'] : [];
$seasonName = (string)($bpConfig['season_name'] ?? 'Season 01 · Altar of Ascension');
$seasonId = strtoupper((string)($bpConfig['season_id'] ?? 'S01'));
$maxTiers = (int)($bpConfig['max_tiers'] ?? 40);
$xpPerTier = (int)($bpConfig['xp_per_tier'] ?? 1000);
$isLiveBackend = !empty($bpPayload['liveBackend']);
$daysRemaining = (int)($bpConfig['days_remaining'] ?? 42);
$bpBootstrapJson = json_encode($bpPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
?>
<div class="muex-battlepass" id="battlepassApp" data-crest="<?php echo htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8'); ?>" data-live="<?php echo $isLiveBackend ? '1' : '0'; ?>">
    <!-- Quick Anchor Subnav -->
    <nav class="bp-subnav" aria-label="<?php echo htmlspecialchars($bpT('navLabel'), ENT_QUOTES, 'UTF-8'); ?>">
        <a href="#bp-overview" class="bp-nav-link active" data-anchor="overview"><i class="fa-solid fa-compass"></i><span><?php echo htmlspecialchars($bpT('navOverview'), ENT_QUOTES, 'UTF-8'); ?></span></a>
        <a href="#bp-rewards" class="bp-nav-link" data-anchor="rewards"><i class="fa-solid fa-gift"></i><span><?php echo htmlspecialchars($bpT('navRewards'), ENT_QUOTES, 'UTF-8'); ?> <b class="bp-badge"><?php echo $maxTiers; ?></b></span></a>
        <a href="#bp-altar" class="bp-nav-link" data-anchor="altar"><i class="fa-solid fa-fire-flame-curved"></i><span><?php echo htmlspecialchars($bpT('navAltar'), ENT_QUOTES, 'UTF-8'); ?></span></a>
        <a href="#bp-history" class="bp-nav-link" data-anchor="history"><i class="fa-solid fa-scroll"></i><span><?php echo htmlspecialchars($bpT('navHistory'), ENT_QUOTES, 'UTF-8'); ?></span></a>
        <a href="#bp-rules" class="bp-nav-link" data-anchor="rules"><i class="fa-solid fa-scale-balanced"></i><span><?php echo htmlspecialchars($bpT('navRules'), ENT_QUOTES, 'UTF-8'); ?></span></a>
    </nav>

    <!-- Hero Section -->
    <section id="bp-overview" class="bp-hero">
        <div class="bp-hero-noise"></div>
        <div class="bp-hero-diagonal"></div>
        <div class="bp-hero-copy">
            <div class="bp-eyebrow">
                <span class="bp-eyebrow-line"></span> <span id="bpSeasonEyebrow"><?php echo htmlspecialchars(strtoupper($seasonName), ENT_QUOTES, 'UTF-8'); ?></span> <span class="bp-diamond">◆</span> <?php echo htmlspecialchars($bpT('heroEyebrow'), ENT_QUOTES, 'UTF-8'); ?>
            </div>
            <h1 class="bp-title"><?php echo htmlspecialchars($bpT('heroTitleFirst'), ENT_QUOTES, 'UTF-8'); ?><em><?php echo htmlspecialchars($bpT('heroTitleSecond'), ENT_QUOTES, 'UTF-8'); ?></em></h1>
            <p class="bp-subtitle"><?php echo htmlspecialchars($bpT('heroSubtitle', ['{tiers}' => (string)$maxTiers]), ENT_QUOTES, 'UTF-8'); ?></p>
            <div class="bp-hero-footer">
                <div class="bp-hero-actions">
                    <a href="#bp-altar" class="bp-btn bp-btn-gold"><i class="fa-solid fa-fire"></i> <?php echo htmlspecialchars($bpT('heroSacrifice'), ENT_QUOTES, 'UTF-8'); ?></a>
                    <a href="#bp-rewards" class="bp-btn bp-btn-outline"><i class="fa-solid fa-gift"></i> <?php echo htmlspecialchars($bpT('heroRewards'), ENT_QUOTES, 'UTF-8'); ?></a>
                </div>
                <div class="bp-hero-meta">
                    <span id="bpSeasonCodeBadge"><i class="fa-regular fa-calendar-check"></i> <?php echo htmlspecialchars($seasonId, ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="bp-meta-divider"></span>
                    <span id="daysRemaining"><i class="fa-regular fa-clock"></i> <?php echo htmlspecialchars($bpT('heroDays', ['{days}' => (string)$daysRemaining]), ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            </div>
        </div>
        <div class="bp-hero-art">
            <div class="bp-hero-orbit bp-orbit-1"></div>
            <div class="bp-hero-orbit bp-orbit-2"></div>
            <img src="<?php echo htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Battle Pass emblem">
        </div>
        <div class="bp-corner bp-corner-tl"></div>
        <div class="bp-corner bp-corner-br"></div>
    </section>

    <!-- Stat Grid -->
    <section class="bp-stat-grid" aria-label="<?php echo htmlspecialchars($bpT('progressTitle'), ENT_QUOTES, 'UTF-8'); ?>">
        <article class="bp-card bp-card-level">
            <div class="bp-card-heading">
                <span><i class="fa-solid fa-award"></i> <?php echo htmlspecialchars($bpT('progressTitle'), ENT_QUOTES, 'UTF-8'); ?></span>
                <span class="bp-tag bp-tag-soft" id="bpAccountRankTag"><?php echo htmlspecialchars($bpT('progressRank'), ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
            <div class="bp-level-info">
                <div>
                    <small><?php echo htmlspecialchars($bpT('progressCurrentLevel'), ENT_QUOTES, 'UTF-8'); ?></small>
                    <strong id="levelValue">13<span> / <?php echo $maxTiers; ?></span></strong>
                </div>
                <div class="bp-medallion">
                    <span id="levelMedallion">13</span>
                </div>
            </div>
            <div class="bp-bar-wrapper">
                <div class="bp-bar-track">
                    <div id="xpBar" class="bp-bar-fill"></div>
                </div>
                <div class="bp-bar-captions">
                    <span id="xpLabel">750 / <?php echo number_format($xpPerTier, 0, ',', '.'); ?> <?php echo htmlspecialchars($bpT('progressXp'), ENT_QUOTES, 'UTF-8'); ?></span>
                    <span><?php echo htmlspecialchars($bpT('progressNextLevel'), ENT_QUOTES, 'UTF-8'); ?> <b id="nextLevel">14</b></span>
                </div>
            </div>
        </article>

        <article class="bp-card bp-card-track">
            <div class="bp-card-heading">
                <span><i class="fa-solid fa-crown"></i> <?php echo htmlspecialchars($bpT('trackTitle'), ENT_QUOTES, 'UTF-8'); ?></span>
                <span class="bp-tag bp-tag-free" id="accountTrackTag"><?php echo htmlspecialchars($bpT('trackFree'), ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
            <div class="bp-track-block">
                <div class="bp-track-icon">
                    <i class="fa-solid fa-shield-halved"></i>
                </div>
                <div>
                    <strong id="trackName"><?php echo htmlspecialchars($bpT('trackName'), ENT_QUOTES, 'UTF-8'); ?></strong>
                    <p id="trackDescription"><?php echo htmlspecialchars($bpT('trackDescription'), ENT_QUOTES, 'UTF-8'); ?></p>
                    <small id="unlockRuleBadge" class="bp-unlock-rule-badge"></small>
                </div>
            </div>
            <button type="button" id="upgradeButton" class="bp-text-action">
                <?php echo htmlspecialchars($bpT('trackUnlock'), ENT_QUOTES, 'UTF-8'); ?> <i class="fa-solid fa-arrow-right"></i>
            </button>
        </article>

        <article class="bp-card bp-card-rewards">
            <div class="bp-card-heading">
                <span><i class="fa-solid fa-box-open"></i> <?php echo htmlspecialchars($bpT('rewardsTitle'), ENT_QUOTES, 'UTF-8'); ?></span>
                <span class="bp-tag bp-tag-highlight"><?php echo htmlspecialchars($bpT('rewardsVaultDelivery'), ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
            <div class="bp-reward-summary">
                <strong id="claimableCount">0</strong>
                <span><?php echo htmlspecialchars($bpT('rewardsClaimable'), ENT_QUOTES, 'UTF-8'); ?></span>
                <div class="bp-rewards-glyph">
                    <i class="fa-solid fa-treasure-chest"></i>
                </div>
            </div>
            <div class="bp-vault-bar">
                <label for="bpVaultSelect" class="bp-vault-label"><i class="fa-solid fa-vault"></i> <?php echo htmlspecialchars($bpT('rewardsDestination'), ENT_QUOTES, 'UTF-8'); ?></label>
                <select id="bpVaultSelect" class="bp-vault-select" aria-label="<?php echo htmlspecialchars($bpT('rewardsDestination'), ENT_QUOTES, 'UTF-8'); ?>">
                    <option value="0"><?php echo htmlspecialchars($bpT('rewardsVaultMain'), ENT_QUOTES, 'UTF-8'); ?></option>
                </select>
            </div>
            <button type="button" id="claimAllButton" class="bp-text-action">
                <?php echo htmlspecialchars($bpT('rewardsClaimAll'), ENT_QUOTES, 'UTF-8'); ?> <i class="fa-solid fa-arrow-right"></i>
            </button>
        </article>
    </section>

    <!-- Rewards Section -->
    <section class="bp-section bp-rewards-section" id="bp-rewards">
        <div class="bp-section-heading">
            <div>
                <span class="bp-kicker"><?php echo htmlspecialchars($bpT('rewardsKicker'), ENT_QUOTES, 'UTF-8'); ?></span>
                <h2><?php echo htmlspecialchars($bpT('rewardsHeading'), ENT_QUOTES, 'UTF-8'); ?></h2>
                <p><?php echo htmlspecialchars($bpT('rewardsDescription'), ENT_QUOTES, 'UTF-8'); ?></p>
            </div>
            <div class="bp-section-actions">
                <div class="bp-segmented" id="rewardFilter" role="group" aria-label="<?php echo htmlspecialchars($bpT('rewardsFilterLabel'), ENT_QUOTES, 'UTF-8'); ?>">
                    <button type="button" class="selected" data-filter="all"><?php echo htmlspecialchars($bpT('rewardsFilterAll'), ENT_QUOTES, 'UTF-8'); ?></button>
                    <button type="button" data-filter="free"><?php echo htmlspecialchars($bpT('rewardsFilterFree'), ENT_QUOTES, 'UTF-8'); ?></button>
                    <button type="button" data-filter="premium"><?php echo htmlspecialchars($bpT('rewardsFilterElite'), ENT_QUOTES, 'UTF-8'); ?></button>
                </div>
                <div class="bp-rail-arrows">
                    <button type="button" id="railPrev" class="bp-icon-button" aria-label="<?php echo htmlspecialchars($bpT('rewardsPrevious'), ENT_QUOTES, 'UTF-8'); ?>"><i class="fa-solid fa-chevron-left"></i></button>
                    <button type="button" id="railNext" class="bp-icon-button" aria-label="<?php echo htmlspecialchars($bpT('rewardsNext'), ENT_QUOTES, 'UTF-8'); ?>"><i class="fa-solid fa-chevron-right"></i></button>
                </div>
            </div>
        </div>

        <div class="bp-rail-shell">
            <div class="bp-rail-titles">
                <span><i class="bp-dot bp-dot-gold"></i> <?php echo htmlspecialchars($bpT('rewardsEliteTrack'), ENT_QUOTES, 'UTF-8'); ?></span>
                <span><i class="bp-dot bp-dot-blue"></i> <?php echo htmlspecialchars($bpT('rewardsFreeTrack'), ENT_QUOTES, 'UTF-8'); ?></span>
                <span class="bp-rail-hint"><?php echo htmlspecialchars($bpT('rewardsHint'), ENT_QUOTES, 'UTF-8'); ?> <i class="fa-solid fa-wand-magic-sparkles"></i></span>
            </div>
            <div id="rewardRail" class="bp-reward-rail" tabindex="0" aria-label="<?php echo htmlspecialchars($bpT('rewardsTooltip'), ENT_QUOTES, 'UTF-8'); ?>"></div>
        </div>
        <div class="bp-rail-footer">
            <span><i class="fa-solid fa-lock"></i> <span id="bpEliteNote"><?php echo htmlspecialchars($bpT('ruleEliteText'), ENT_QUOTES, 'UTF-8'); ?></span></span>
            <button type="button" class="bp-link-quiet" id="jumpToCurrent"><?php echo htmlspecialchars($bpT('rewardsJump'), ENT_QUOTES, 'UTF-8'); ?> <i class="fa-solid fa-arrow-right"></i></button>
        </div>
    </section>

    <!-- Sacrifice Altar Section -->
    <section class="bp-section bp-sacrifice-section" id="bp-altar">
        <div class="bp-section-heading">
            <div>
                <span class="bp-kicker"><?php echo htmlspecialchars($bpT('altarKicker'), ENT_QUOTES, 'UTF-8'); ?></span>
                <h2><?php echo htmlspecialchars($bpT('altarTitle'), ENT_QUOTES, 'UTF-8'); ?></h2>
                <p><?php echo htmlspecialchars($bpT('altarDescription'), ENT_QUOTES, 'UTF-8'); ?></p>
            </div>
            <span class="bp-warning-pill"><?php echo htmlspecialchars($bpT('altarWarning'), ENT_QUOTES, 'UTF-8'); ?></span>
        </div>

        <div class="bp-altar-layout">
            <div class="bp-altar-workspace">
                <div class="bp-altar-head">
                    <div>
                        <span class="bp-mini-eyebrow"><?php echo htmlspecialchars($bpT('altarCharacter'), ENT_QUOTES, 'UTF-8'); ?></span>
                        <select id="sacrificeCharacter" class="bp-select" aria-label="<?php echo htmlspecialchars($bpT('altarCharacter'), ENT_QUOTES, 'UTF-8'); ?>"></select>
                    </div>
                    <div class="bp-altar-seal">✧</div>
                </div>

                <div class="bp-source-label"><?php echo htmlspecialchars($bpT('altarSources'), ENT_QUOTES, 'UTF-8'); ?></div>
                <div id="sacrificeSources" class="bp-sources-grid" role="group" aria-label="<?php echo htmlspecialchars($bpT('altarSources'), ENT_QUOTES, 'UTF-8'); ?>"></div>

                <div class="bp-calculator">
                    <div class="bp-calc-header">
                        <span><?php echo htmlspecialchars($bpT('altarOffering'), ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="bp-calc-note"><?php echo htmlspecialchars($bpT('altarConversion'), ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <div class="bp-calc-grid">
                        <div class="bp-qty-zone">
                            <label for="sacrificeQuantity"><?php echo htmlspecialchars($bpT('altarQuantity'), ENT_QUOTES, 'UTF-8'); ?></label>
                            <div class="bp-qty-control">
                                <button type="button" id="qtyMinus" aria-label="<?php echo htmlspecialchars($bpT('altarRemove'), ENT_QUOTES, 'UTF-8'); ?>">−</button>
                                <input type="number" id="sacrificeQuantity" min="1" max="20" step="1" value="4" inputmode="numeric">
                                <button type="button" id="qtyPlus" aria-label="<?php echo htmlspecialchars($bpT('altarAdd'), ENT_QUOTES, 'UTF-8'); ?>">+</button>
                            </div>
                            <span id="quantityHint" class="bp-calc-caption"><?php echo htmlspecialchars($bpT('altarMax'), ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <div class="bp-exchange-icon">⇄</div>
                        <div class="bp-yield-zone">
                            <span><?php echo htmlspecialchars($bpT('altarYield'), ENT_QUOTES, 'UTF-8'); ?></span>
                            <strong id="yieldPreview">+1.000 <small><?php echo htmlspecialchars($bpT('progressXp'), ENT_QUOTES, 'UTF-8'); ?></small></strong>
                            <span id="ratePreview" class="bp-calc-caption">4 Resets × 250 BP XP</span>
                        </div>
                    </div>

                    <div id="sacrificeSummary" class="bp-summary-row" aria-live="polite"></div>
                    <button type="button" class="bp-btn bp-btn-gold bp-submit-btn" id="sacrificeButton">
                        <?php echo htmlspecialchars($bpT('altarReview'), ENT_QUOTES, 'UTF-8'); ?> <i class="fa-solid fa-arrow-right"></i>
                    </button>
                    <p id="sacrificeError" class="bp-error-msg" role="status"></p>
                </div>
            </div>

            <aside class="bp-altar-aside">
                <div class="bp-altar-portrait">
                    <div class="bp-halo"></div>
                    <img src="<?php echo htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Battle Pass emblem">
                </div>
                <div class="bp-aside-kicker"><?php echo htmlspecialchars($bpT('altarResonance'), ENT_QUOTES, 'UTF-8'); ?></div>
                <h3><span id="bpAltarTransform"><?php echo htmlspecialchars($bpT('altarTransform'), ENT_QUOTES, 'UTF-8'); ?></span></h3>
                <p><?php echo htmlspecialchars($bpT('altarDescription'), ENT_QUOTES, 'UTF-8'); ?></p>
                <div class="bp-aside-stats">
                    <div>
                        <span><?php echo htmlspecialchars($bpT('altarLevelAfter'), ENT_QUOTES, 'UTF-8'); ?></span>
                        <strong id="projectedLevel">14 / <?php echo $maxTiers; ?></strong>
                    </div>
                    <div>
                        <span><?php echo htmlspecialchars($bpT('altarXpRemaining', ['{tiers}' => (string)$maxTiers]), ENT_QUOTES, 'UTF-8'); ?></span>
                        <strong id="remainingToMax">25.250</strong>
                    </div>
                </div>
                <div class="bp-aside-note">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    <span id="bpPersistenceBanner"><?php echo htmlspecialchars($isLiveBackend?$bpT('altarLiveNotice'):$bpT('altarPreviewNotice'), ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            </aside>
        </div>
    </section>

    <!-- Sacrifice History Section -->
    <section class="bp-section bp-history-section" id="bp-history">
        <div class="bp-section-heading">
            <div>
                <span class="bp-kicker"><?php echo htmlspecialchars($bpT('historyKicker'), ENT_QUOTES, 'UTF-8'); ?></span>
                <h2><?php echo htmlspecialchars($bpT('historyTitle'), ENT_QUOTES, 'UTF-8'); ?></h2>
                <p><?php echo htmlspecialchars($bpT('historyDescription'), ENT_QUOTES, 'UTF-8'); ?></p>
            </div>
            <span class="bp-history-mark" id="bpHistoryModeBadge"><i class="fa-solid fa-database"></i> <?php echo htmlspecialchars($isLiveBackend?$bpT('historySynced'):$bpT('historySimulator'), ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
        <div class="bp-history-wrap">
            <table class="bp-table">
                <thead>
                    <tr>
                        <th><?php echo htmlspecialchars($bpT('historyDate'), ENT_QUOTES, 'UTF-8'); ?></th>
                        <th><?php echo htmlspecialchars($bpT('historyCharacter'), ENT_QUOTES, 'UTF-8'); ?></th>
                        <th><?php echo htmlspecialchars($bpT('historyDetail'), ENT_QUOTES, 'UTF-8'); ?></th>
                        <th><?php echo htmlspecialchars($bpT('historyReward'), ENT_QUOTES, 'UTF-8'); ?></th>
                        <th><?php echo htmlspecialchars($bpT('historyState'), ENT_QUOTES, 'UTF-8'); ?></th>
                    </tr>
                </thead>
                <tbody id="sacrificeHistory"></tbody>
            </table>
        </div>
    </section>

    <!-- Rules Section -->
    <section class="bp-section bp-rules-section" id="bp-rules">
        <div class="bp-section-heading">
            <div>
                <span class="bp-kicker"><?php echo htmlspecialchars($bpT('rulesKicker'), ENT_QUOTES, 'UTF-8'); ?></span>
                <h2><?php echo htmlspecialchars($bpT('rulesTitle'), ENT_QUOTES, 'UTF-8'); ?></h2>
            </div>
        </div>
        <div class="bp-rules-grid">
            <div class="bp-rule-card">
                <i class="fa-solid fa-fire-burner"></i>
                <strong><?php echo htmlspecialchars($bpT('ruleSacrifices'), ENT_QUOTES, 'UTF-8'); ?></strong>
                <p><?php echo htmlspecialchars($bpT('ruleSacrificesText'), ENT_QUOTES, 'UTF-8'); ?></p>
            </div>
            <div class="bp-rule-card">
                <i class="fa-solid fa-crown"></i>
                <strong><?php echo htmlspecialchars($bpT('ruleElite'), ENT_QUOTES, 'UTF-8'); ?></strong>
                <p><?php echo htmlspecialchars($bpT('ruleEliteText'), ENT_QUOTES, 'UTF-8'); ?></p>
            </div>
            <div class="bp-rule-card">
                <i class="fa-solid fa-boxes-stacked"></i>
                <strong><?php echo htmlspecialchars($bpT('ruleDelivery'), ENT_QUOTES, 'UTF-8'); ?></strong>
                <p><?php echo htmlspecialchars($bpT('ruleDeliveryText'), ENT_QUOTES, 'UTF-8'); ?></p>
            </div>
            <div class="bp-rule-card">
                <i class="fa-solid fa-shield-halved"></i>
                <strong><?php echo htmlspecialchars($bpT('ruleOffline'), ENT_QUOTES, 'UTF-8'); ?></strong>
                <p><?php echo htmlspecialchars($bpT('ruleOfflineText'), ENT_QUOTES, 'UTF-8'); ?></p>
            </div>
        </div>
    </section>

    <!-- Footer Controls -->
    <footer class="bp-footer">
        <span><?php echo htmlspecialchars($bpT('footerModule'), ENT_QUOTES, 'UTF-8'); ?></span>
        <span id="bpFooterModeText"><?php echo htmlspecialchars($isLiveBackend?$bpT('footerEngine'):$bpT('footerSimulator'), ENT_QUOTES, 'UTF-8'); ?></span>
        <button type="button" id="resetDemo" class="bp-link-quiet" <?php echo $isLiveBackend ? 'style="display:none;"' : ''; ?>>
            <i class="fa-solid fa-rotate-left"></i> <?php echo htmlspecialchars($bpT('footerReset'), ENT_QUOTES, 'UTF-8'); ?>
        </button>
    </footer>
</div>

<!-- Modal, Floating Tooltip Portal & Toast Containers -->
<div id="modalRoot"></div>
<div id="bpItemTooltipPortal" class="bp-tooltip-portal" aria-hidden="true"></div>
<div id="toastRoot" class="bp-toast-root" aria-live="polite"></div>

<!-- Initial Bootstrap Data -->
<script id="battlepassBootstrapData" type="application/json"><?php echo $bpBootstrapJson; ?></script>
<script>
window.BP_BOOTSTRAP_CHARACTERS = <?php echo $initialCharactersJson; ?>;
</script>
<?php /* The page asset loader owns battlepass.js. Loading it here as well
        gave the page two copies of the interface, so one click reached the
        listener twice and every reward was claimed twice. */ ?>
