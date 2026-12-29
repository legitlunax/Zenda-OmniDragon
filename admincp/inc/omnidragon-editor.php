<?php
/** OmniDragon Editor presentation; data authority remains the Omniversal SDK. */
if (!defined("access") || access !== "admincp") exit;

function admin_omnidragon_build_occupancy(array $items, int $width, int $height, int $offset = 0): array
{
    $grid = [];
    for ($y = 0; $y < $height; $y++) {
        for ($x = 0; $x < $width; $x++) {
            $grid[$y][$x] = null;
        }
    }
    foreach ($items as $slotKey => $it) {
        $it = (array)$it;
        $slot = (int)$slotKey;
        $localSlot = $slot - $offset;
        if ($localSlot < 0) continue;
        $startX = $localSlot % $width;
        $startY = intdiv($localSlot, $width);
        $w = max(1, (int)($it['width'] ?? 1));
        $h = max(1, (int)($it['height'] ?? 1));
        for ($dy = 0; $dy < $h; $dy++) {
            for ($dx = 0; $dx < $w; $dx++) {
                $cy = $startY + $dy;
                $cx = $startX + $dx;
                if ($cy < $height && $cx < $width) {
                    $grid[$cy][$cx] = [
                        'isRoot' => ($dx === 0 && $dy === 0),
                        'item' => $it,
                        'rootSlot' => $slot,
                        'w' => $w,
                        'h' => $h,
                    ];
                }
            }
        }
    }
    return $grid;
}

