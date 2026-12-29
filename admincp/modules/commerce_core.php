<?php
if (!defined('access') || access !== 'admincp') return;
require_once dirname(__DIR__).'/inc/configuration.php';
use WebEngine\Backend\Commerce\Admin\Workspace;
use WebEngine\Backend\Commerce\Api\CommerceCoreException;
use WebEngine\Backend\Commerce\Security\Guard;

// Guard before resolving the facade, opening a connection, or including a view.
try {
    $commerceActor=Guard::owner((array)config('admins',true),(array)($_SESSION??[]));
    if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') Guard::mutation((array)config('admins',true),(array)$_SESSION,$_SERVER,$_POST);
} catch (DomainException $error) {
    if (isset($_GET['gallery_api'])) {
        while (ob_get_level()) ob_end_clean();
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => $error->getMessage(), 'items' => [], 'total' => 0], JSON_UNESCAPED_SLASHES);
        exit;
    }
    if (isset($_GET['gallery_thumb'])) {
        while (ob_get_level()) ob_end_clean();
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Access denied: ' . $error->getMessage();
        exit;
    }
    http_response_code(403); message('error',admincfg_escape($error->getMessage())); return;
}
if (empty($GLOBALS['admin_module_workspace_rendering']) && !isset($_GET['gallery_api']) && !isset($_GET['gallery_thumb'])) {
    require_once dirname(__DIR__).'/inc/module-workspace.php';
    adminmodules_render('commerce_core'); return;
}
$commerceMember=Workspace::member($_GET['member']??'commerceconfig');
$commerceTab=Workspace::memberTabs($commerceMember)[0]; $commerceData=[]; $commerceNotice=null; $commerceError=null;
try {
    $commerceTab=Workspace::tab($_GET['tab']??Workspace::memberTabs($commerceMember)[0],$commerceMember);
    $commerceCore=omniversalSdk()->itemCommerce();
    // The feature sections read and write through the same container that
    // served the core facade, so one page never talks to two Commerce Core
    // instances. The resolver is lazy: a page that never opens a feature
    // section never builds the gateway.
    $commerceWorkspace=new Workspace($commerceCore,static function(){
        return backend()->services()->get('commerce.api');
    });
    if (isset($_GET['gallery_thumb']) && is_string($_GET['file'] ?? null) && $_GET['file'] !== '') {
        while (ob_get_level()) ob_end_clean();
        $galleryService = new \WebEngine\Backend\Commerce\Media\GalleryAssetService(
            $commerceWorkspace->galleryReferenceDirectory(),
            method_exists($commerceCore, 'mediaDirectory') ? $commerceCore->mediaDirectory() : ($commerceWorkspace->coreRoot() . '/includes/cache/commerce-media'),
            $commerceWorkspace->coreRoot() . '/templates/default/img/items'
        );
        $galleryService->stream((string)$_GET['file']);
    }
    if (isset($_GET['gallery_api'])) {
        while (ob_get_level()) ob_end_clean();
        try {
            $galleryService = new \WebEngine\Backend\Commerce\Media\GalleryAssetService(
                $commerceWorkspace->galleryReferenceDirectory(),
                method_exists($commerceCore, 'mediaDirectory') ? $commerceCore->mediaDirectory() : ($commerceWorkspace->coreRoot() . '/includes/cache/commerce-media'),
                $commerceWorkspace->coreRoot() . '/templates/default/img/items'
            );
            $cat = isset($_GET['category']) && is_numeric($_GET['category']) ? (int)$_GET['category'] : null;
            $coll = isset($_GET['collection']) && is_string($_GET['collection']) ? trim($_GET['collection']) : null;
            $q = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : null;
            $limit = isset($_GET['limit']) && is_numeric($_GET['limit']) ? (int)$_GET['limit'] : 60;
            $offset = isset($_GET['offset']) && is_numeric($_GET['offset']) ? (int)$_GET['offset'] : 0;
            $result = $galleryService->search($cat, $coll, $q, $limit, $offset);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($result, JSON_UNESCAPED_SLASHES);
        } catch (\Throwable $galleryErr) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(500);
            echo json_encode(['error' => $galleryErr->getMessage(), 'items' => [], 'total' => 0], JSON_UNESCAPED_SLASHES);
        }
        exit;
    }
    if (isset($_GET['catalog_preview'])) {
        // The catalogue editor asks what an unsaved draft would look like.
        //
        // This is a reader and nothing else: it writes no record, allocates
        // no serial, moves no inventory and charges nobody. The guard above
        // has already proved the caller is an elevated administrator and
        // that the request carries this page's security token, because the
        // editor posts it the same way it posts every other form.
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json; charset=utf-8');
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                throw new DomainException('Submit this action using its administration form.');
            }
            $catalogWorkspace = new \WebEngine\Backend\Commerce\Admin\GlobalCatalogWorkspace($commerceCore, static function () {
                return backend()->services()->get('commerce.api');
            });
            $catalogPreviewInput = $_POST;
            echo require __DIR__ . '/commerce_core/catalog-preview.php';
        } catch (DomainException $previewError) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => $previewError->getMessage()], JSON_UNESCAPED_SLASHES);
        } catch (Throwable $previewError) {
            \WebEngine\Backend\Support\ErrorHandler::report($previewError, 'commerce.catalog_preview', 'admin', 'COMMERCE_CATALOG_PREVIEW_FAILED');
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'The catalogue preview is unavailable.'], JSON_UNESCAPED_SLASHES);
        }
        exit;
    }
    if (isset($_GET['battlepass_preview'])) {
        // The BattlePass editor asks what an unsaved reward would look like
        // on the player page.
        //
        // This is a reader and nothing else: it writes no record, allocates
        // no serial, moves no inventory and charges nobody. The guard above
        // has already proved the caller is an elevated administrator and
        // that the request carries this page's security token, because the
        // editor posts it the same way it posts every other form.
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json; charset=utf-8');
        // The preview is a reader, and it can take a moment when it resolves a
        // reward against a remote database. The session is released before
        // that work: a page that asks the server a question must never hold
        // the session lock while the administrator saves the form.
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                throw new DomainException('Submit this action using its administration form.');
            }
            $battlepassPreviewReward = json_decode((string)($_POST['battlepass_reward'] ?? ''), true);
            if (!is_array($battlepassPreviewReward)) {
                throw new DomainException('The reward to preview could not be read.');
            }
            $battlepassPreviewApplication = backend()->services()->get('commerce.battlepass-application');
            $battlepassPreview = $battlepassPreviewApplication->previewRewardTooltip($battlepassPreviewReward);
            echo json_encode(['ok' => true, 'reward' => $battlepassPreview], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (DomainException $previewError) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => $previewError->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $previewError) {
            \WebEngine\Backend\Support\ErrorHandler::report($previewError, 'commerce.battlepass_preview', 'admin', 'COMMERCE_BATTLEPASS_PREVIEW_FAILED');
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'The reward preview is unavailable.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }
    $commerceFeatureEditor = Workspace::FEATURE_EDITORS[$commerceTab] ?? null;
    $commerceCentralAction = in_array($_POST['commerce_action'] ?? null, ['bulk_clear'], true);
    if (($_SERVER['REQUEST_METHOD']??'GET')==='POST' && ($commerceFeatureEditor === null || $commerceCentralAction)) {
        try {
            $commerceNotice=$commerceWorkspace->dispatch($_POST,$_FILES,$commerceActor,(string)($_SERVER['REMOTE_ADDR']??''));
        } catch (Throwable $postError) {
            if (!$postError instanceof DomainException || $postError->getPrevious() !== null) \WebEngine\Backend\Support\ErrorHandler::report($postError,'commerce.core','admin','COMMERCE_ADMIN_ACTION_FAILED');
            $commerceError = $postError instanceof DomainException ? $postError->getMessage()
                : ($postError instanceof CommerceCoreException ? $postError->playerMessage() : null);
            $commerceError = $commerceError ?? 'The requested Commerce Core operation could not be completed. Check your inputs and database connection.';
        }
    }
    $commerceData=$commerceWorkspace->view($commerceTab,$_GET);
    if ($commerceTab === 'recipes' && ($_POST['commerce_action'] ?? null) === 'save_recipe') {
        if ($commerceError === null && isset($commerceNotice['recipe']) && is_array($commerceNotice['recipe'])) {
            $commerceData['recipe'] = $commerceNotice['recipe'];
        }
    }
    $commerceData['settings_source']='saved';
    if (isset($commerceNotice['settings']) && is_array($commerceNotice['settings'])) {
        $commerceData['settings']=$commerceNotice['settings'];
        if (in_array($_POST['commerce_action']??null,['auto_detect','validate_settings'],true)) {
            $commerceData['settings_source']='preview';
        }
    }
    if (isset($commerceNotice['validation']) && is_array($commerceNotice['validation'])) {
        $commerceData['validation']=$commerceNotice['validation'];
    }
    if (isset($commerceNotice['auto_detect']) && is_array($commerceNotice['auto_detect'])) {
        $commerceData['auto_detect']=$commerceNotice['auto_detect'];
    }
    if (isset($commerceNotice['serial_review']) && is_array($commerceNotice['serial_review'])) {
        $commerceData['serial_review']=$commerceNotice['serial_review'];
    }
} catch (Throwable $error) {
    if (isset($_GET['gallery_api'])) {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
        echo json_encode(['error' => $error->getMessage(), 'items' => [], 'total' => 0], JSON_UNESCAPED_SLASHES);
        exit;
    }
    if (isset($_GET['gallery_thumb'])) {
        while (ob_get_level()) ob_end_clean();
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Thumbnail stream error: ' . $error->getMessage();
        exit;
    }
    if (!$error instanceof DomainException) \WebEngine\Backend\Support\ErrorHandler::report($error,'commerce.core','admin','COMMERCE_ADMIN_FAILED');
    // An administrator must see the real cause. The generic text sent them to
    // the Core setup, which is not where a missing commerce contract lives:
    // that contract is imported from Server Modes, Universal website draft.
    $commerceError=$error instanceof DomainException?$error->getMessage()
        : ('Commerce Core data is unavailable ('.get_class($error).'): '.$error->getMessage().' The cause was recorded as COMMERCE_ADMIN_FAILED.');
}
if ($commerceTab === 'recipes' && ($_POST['commerce_action'] ?? null) === 'save_recipe' && $commerceError !== null && is_string($_POST['recipe'] ?? null) && strlen($_POST['recipe']) <= 524288) {
    // Keep a bounded failed definition even when the subsequent view read is unavailable.
    $commerceData['recipe_draft_json'] = $_POST['recipe'];
}
require __DIR__.'/commerce_core/workspace.php';
