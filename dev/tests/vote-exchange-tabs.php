<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';
define('access', 'fixture');
define('__BASE_URL__', 'https://fixture.invalid/');
function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="isolated-fixture-token">'; }

$checks = 0;
function voteTabsCheck(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $checks++;
}
function voteTabsRender($selected = null, string $locale = 'en', bool $sharingEnabled = true, bool $discordEnabled = true): DOMXPath
{
    $_SESSION = ['language_display' => $locale];
    require dirname(__DIR__, 2) . '/templates/default/inc/commerce/helpers.php';
    if ($selected !== null) $voteTab = $selected;
    $shopMode = 'vote'; $shopTitle = 'Community Rewards'; $pointsName = 'Vote Coins'; $pointsBalance = 100;
    $myVipStatus = ['active' => false]; $myBalances = ['wcoinc' => 10, 'wcoinp' => 20, 'goblinpoint' => 30, 'ruud' => 40];
    $myCurrencyLabels = ['wcoinc' => 'WCoinC', 'wcoinp' => 'WCoinP', 'goblinpoint' => 'GoblinPoint', 'ruud' => 'Ruud'];
    $defaultDays = 30; $durationsList = [7, 30]; $maxMult = 1;
    $vips = [['code' => 'gold', 'name' => 'VIP Gold', 'level' => 3, 'base_days' => 30, 'base_cost' => 50, 'perks' => ['DailyVIP', 'BattlePass']]];
    $coins = []; $catalogGroups = ['vip' => $vips, 'coins' => $coins];
    $voteSites = [['id' => 0, 'title' => 'Ready vote site', 'points' => 2, 'cooldown_hours' => 24, 'cooldown_left' => 0],
        ['id' => 1, 'title' => 'Waiting vote site', 'points' => 3, 'cooldown_hours' => 24, 'cooldown_left' => 7200]];
    // The reward gateway carries the title of the site that earned each vote,
    // so a deleted voting site still leaves a readable row.
    $votesLog = [['vote_site' => 0, 'site_title' => 'Ready vote site', 'points' => 2, 'created_at' => '2026-10-03 10:00:00']];
    $redemptions = [['reward_name' => 'VIP Gold', 'points_spent' => 50, 'created_at' => '2026-10-03 10:01:00']];
    $voteShop = new class {
        public function findVoteSite(int $id): array { return ['title' => 'Ready vote site']; }
        public function pointsReference(): string { return 'legacy:points'; }
    };
    $shopClient = ['mode' => 'vote', 'balance' => $pointsBalance, 'pointsName' => $pointsName, 'copy' => $commerceCopy];
    $socialAwarded = 0;
    $discordView = ['enabled' => $discordEnabled, 'configured' => true, 'linked' => false, 'reward_points' => 50,
        'discord_username' => '', 'display_name' => '', 'profile_url' => '', 'linked_at' => 0, 'awarded_points' => 0];
    $socialView = ['enabled' => $sharingEnabled, 'points' => 2, 'posts' => [['campaign' => 'fixture', 'title' => 'Prepared community post',
        'platform' => 'reddit', 'name' => 'Reddit', 'icon' => 'fa-reddit-alien', 'caption' => 'Share <script>literal</script> & enjoy the realm.',
        'share_url' => 'https://www.reddit.com/submit?url=https%3A%2F%2Ffixture.invalid%2F', 'asset_url' => '', 'manual' => false,
        'cooldown_left' => 0, 'points' => 2]], 'history' => [['platform' => 'instagram', 'points' => 7, 'credit_name' => 'Vote Coins', 'claimed_at' => 1800000000],
        ['platform' => 'tiktok', 'points' => 9, 'credit_name' => 'Vote Coins', 'claimed_at' => 1800000001]]];
    ob_start(); require dirname(__DIR__, 2) . '/templates/default/inc/commerce/vote.php'; $html = ob_get_clean();
    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>');
    libxml_clear_errors(); libxml_use_internal_errors($previous);
    return new DOMXPath($document);
}