function admin_omnidragon_editor_render($common, string $tab, $view): void
{
    if (!\WebEngine\Backend\Security\AdminPolicy::isOwner((array)config("admins", true), (string)($_SESSION["username"] ?? ""))) {
        http_response_code(403);
        message("error", "Owner access required for the OmniDragon Editor.");
        return;
    }
    $editorBase = rtrim(__BASE_URL__, '/');
    $csrfToken = (string)($_SESSION['csrf_token'] ?? '');
    if ($csrfToken === '') {
        $csrfToken = bin2hex(random_bytes(32));
        $_SESSION['csrf_token'] = $csrfToken;
    }

    $rawKind = (string)($_GET['ze_kind'] ?? ($_GET['kind'] ?? ($_GET['view'] ?? 'account')));
    if ($rawKind === 'accounts') $rawKind = 'account';
    if ($rawKind === 'characters') $rawKind = 'character';
    $validKinds = ['account', 'character', 'warehouse', 'inventory', 'ip', 'online', 'bans'];
    $searchKind = in_array($rawKind, $validKinds, true) ? $rawKind : 'account';
    $searchQ = trim((string)($_GET['ze_q'] ?? ($_GET['q'] ?? '')));
    $selectedAccount = trim((string)($_GET['ze_account'] ?? ($_GET['account'] ?? '')));
    $selectedCharacter = trim((string)($_GET['ze_name'] ?? ($_GET['character'] ?? ($_GET['name'] ?? ''))));
    $action = trim((string)($_GET['action'] ?? ''));

    $pv = null;
    $caps = null;
    $searchResults = null;
    $accountData = null;
    $characterData = null;
    $snapshotData = null;
    $errorNotice = null;

    if (function_exists('backend') && method_exists(backend(), 'omniversalSdk')) {
        try {
            $pv = backend()->omniversalSdk()->playerVisual();
            $caps = (array)$pv->read('capabilities', []);
        } catch (\Throwable $e) {
            $errorNotice = $e->getMessage();
        }
    }

    if ($pv !== null) {
        if ($searchQ !== '' || in_array($searchKind, ['ip', 'online', 'bans'], true)) {
            try {
                $isDir = in_array($searchKind, ['ip', 'online', 'bans'], true);
                $searchResults = $pv->read($isDir ? 'directory' : 'search', ['kind' => $searchKind, 'q' => $searchQ, 'page' => 1]);
                if (is_object($searchResults)) $searchResults = (array)$searchResults;
                $rows = (array)($searchResults['rows'] ?? []);
                if ($selectedAccount === '' && count($rows) === 1) {
                    $firstRow = (array)$rows[0];
                    $selectedAccount = (string)($firstRow['account'] ?? '');
                    if ($searchKind === 'character' && $selectedCharacter === '') {
                        $selectedCharacter = (string)($firstRow['name'] ?? '');
                    }
                }
            } catch (\Throwable $e) {
                if ($errorNotice === null) $errorNotice = $e->getMessage();
            }
        }

        if ($selectedAccount !== '') {
            try {
                $accountData = (array)$pv->read('account', ['account' => $selectedAccount]);
            } catch (\Throwable $e) {
                if ($errorNotice === null) $errorNotice = $e->getMessage();
            }
        }

        if ($selectedAccount !== '' && $selectedCharacter !== '') {
            try {
                $characterData = (array)$pv->read('character', ['account' => $selectedAccount, 'name' => $selectedCharacter]);
            } catch (\Throwable $e) {
                if ($errorNotice === null) $errorNotice = $e->getMessage();
            }
        }

        if ($selectedAccount !== '') {
            try {
                if ($action === 'warehouse') {
                    $snapshotData = (array)$pv->read('snapshot', ['account' => $selectedAccount, 'type' => 'warehouse']);
                } elseif ($selectedCharacter !== '') {
                    $snapshotData = (array)$pv->read('snapshot', ['account' => $selectedAccount, 'type' => 'inventory', 'character' => $selectedCharacter]);
                }
            } catch (\Throwable $e) {
                if ($errorNotice === null) $errorNotice = $e->getMessage();
            }
        }
    }

    $equipSlots = [
        0 => ['label' => 'Right Hand', 'short' => 'WEAPON 1'],
        1 => ['label' => 'Left Hand', 'short' => 'SHIELD / W2'],
        2 => ['label' => 'Helm', 'short' => 'HELM'],
        3 => ['label' => 'Armor', 'short' => 'ARMOR'],
        4 => ['label' => 'Pants', 'short' => 'PANTS'],
        5 => ['label' => 'Gloves', 'short' => 'GLOVES'],
        6 => ['label' => 'Boots', 'short' => 'BOOTS'],
        7 => ['label' => 'Wings', 'short' => 'WINGS'],
        8 => ['label' => 'Pet / Mount', 'short' => 'PET'],
        9 => ['label' => 'Pendant', 'short' => 'PENDANT'],
        10 => ['label' => 'Ring 1', 'short' => 'RING 1'],
        11 => ['label' => 'Ring 2', 'short' => 'RING 2'],
    ];
?>
<section id="omnidragon-editor" class="omnidragon-editor" aria-labelledby="omnidragon-editor-title" data-omnidragon-editor data-api="<?php echo admincp_e($editorBase.'/api/v1/admin/omniversal/player-visual/'); ?>" data-csrf="<?php echo admincp_e($csrfToken); ?>">
    <header>
        <div class="omnidragon-header-row">
            <div>
                <h2 id="omnidragon-editor-title">OmniDragon Editor <small data-omnidragon-badge>Omniversal SDK</small></h2>
                <p>Owner workspace - Omniversal SDK - Visual inventory and warehouses.</p>
            </div>
        </div>
    </header>
    <p data-omnidragon-notice>Interactive storage & account editor powered by Omniversal SDK. Live visual inspection, item craft/edit, statistics, inventory and vault management.</p>
    <noscript>
        <p class="omnidragon-notice-static" role="status"><strong>No-JavaScript mode active.</strong> All searches, accounts, characters, equipment, inventory bags, and warehouses are fully rendered from the server via direct links.</p>
    </noscript>
    <p role="status" data-omnidragon-capabilities><?php
        if ($caps !== null) {
            $cReason = is_array($caps['character_read'] ?? null) ? ($caps['character_read']['reason'] ?? '') : (is_object($caps['character_read'] ?? null) ? ($caps['character_read']->reason ?? '') : 'Omniversal SDK player and storage gateways.');
            echo admincp_e($cReason . (!empty($caps['item_write']) ? ' - Item writes are served by the Omniversal SDK storage authority.' : ' - Read-only inspection.'));
        } else {
            echo 'Checking capabilities…';
        }
    ?></p>
    <button type="button" data-omnidragon-capability-retry hidden disabled>Retry capability check</button>
    <form data-omnidragon-search class="admin-config-lock" method="get" action="">
        <input type="hidden" name="module" value="players">
        <label>Search by <select name="kind">
            <option value="account"<?php echo $searchKind === 'account' ? ' selected' : ''; ?>>Account</option>
            <option value="character"<?php echo $searchKind === 'character' ? ' selected' : ''; ?>>Character</option>
            <option value="warehouse"<?php echo $searchKind === 'warehouse' ? ' selected' : ''; ?>>Warehouse Items</option>
            <option value="inventory"<?php echo $searchKind === 'inventory' ? ' selected' : ''; ?>>Player Inventory Items</option>
            <option value="ip"<?php echo $searchKind === 'ip' ? ' selected' : ''; ?>>By IP</option>
            <option value="online"<?php echo $searchKind === 'online' ? ' selected' : ''; ?>>Online Accounts</option>
            <option value="bans"<?php echo $searchKind === 'bans' ? ' selected' : ''; ?>>Banned Accounts</option>
        </select></label>
        <label>Search text <input name="q" value="<?php echo admincp_e($searchQ); ?>" maxlength="128" autocomplete="off"></label>
        <button type="submit">Search</button>
    </form>
    <p role="status" aria-live="polite" data-omnidragon-status><?php
        if ($errorNotice !== null) {
            echo admincp_e($errorNotice);
        } elseif ($selectedCharacter !== '' && $snapshotData !== null && ($action === '' || $action === 'inventory')) {
            echo admincp_e('Equipment & inventory loaded for ' . $selectedCharacter . '.');
        } elseif ($selectedAccount !== '' && $action === 'warehouse') {
            echo admincp_e('Warehouse loaded for ' . $selectedAccount . '.');
        } elseif ($selectedAccount !== '') {
            echo admincp_e('Account ' . $selectedAccount . ' loaded.');
        } elseif (!empty($searchResults['rows'])) {
            echo admincp_e('Found ' . count((array)$searchResults['rows']) . ' match(es). Click a result to inspect.');
        } else {
            echo 'Search to select an account. Use arrow keys to navigate results.';
        }
    ?></p>
    <div class="omnidragon-editor-grid">
        <nav aria-label="OmniDragon Editor search results">
            <div data-omnidragon-results><?php
                if (!empty($searchResults['rows'])) {
                    foreach ((array)$searchResults['rows'] as $row) {
                        $row = (array)$row;
                        $rAcc = (string)($row['account'] ?? '');
                        $rChar = (string)($row['name'] ?? '');
                        $isSel = ($selectedAccount === $rAcc && ($rChar === '' || $selectedCharacter === $rChar));
                        $linkUrl = '?module=players&account=' . urlencode($rAcc) . ($rChar !== '' ? '&character=' . urlencode($rChar) : '') . '&kind=' . urlencode($searchKind) . '&q=' . urlencode($searchQ);
                        if (!empty($row['item_name'])) {
                            $prefix = $rChar !== '' ? $rChar . ' (' . $rAcc . ')' : $rAcc;
                            $loc = ($row['container'] ?? '') === 'inventory' ? ' [Inv Slot ' . ($row['slot'] ?? '') . ']' : ' [WH Slot ' . ($row['slot'] ?? '') . ']';
                            $lvl = !empty($row['level']) ? ' +' . $row['level'] : '';
                            $label = $prefix . ' · ' . $row['item_name'] . $lvl . $loc;
                        } else {
                            $label = $rChar !== '' ? $rChar . ' · ' . $rAcc : $rAcc;
                            if (!empty($row['ip'])) $label .= ' (' . $row['ip'] . ')';
                            if (!empty($row['blocked'])) $label .= ' [BANNED]';
                        }
                        echo '<a href="' . admincp_e($linkUrl) . '" class="omnidragon-result-link' . ($isSel ? ' is-selected' : '') . '"><button type="button" tabindex="-1">' . admincp_e($label) . '</button></a>';
                    }
                }
            ?></div>
            <span data-omnidragon-page><?php if (!empty($searchResults['rows'])) echo 'Page 1'; ?></span>
            <button type="button" data-omnidragon-previous hidden>Previous page</button>
            <button type="button" data-omnidragon-more hidden>Next page</button>
        </nav>
        <div>
            <h3 data-omnidragon-account><?php echo admincp_e($selectedAccount !== '' ? $selectedAccount : 'No account selected'); ?></h3>
            <dl aria-label="Account overview" data-omnidragon-overview><?php
                if ($accountData !== null && !empty($accountData['overview'])) {
                    $info = (array)$accountData['overview'];
                    $fields = (array)($info['fields'] ?? []);
                    $conn = (array)($info['connection'] ?? []);
                    echo '<dt>username</dt><dd>' . admincp_e((string)($fields['username'] ?? $selectedAccount)) . '</dd>';
                    if (!empty($fields['email'])) {
                        echo '<dt>email</dt><dd>' . admincp_e((string)$fields['email']) . '</dd>';
                    }
                    if (isset($fields['block_code'])) {
                        echo '<dt>block_code</dt><dd>' . admincp_e((string)$fields['block_code']) . '</dd>';
                    }
                    echo '<dt>Account record</dt><dd>' . (($info['exists'] ?? false) ? 'Found' : 'Not found') . '</dd>';
                    echo '<dt>Connection status</dt><dd>' . admincp_e((string)($conn['state'] ?? 'offline')) . '</dd>';
                    echo '<dt>Status evidence</dt><dd>' . admincp_e((string)($conn['reason'] ?? 'Display status')) . '</dd>';
                    echo '<dt>Write authorization</dt><dd>Owner elevation verified</dd>';
                }
            ?></dl>
            <nav aria-label="Account characters" data-omnidragon-characters><?php
                if ($accountData !== null) {
                    $chars = (array)($accountData['characters'] ?? []);
                    if (empty($chars)) {
                        echo 'No characters returned for this account.';
                    } else {
                        foreach ($chars as $char) {
                            $char = (array)$char;
                            $cName = (string)($char['name'] ?? '');
                            $isCurrentChar = ($selectedCharacter !== '' && strtolower($selectedCharacter) === strtolower($cName) && $action !== 'warehouse');
                            $charUrl = '?module=players&account=' . urlencode($selectedAccount) . '&character=' . urlencode($cName) . ($searchQ !== '' ? '&kind=' . urlencode($searchKind) . '&q=' . urlencode($searchQ) : '');
                            echo '<a href="' . admincp_e($charUrl) . '" class="omnidragon-char-pill' . ($isCurrentChar ? ' is-selected' : '') . '"><button type="button" aria-current="' . ($isCurrentChar ? 'true' : 'false') . '" tabindex="-1">' . admincp_e($cName) . ' (Lv ' . (int)($char['level'] ?? 1) . ')</button></a>';
                        }
                    }
                }
            ?></nav>
            <dl data-omnidragon-detail><?php
                if ($characterData !== null && !empty($characterData['character'])) {
                    $c = (array)$characterData['character'];
                    echo '<dt>name</dt><dd>' . admincp_e((string)($c['name'] ?? $selectedCharacter)) . '</dd>';
                    if (isset($c['class'])) {
                        // The class vocabulary owns the name of a class code.
                        // The administration shows the name beside the code
                        // instead of a bare number.
                        $classCode = (int)$c['class'];
                        $classLabel = isset($c['class_name']) ? (string)$c['class_name'] : '';
                        echo '<dt>class</dt><dd>' . admincp_e($classLabel !== '' ? $classLabel . ' (' . $classCode . ')' : (string)$c['class']) . '</dd>';
                    }
                    if (isset($c['level'])) echo '<dt>level</dt><dd>' . admincp_e((string)$c['level']) . '</dd>';
                    if (isset($c['resets'])) echo '<dt>resets</dt><dd>' . admincp_e((string)$c['resets']) . '</dd>';
                }
            ?></dl>
            <div data-omnidragon-editor-pane<?php echo ($snapshotData === null) ? ' hidden' : ''; ?>><?php
                if ($snapshotData !== null) {
                    $snapState = (array)($snapshotData['state'] ?? []);
                    if ($action === 'warehouse') {
                        $geometry = (array)($snapshotData['geometry'] ?? ['width' => 8, 'height' => 15, 'offset' => 0]);
                        $whW = (int)($geometry['width'] ?? 8);
                        $whH = (int)($geometry['height'] ?? 15);
                        $whItems = (array)($snapState['items'] ?? []);
                        $occupancy = admin_omnidragon_build_occupancy($whItems, $whW, $whH, 0);
                        $occupiedCount = count($whItems);
                        ?>
                        <div class="omnidragon-pane-header">
                            <h4>Warehouse Vault · <?php echo admincp_e($selectedAccount); ?></h4>
                            <?php if ($selectedCharacter !== ''): ?>
                                <a href="?module=players&account=<?php echo urlencode($selectedAccount); ?>&character=<?php echo urlencode($selectedCharacter); ?><?php echo $searchQ !== '' ? '&kind=' . urlencode($searchKind) . '&q=' . urlencode($searchQ) : ''; ?>" class="omnidragon-btn-secondary">Back to Character</a>
                            <?php endif; ?>
                        </div>
                        <div class="omnidragon-bag-grid" style="grid-template-columns: repeat(<?php echo $whW; ?>, 44px); grid-template-rows: repeat(<?php echo $whH; ?>, 44px);">
                            <?php for ($by = 0; $by < $whH; $by++): ?>
                                <?php for ($bx = 0; $bx < $whW; $bx++): ?>
                                    <?php $cell = $occupancy[$by][$bx] ?? null; ?>
                                    <?php if ($cell === null): ?>
                                        <div class="omnidragon-slot omnidragon-slot-empty" style="grid-column: <?php echo ($bx + 1); ?> / span 1; grid-row: <?php echo ($by + 1); ?> / span 1;" title="Warehouse Slot <?php echo ($by * $whW + $bx); ?> (Empty)">·</div>
                                    <?php elseif ($cell['isRoot']): ?>
                                        <?php $wItem = (array)$cell['item']; ?>
                                        <div class="omnidragon-slot omnidragon-slot-occupied <?php echo !empty($wItem['excellent']) ? 'omnidragon-item-excellent ' : ''; ?><?php echo !empty($wItem['ancient']) ? 'omnidragon-item-ancient' : ''; ?>" style="grid-column: <?php echo ($bx + 1); ?> / span <?php echo $cell['w']; ?>; grid-row: <?php echo ($by + 1); ?> / span <?php echo $cell['h']; ?>;" title="<?php echo admincp_e($wItem['title'] ?? $wItem['name'] ?? 'Item'); ?>" data-slot="<?php echo $cell['rootSlot']; ?>">
                                            <?php if ($cell['w'] > 1 || $cell['h'] > 1): ?>
                                                <span class="omnidragon-slot-dim"><?php echo $cell['w']; ?>×<?php echo $cell['h']; ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($wItem['image'])): ?>
                                                <img class="omnidragon-slot-img" src="<?php echo admincp_e($wItem['image']); ?>" alt="<?php echo admincp_e($wItem['name'] ?? 'Item'); ?>">
                                            <?php endif; ?>
                                            <?php if (!empty($wItem['level'])): ?>
                                                <span class="omnidragon-slot-level">+<?php echo (int)$wItem['level']; ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                <?php endfor; ?>
                            <?php endfor; ?>
                        </div>
                        <p class="omnidragon-warehouse-summary">Vault: <?php echo $occupiedCount; ?> items - Capacity: <?php echo ($whW * $whH); ?> slots.</p>
                        <?php
                    } elseif ($selectedCharacter !== '') {
                        $geometry = (array)($snapshotData['geometry'] ?? ['width' => 8, 'height' => 28, 'offset' => 12]);
                        $bagW = (int)($geometry['width'] ?? 8);
                        $bagH = (int)($geometry['height'] ?? 28);
                        $equipment = (array)($snapState['equipment'] ?? []);
                        $bag = (array)($snapState['bag'] ?? []);
                        $occupancy = admin_omnidragon_build_occupancy($bag, $bagW, $bagH, 0);
                        ?>
                        <div class="omnidragon-pane-header">
                            <h4>Equipment & Inventory · <?php echo admincp_e($selectedCharacter); ?></h4>
                            <a href="?module=players&account=<?php echo urlencode($selectedAccount); ?><?php echo $searchQ !== '' ? '&kind=' . urlencode($searchKind) . '&q=' . urlencode($searchQ) : ''; ?>" class="omnidragon-btn-secondary">Back to Account</a>
                            <a href="?module=players&account=<?php echo urlencode($selectedAccount); ?>&action=warehouse<?php echo $searchQ !== '' ? '&kind=' . urlencode($searchKind) . '&q=' . urlencode($searchQ) : ''; ?>" class="omnidragon-btn-secondary">Inspect Warehouse Vault</a>
                        </div>
                        <h5 class="omnidragon-section-heading">Equipped Items (Paperdoll)</h5>
                        <div class="omnidragon-warehouse-layout">
                            <div class="omnidragon-paperdoll-grid">
                                <?php foreach ($equipSlots as $slotIdx => $slotDef): ?>
                                    <?php $item = isset($equipment[$slotIdx]) ? (array)$equipment[$slotIdx] : null; ?>
                                    <?php if ($item !== null): ?>
                                        <div class="omnidragon-equip-slot has-item <?php echo !empty($item['excellent']) ? 'omnidragon-item-excellent ' : ''; ?><?php echo !empty($item['ancient']) ? 'omnidragon-item-ancient' : ''; ?>" data-slot="<?php echo $slotIdx; ?>" title="<?php echo admincp_e($slotDef['label'] . ': ' . ($item['title'] ?? $item['name'] ?? 'Item')); ?>">
                                            <?php if (!empty($item['image'])): ?>
                                                <img class="omnidragon-slot-img" src="<?php echo admincp_e($item['image']); ?>" alt="<?php echo admincp_e($item['name'] ?? 'Item'); ?>">
                                            <?php endif; ?>
                                            <?php if (!empty($item['level'])): ?>
                                                <span class="omnidragon-slot-level">+<?php echo (int)$item['level']; ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="omnidragon-equip-slot is-empty" data-slot="<?php echo $slotIdx; ?>" title="<?php echo admincp_e($slotDef['label'] . ' (Empty)'); ?>">
                                            <span class="omnidragon-equip-label"><?php echo admincp_e($slotDef['short']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                            <div class="omnidragon-item-detail-panel">
                                <div class="omnidragon-item-detail-empty">
                                    <i class="fas fa-tshirt"></i>
                                    <p>Hover over items to inspect MU Online stats and options.</p>
                                </div>
                            </div>
                        </div>
                        <h5 class="omnidragon-section-heading">Carried Bag Inventory (<?php echo $bagW; ?>×<?php echo $bagH; ?>)</h5>
                        <div class="omnidragon-bag-grid" style="grid-template-columns: repeat(<?php echo $bagW; ?>, 44px); grid-template-rows: repeat(<?php echo $bagH; ?>, 44px);">
                            <?php for ($by = 0; $by < $bagH; $by++): ?>
                                <?php for ($bx = 0; $bx < $bagW; $bx++): ?>
                                    <?php $cell = $occupancy[$by][$bx] ?? null; ?>
                                    <?php if ($cell === null): ?>
                                        <div class="omnidragon-slot omnidragon-slot-empty" style="grid-column: <?php echo ($bx + 1); ?> / span 1; grid-row: <?php echo ($by + 1); ?> / span 1;" title="Bag Slot <?php echo ($by * $bagW + $bx); ?> (Empty)">·</div>
                                    <?php elseif ($cell['isRoot']): ?>
                                        <?php $bItem = (array)$cell['item']; ?>
                                        <div class="omnidragon-slot omnidragon-slot-occupied <?php echo !empty($bItem['excellent']) ? 'omnidragon-item-excellent ' : ''; ?><?php echo !empty($bItem['ancient']) ? 'omnidragon-item-ancient' : ''; ?>" style="grid-column: <?php echo ($bx + 1); ?> / span <?php echo $cell['w']; ?>; grid-row: <?php echo ($by + 1); ?> / span <?php echo $cell['h']; ?>;" title="<?php echo admincp_e($bItem['title'] ?? $bItem['name'] ?? 'Item'); ?>" data-slot="<?php echo $cell['rootSlot']; ?>">
                                            <?php if ($cell['w'] > 1 || $cell['h'] > 1): ?>
                                                <span class="omnidragon-slot-dim"><?php echo $cell['w']; ?>×<?php echo $cell['h']; ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($bItem['image'])): ?>
                                                <img class="omnidragon-slot-img" src="<?php echo admincp_e($bItem['image']); ?>" alt="<?php echo admincp_e($bItem['name'] ?? 'Item'); ?>">
                                            <?php endif; ?>
                                            <?php if (!empty($bItem['level'])): ?>
                                                <span class="omnidragon-slot-level">+<?php echo (int)$bItem['level']; ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                <?php endfor; ?>
                            <?php endfor; ?>
                        </div>
                        <?php
                    }
                }
            ?></div>
        </div>
    </div>
    <footer>
        <a href="?module=players<?php echo $selectedAccount !== '' ? '&account=' . urlencode($selectedAccount) : ''; ?><?php echo $selectedCharacter !== '' ? '&character=' . urlencode($selectedCharacter) : ''; ?>" class="omnidragon-footer-link">
            <button type="button" data-omnidragon-refresh<?php echo empty($selectedAccount) ? ' disabled' : ''; ?>>Refresh account</button>
        </a>
        <button type="button" data-omnidragon-retry hidden>Retry read</button>
        <button type="button" data-omnidragon-save disabled>Save unavailable</button>
        <a href="?module=players<?php echo $selectedAccount !== '' ? '&account=' . urlencode($selectedAccount) . '&action=warehouse' : ''; ?>" class="omnidragon-footer-link">
            <button type="button" data-omnidragon-inventory<?php echo empty($selectedAccount) ? ' disabled' : ''; ?>>Warehouse</button>
        </a>
        <button type="button" data-omnidragon-vault disabled>Additional vaults unavailable</button>
        <button type="button" data-omnidragon-backup disabled>Backup unavailable</button>
    </footer>
</section>

<script src="<?php echo admincp_e($editorBase."/admincp/js/omnidragon-editor.js?v=".filemtime(__DIR__."/../js/omnidragon-editor.js")); ?>" defer></script>
<?php
}
