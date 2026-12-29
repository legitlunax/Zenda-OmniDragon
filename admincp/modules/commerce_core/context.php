<?php
/** Shared commerce context. The family sections and the SDK surfaces read the same evidence. */
if (!defined('access') || access !== 'admincp') exit;

use WebEngine\Backend\Commerce\Admin\Workspace;
use WebEngine\Backend\Database\Universal\Commerce\Presets;
use WebEngine\Backend\Commerce\Api\CommerceCoreException;
use WebEngine\Backend\Commerce\Config\Settings;
use WebEngine\Backend\Commerce\Security\Guard;

/**
 * Build the context a commerce section renders with.
 *
 * The context owns no rule. The workspace view owns the data, the SDK owns the
 * surfaces, and this function only assembles what both need so a section
 * renders identically wherever it is shown.
 *
 * @param array<string,mixed> $get
 * @param array<string,mixed> $post
 * @param array<string,mixed> $files
 * @return array<string,mixed>
 */
function commerce_core_context(string $tab, string $baseUrl, array $get, array $post = [], array $files = [], string $method = 'GET'): array
{
    // The owner guard and the request token are checked before the facade is
    // resolved: a refused request never reaches the deployment, never opens a
    // connection and never renders a form that could be posted again. The
    // refusal is the answer, so it is reported once and the section is not
    // rendered at all.
    static $refusalReported = false;
    $session = (array)($_SESSION ?? []);
    $server = is_array($_SERVER ?? null) ? $_SERVER : [];
    if (!isset($server['REQUEST_METHOD'])) $server['REQUEST_METHOD'] = $method;
    try {
        $actor = Guard::owner((array)config('admins', true), $session);
        if (strtoupper((string)($server['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            Guard::mutation((array)config('admins', true), $session, $server, $post);
        }
    } catch (DomainException $refusal) {
        http_response_code(403);
        if (!$refusalReported) {
            $refusalReported = true;
            message('error', admincfg_escape($refusal->getMessage()));
        }
        return ['commerceDenied' => true, 'commerceTab' => $tab];
    }
    $refusalReported = false;

    $core = omniversalSdk()->itemCommerce();
    // The feature sections read and write through the same container that
    // served the core facade, so one page never talks to two Commerce Core
    // instances. The resolver is lazy.
    $workspace = new Workspace($core, static function () {
        return backend()->services()->get('commerce.api');
    });

    $notice = null;
    $error = null;
    if ($method === 'POST') {
        try {
            $notice = $workspace->dispatch($post, $files, $actor, (string)($_SERVER['REMOTE_ADDR'] ?? ''));
        } catch (Throwable $postError) {
            if (!$postError instanceof DomainException || $postError->getPrevious() !== null) {
                \WebEngine\Backend\Support\ErrorHandler::report($postError, 'commerce.core', 'admin', 'COMMERCE_ADMIN_ACTION_FAILED');
            }
            $error = $postError instanceof DomainException ? $postError->getMessage()
                : ($postError instanceof CommerceCoreException ? $postError->playerMessage() : null);
            $error = $error ?? 'The requested commerce operation could not be completed. Check your inputs and database connection.';
        }
    }

    $data = $workspace->view($tab, $get);
    $data['settings_source'] = 'saved';
    if (isset($notice['settings']) && is_array($notice['settings'])) {
        $data['settings'] = $notice['settings'];
        if (in_array($post['commerce_action'] ?? null, ['auto_detect', 'validate_settings'], true)) {
            $data['settings_source'] = 'preview';
        }
    }
    if (isset($notice['validation']) && is_array($notice['validation'])) $data['validation'] = $notice['validation'];
    if (isset($notice['auto_detect']) && is_array($notice['auto_detect'])) $data['auto_detect'] = $notice['auto_detect'];
    if (isset($notice['serial_review']) && is_array($notice['serial_review'])) $data['serial_review'] = $notice['serial_review'];

    $values = $data['settings'] ?? Settings::defaults();
    $validation = $notice['validation'] ?? ($data['validation'] ?? null);
    $serialReview = $notice['serial_review'] ?? ($data['serial_review'] ?? null);
    $savedValues = $data['persisted_settings'] ?? $values;
    $diagnostics = $notice['diagnostics'] ?? ($validation['diagnostics'] ?? null);
    $settingsSource = ($data['settings_source'] ?? 'saved') === 'preview' ? 'preview' : 'saved';

    // The notices are the controller's notices: a preview is informational, a
    // saved change is a success, and a refusal is an error. The text is
    // escaped here because a notice may quote what the deployment answered.
    if ($error !== null) {
        message('error', admincfg_escape($error));
    } elseif (isset($notice['message']) && is_string($notice['message'])) {
        $noticeType = $settingsSource === 'preview' || isset($notice['diagnostics']) ? 'info' : 'success';
        if (is_array($validation) && empty($validation['compatible'])) $noticeType = 'warning';
        message($noticeType, admincfg_escape($notice['message']));
    }

    $url = static function (string $section) use ($baseUrl): string {
        return $baseUrl . '&commerce_section=' . rawurlencode($section);
    };
    $json = static function ($value): string {
        return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    };
    $start = static function (string $action, string $section, bool $upload = false, string $formId = '') use ($url): void {
        echo '<form method="post" action="' . admincfg_escape($url($section)) . '"' . ($upload ? ' enctype="multipart/form-data"' : '') . ($formId !== '' ? ' id="' . admincfg_escape($formId) . '"' : '') . '>'
            . csrf_field()
            . '<input type="hidden" name="commerce_action" value="' . admincfg_escape($action) . '">'
            . '<input type="hidden" name="commerce_complete" value="1">';
    };

    $preset = Presets::defaults($values['profile'] ?? 'kayito97k');

    return [
        'commerceActor' => $actor,
        'commerceData' => $data,
        'commerceNotice' => $notice,
        'commerceError' => $error,
        'commerceValues' => $values,
        'commerceSavedValues' => $savedValues,
        'commerceValidation' => $validation,
        'commerceSerialReview' => $serialReview,
        'commerceDiagnostics' => $diagnostics,
        'commerceIsPreview' => $settingsSource === 'preview',
        'commerceSettingsSource' => $settingsSource,
        'commerceMigrations' => $data['migrations'] ?? [],
        'commercePreset' => $preset,
        'commerceUrl' => $url,
        'commerceJson' => $json,
        'commerceStart' => $start,
        'commerceTab' => $tab,
    ];
}

/**
 * Render one commerce section with a prepared context.
 *
 * A refused request renders nothing: the section belongs to an owner-only
 * surface, and a form that a refusal could still post is never shown.
 *
 * @param array<string,mixed> $context
 */
function commerce_core_render_section(array $context, string $view): void
{
    if (!empty($context['commerceDenied'])) return;
    extract($context, EXTR_SKIP);
    require $view;
}
