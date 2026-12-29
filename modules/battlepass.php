<?php
/**
 * BattlePass Module Controller — Altar of Ascension
 * OmniDragon CMS (Omniversal SDK Integrated)
 */
if (!defined('access') or !access) die();

use WebEngine\Backend\Commerce\Application\BattlePassApplication;
use WebEngine\Backend\Commerce\Contracts\BattlePassApplicationInterface;

$pageTitle = 'Battle Pass';

/**
 * The published name of a character class.
 *
 * The class vocabulary owns the name of a class code, so a character never
 * appears with a neutral numeric placeholder.
 */
$battlePassClassName = static function (int $code): string {
    $content = function_exists('custom') ? custom('character_class') : [];
    $name = \WebEngine\Backend\Game\CharacterClasses::name($code, is_array($content) ? $content : []);
    return $name !== '' && $name !== 'Unknown' ? $name : 'Aventurero';
};

/**
 * Resolve the BattlePass application coordinator from the Omniversal SDK container,
 * falling back to a standalone instance when the database is offline.
 */
$resolveBattlePassApp = static function (): BattlePassApplicationInterface {
    if (function_exists('backend')) {
        try {
            $app = backend()->services()->get('commerce.battlepass-application');
            if ($app instanceof BattlePassApplicationInterface) {
                return $app;
            }
        } catch (\Throwable $e) {
            // Fall through to standalone coordinator
        }
    }
    return new BattlePassApplication(null, defined('__ROOT_DIR__') ? (string)__ROOT_DIR__ : null);
};

$isAuthenticated = function_exists('isLoggedIn') && isLoggedIn() && !empty($_SESSION['username']);

// The pass is an account screen. A guest sees the public introduction and
// never reaches a service, an account read or a live action.
if (!$isAuthenticated) {
    \WebEngine\Backend\PublicSite\VisitorMode::render('battlepass');
    return;
}

$battlePassApp = $resolveBattlePassApp();
$accountUsername = (string)$_SESSION['username'];
$clientIp = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1';

// Handle AJAX / JSON API requests
$requestMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$isAjaxRequest = (
    !empty($_REQUEST['ajax'])
    || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
    || (isset($_SERVER['HTTP_ACCEPT']) && strpos((string)$_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
);

if ($requestMethod === 'POST' && ($isAjaxRequest || isset($_POST['bp_action']))) {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');

    $rawInput = file_get_contents('php://input');
    $jsonBody = is_string($rawInput) && $rawInput !== '' ? json_decode($rawInput, true) : null;
    $payload = is_array($jsonBody) ? array_merge($_POST, $jsonBody) : $_POST;
    $action = strtolower(trim((string)($payload['bp_action'] ?? $payload['action'] ?? '')));

    try {
        // Every answer of this endpoint speaks one contract: a successful
        // operation carries "ok", a refused one carries the reason.
        $ok = static function (array $result): array {
            return array_merge(['ok' => true], $result);
        };

        if ($action === 'preview_tooltip') {
            $preview = $battlePassApp->previewRewardTooltip(is_array($payload['reward'] ?? null) ? $payload['reward'] : $payload);
            echo json_encode(['ok' => true, 'reward' => $preview], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        if (!$isAuthenticated || $accountUsername === '') {
            throw new \DomainException('Please sign in to your account to perform live BattlePass transactions.');
        }

        if ($action === 'player_state') {
            echo json_encode([
                'ok' => true,
                'state' => $battlePassApp->playerState($accountUsername),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        if ($action === 'unlock_elite') {
            $result = $battlePassApp->unlockElite($accountUsername, $payload, $clientIp);
            echo json_encode($ok($result), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        if ($action === 'sacrifice') {
            $result = $battlePassApp->sacrifice($accountUsername, $payload, $clientIp);
            echo json_encode($ok($result), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        if ($action === 'claim_reward' || $action === 'claim_all') {
            if ($action === 'claim_all') {
                $payload['claim_all'] = true;
            }
            $result = $battlePassApp->claimReward($accountUsername, $payload, $clientIp);
            echo json_encode($ok($result), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        throw new \DomainException('Unsupported BattlePass action.');
    } catch (\DomainException $domainError) {
        http_response_code(422);
        echo json_encode([
            'ok' => false,
            'error' => $domainError->getMessage(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    } catch (\Throwable $unexpectedError) {
        http_response_code(500);
        $msg = $unexpectedError->getMessage();
        echo json_encode([
            'ok' => false,
            'error' => $msg !== '' ? $msg : 'The BattlePass operation could not be completed at this moment.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

// Hydrate configuration with live item images and authentic MU tooltips
$hydratedConfig = $battlePassApp->hydratedConfiguration();
if (empty($hydratedConfig['is_active'])) {
    if (function_exists('message')) {
        message('warning', 'El Pase de Batalla se encuentra temporalmente desactivado.');
    }
    return;
}
$hasLiveBackend = ($battlePassApp instanceof BattlePassApplication)
    ? $battlePassApp->service()->hasLivePersistence()
    : false;

$playerState = null;
$playerCharacters = [];

if ($isAuthenticated && $hasLiveBackend) {
    try {
        $playerState = $battlePassApp->playerState($accountUsername);
        $playerCharacters = is_array($playerState['characters'] ?? null) ? $playerState['characters'] : [];
    } catch (\Throwable $e) {
        $playerState = null;
        $hasLiveBackend = false;
    }
}

// If not populated from Commerce adapter, inspect legacy Character class if logged in
if (empty($playerCharacters) && $isAuthenticated && class_exists('Character')) {
    try {
        $charObj = new Character();
        $userChars = $charObj->AccountCharacter($accountUsername);
        if (is_array($userChars)) {
            $cols = $charObj->characterColumns(['class', 'name', 'level', 'resets', 'grsts', 'exp']);
            foreach ($userChars as $charRow) {
                $cName = is_array($charRow) ? ($charRow[$cols['name'] ?? 'Name'] ?? '') : (string)$charRow;
                if ($cName === '') continue;
                $charData = $charObj->CharacterData($cName);
                if (is_array($charData)) {
                    $playerCharacters[] = [
                        'id' => 'char-real-' . $cName,
                        'name' => $cName,
                        'className' => $battlePassClassName((int)($charData[$cols['class'] ?? 'Class'] ?? 0)),
                        'level' => (int)($charData[$cols['level'] ?? 'cLevel'] ?? 400),
                        'balances' => [
                            'exp' => max(0, (int)($charData[$cols['exp'] ?? 'Experience'] ?? 25000000)),
                            'resets' => max(0, (int)($charData[$cols['resets'] ?? 'ResetCount'] ?? 15)),
                            'grandResets' => max(0, (int)($charData[$cols['grsts'] ?? 'MasterResetCount'] ?? 2)),
                            'grand_resets' => max(0, (int)($charData[$cols['grsts'] ?? 'MasterResetCount'] ?? 2)),
                        ],
                    ];
                }
            }
        }
    } catch (\Throwable $e) {
        $playerCharacters = [];
    }
}

$battlePassBootstrapCharacters = $playerCharacters;
$battlePassBootstrapPayload = [
    'isAuthenticated' => $isAuthenticated,
    'account' => $accountUsername,
    'liveBackend' => $hasLiveBackend && $isAuthenticated && $playerState !== null,
    'ajaxEndpoint' => (defined('__BASE_URL__') ? (string)__BASE_URL__ : '/') . '?page=battlepass&ajax=1',
    'config' => $hydratedConfig,
    'player' => $playerState,
    'characters' => $playerCharacters,
];

require __PATH_TEMPLATE_ROOT__ . 'inc/battlepass.php';