foreach (['voting', 'sharing', 'exchanging', 'discord'] as $selected) {
    $dom = voteTabsRender($selected);
    voteTabsCheck($dom->query('//*[@role="tablist"]/*[@role="tab"]')->length === 4, 'All four actions remain visible in the tab navigation: ' . $selected);
    voteTabsCheck($dom->query('//*[@role="tab" and @aria-selected="true"]')->length === 1 &&
        $dom->query('//*[@role="tab" and @aria-selected="true" and @data-vote-tab="' . $selected . '"]')->length === 1,
        'The server marks only the requested tab selected: ' . $selected);
    voteTabsCheck($dom->query('//*[@role="tabpanel" and not(@hidden)]')->length === 1 &&
        $dom->query('//*[@role="tabpanel" and @data-vote-panel="' . $selected . '" and not(@hidden)]')->length === 1,
        'Only the requested panel is displayed before JavaScript runs: ' . $selected);
    foreach ($dom->query('//*[@role="tab"]') as $tab) {
        $panel = $dom->query('//*[@role="tabpanel" and @id="' . $tab->getAttribute('aria-controls') . '"]')->item(0);
        voteTabsCheck($panel !== null && $panel->getAttribute('aria-labelledby') === $tab->getAttribute('id'), 'Tab and panel have paired accessible references.');
        voteTabsCheck(strpos($tab->getAttribute('href'), '?tab=' . $tab->getAttribute('data-vote-tab')) !== false,
            'Each tab works as a server navigation link when JavaScript is unavailable.');
    }
    voteTabsCheck($dom->query('//*[@data-vote-panel="voting"]//form[.//button[@name="submit_vote"]]')->length === 1,
        'The ready voting action stays within the voting panel.');
    voteTabsCheck($dom->query('//*[@data-vote-panel="sharing"]//form[.//button[@name="submit_social"] and .//input[@name="platform" and @value="reddit"]]')->length === 1,
        'The prepared Reddit claim stays within the sharing panel.');
    voteTabsCheck($dom->query('//*[@data-vote-panel="exchanging"]//form[.//button[@name="submit_redeem"] and .//input[@name="product" and @value="gold"] and .//input[@name="vip_days"] and .//input[@name="quantity"]]')->length === 1,
        'Exchange submission retains its product and amount fields within the exchange panel.');
    voteTabsCheck($dom->query('//form[not(.//input[@name="csrf_token"])]')->length === 0, 'Moving actions into panels preserves every protected form token.');
    voteTabsCheck($dom->query('//*[@data-vote-panel="discord"]//form[.//button[@name="submit_discord_link"] and .//input[@name="confirm_permanent" and @required]]')->length === 1,
        'The configured Discord link action stays inside its own panel with required permanent consent.');
    voteTabsCheck($dom->query('//*[@data-vote-panel="voting"]//details[.//td[contains(text(),"Ready vote site")]]')->length === 1 &&
        $dom->query('//*[@data-vote-panel="exchanging"]//details[.//td[contains(text(),"VIP Gold")]]')->length === 1,
        'Vote and exchange histories remain in their corresponding panels.');
    $ids = []; foreach ($dom->query('//*[@id]') as $node) $ids[] = $node->getAttribute('id');
    voteTabsCheck(count($ids) === count(array_unique($ids)), 'The combined page has no duplicate control or panel IDs.');
    voteTabsCheck($dom->query('//script')->length === 0 && strpos($dom->query('//textarea')->item(0)->textContent, '<script>literal</script>') !== false,
        'Prepared captions remain escaped literal text when sharing is embedded in a tab.');
    voteTabsCheck($dom->query('//*[@data-vote-panel="sharing"]//tr[td[contains(text(),"+7 Vote Coins")]]')->length === 1 &&
        $dom->query('//*[@data-vote-panel="sharing"]//tr[td[contains(text(),"+9 Vote Coins")]]')->length === 1,
        'Retired platform history retains its original reward amounts in the sharing panel.');
}
foreach ([null, 'unknown', ['sharing'], '<script>bad</script>'] as $invalid) {
    $dom = voteTabsRender($invalid);
    voteTabsCheck($dom->query('//*[@role="tabpanel" and @data-vote-panel="voting" and not(@hidden)]')->length === 1,
        'Missing or invalid selection falls back to voting safely.');
}
foreach (['en' => ['Voting', 'Sharing', 'Exchanging', 'Discord'], 'es' => ['Votar', 'Compartir', 'Canjear', 'Discord'], 'pt' => ['Votar', 'Compartilhar', 'Trocar', 'Discord']] as $locale => $labels) {
    $dom = voteTabsRender('sharing', $locale); $actual = [];
    foreach ($dom->query('//*[@role="tab"]/span') as $label) $actual[] = $label->textContent;
    voteTabsCheck($actual === $labels, 'Action navigation is translated for ' . $locale . '.');
}
foreach ([[false, true], [true, false], [false, false]] as $enabled) {
    foreach (['voting', 'sharing', 'exchanging', 'discord'] as $requested) {
        $dom = voteTabsRender($requested, 'en', $enabled[0], $enabled[1]);
        foreach (['sharing' => $enabled[0], 'discord' => $enabled[1]] as $key => $visible) {
            voteTabsCheck($dom->query('//*[@data-vote-tab="' . $key . '"]')->length === ($visible ? 1 : 0) &&
                $dom->query('//*[@data-vote-panel="' . $key . '"]')->length === ($visible ? 1 : 0),
                'Disabled features omit both their navigation and panel: ' . $key);
        }
        $expected = (($requested === 'sharing' && !$enabled[0]) || ($requested === 'discord' && !$enabled[1])) ? 'voting' : $requested;
        voteTabsCheck($dom->query('//*[@role="tab" and @aria-selected="true" and @data-vote-tab="' . $expected . '"]')->length === 1 &&
            $dom->query('//*[@role="tabpanel" and not(@hidden)]')->length === 1 &&
            $dom->query('//*[@data-vote-panel="' . $expected . '" and not(@hidden)]')->length === 1,
            'Direct links to disabled features fall back to Voting; enabled selections remain available.');
        voteTabsCheck($dom->query('//*[@data-vote-panel="voting"]//button[@name="submit_vote"]')->length === 1 &&
            $dom->query('//*[@data-vote-panel="exchanging"]//button[@name="submit_redeem"]')->length === 1,
            'Voting and exchanging remain available when optional features are disabled.');
    }
}
echo "PASS: $checks Community Rewards panel rendering checks. Synthetic account state; no claims, votes or purchases.\n";
