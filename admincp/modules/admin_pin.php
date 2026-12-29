<?php
use WebEngine\Backend\Security\AdminPin;

require_once dirname(__DIR__) . '/inc/configuration.php';

$currentUser = (string) ($_SESSION['username'] ?? '');
echo '<h1 class="page-header">AdminCP Security PIN</h1>';
echo '<p>Add an optional custom PIN (letters, numbers, and symbols, ' . AdminPin::MIN_LENGTH . '–' . AdminPin::MAX_LENGTH . ' characters) required alongside your password whenever you unlock AdminCP.</p>';

try {
    $currentConfig = backend()->config()->legacy();
    $pinEnabled = AdminPin::isEnabled($currentConfig, $currentUser);

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        try {
            if (!csrf_validate()) {
                throw new DomainException('Invalid CSRF token. Refresh and try again.');
            }
            $action = (string) ($_POST['pin_action'] ?? '');
            if ($action === 'set') {
                $currentPin = isset($_POST['current_pin']) ? (string) $_POST['current_pin'] : null;
                $newPin = (string) ($_POST['new_pin'] ?? '');
                $confirmPin = (string) ($_POST['confirm_pin'] ?? '');
                backend()->config()->update('webengine', static function (array $stored) use ($currentUser, $newPin, $confirmPin, $currentPin): array {
                    return AdminPin::setForUser($stored, $currentUser, $newPin, $confirmPin, $currentPin);
                });
                $wasEnabled = $pinEnabled;
                $currentConfig = backend()->config()->legacy();
                $pinEnabled = AdminPin::isEnabled($currentConfig, $currentUser);
                backend()->logger()->audit($wasEnabled ? 'admin.pin.change' : 'admin.pin.set', $currentUser, 'admin_pin');
                message('success', $wasEnabled ? 'Security PIN updated.' : 'Security PIN enabled. It will be required on your next AdminCP unlock.');
            } elseif ($action === 'remove') {
                $currentPin = isset($_POST['current_pin']) ? (string) $_POST['current_pin'] : null;
                backend()->config()->update('webengine', static function (array $stored) use ($currentUser, $currentPin): array {
                    return AdminPin::removeForUser($stored, $currentUser, $currentPin);
                });
                $currentConfig = backend()->config()->legacy();
                $pinEnabled = AdminPin::isEnabled($currentConfig, $currentUser);
                backend()->logger()->audit('admin.pin.remove', $currentUser, 'admin_pin');
                message('success', 'Security PIN removed for your account.');
            } else {
                throw new DomainException('Unknown security PIN action.');
            }
        } catch (Throwable $error) {
            message('error', admincfg_escape($error->getMessage()));
        }
    }

    echo '<section class="card admin-config-card"><div class="card-body">';
    echo '<p><strong>Account:</strong> ' . admincfg_escape($currentUser) . ' &nbsp;|&nbsp; <strong>Status:</strong> ';
    echo $pinEnabled
        ? '<span class="badge badge-success">PIN Enabled</span>'
        : '<span class="badge badge-secondary">Not Configured</span>';
    echo '</p>';

    echo '<form method="post" action="?module=admin_pin">' . csrf_field() . '<div class="admin-config-grid">';
    if ($pinEnabled) {
        echo admincfg_field(
            'current_pin',
            'Current Security PIN',
            'Required to change or remove your existing PIN.',
            '<input class="form-control" type="password" id="current_pin" name="current_pin" maxlength="' . AdminPin::MAX_LENGTH . '" autocomplete="off" required>'
        );
    }
    echo admincfg_field(
        'new_pin',
        $pinEnabled ? 'New Security PIN' : 'Security PIN',
        'Use ' . AdminPin::MIN_LENGTH . '–' . AdminPin::MAX_LENGTH . ' characters (letters, numbers, and symbols allowed).',
        '<input class="form-control" type="password" id="new_pin" name="new_pin" minlength="' . AdminPin::MIN_LENGTH . '" maxlength="' . AdminPin::MAX_LENGTH . '" autocomplete="new-password" required>'
    );
    echo admincfg_field(
        'confirm_pin',
        'Confirm Security PIN',
        'Re-enter the exact same PIN to confirm.',
        '<input class="form-control" type="password" id="confirm_pin" name="confirm_pin" minlength="' . AdminPin::MIN_LENGTH . '" maxlength="' . AdminPin::MAX_LENGTH . '" autocomplete="new-password" required>'
    );
    echo '</div>';
    echo '<button class="btn btn-primary" type="submit" name="pin_action" value="set">' . ($pinEnabled ? 'Change Security PIN' : 'Enable Security PIN') . '</button>';
    echo '</form>';

    if ($pinEnabled) {
        echo '<hr>';
        echo '<form method="post" action="?module=admin_pin">' . csrf_field() . '<div class="admin-config-grid">';
        echo admincfg_field(
            'remove_current_pin',
            'Remove Security PIN',
            'Enter your current PIN to disable the extra PIN prompt on AdminCP unlock.',
            '<input class="form-control" type="password" id="remove_current_pin" name="current_pin" maxlength="' . AdminPin::MAX_LENGTH . '" autocomplete="off" required>'
        );
        echo '</div>';
        echo '<button class="btn btn-danger" type="submit" name="pin_action" value="remove">Remove Security PIN</button>';
        echo '</form>';
    }
    echo '</div></section>';
} catch (Throwable $error) {
    message('error', admincfg_escape($error->getMessage()));
}
