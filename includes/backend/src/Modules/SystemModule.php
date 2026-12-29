<?php
declare(strict_types=1);
namespace WebEngine\Backend\Modules;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Kernel;
final class SystemModule implements ModuleInterface
{
    public function manifest(): array { return ['id' => 'system', 'name' => 'System & identity', 'version' => '1.0.0', 'api_version' => 1, 'required' => true, 'depends' => [], 'description' => 'Health, session identity, module administration and API contract.']; }
    public function register(Kernel $k): void
    {
        $r = $k->router();
        $r->add('GET', '/admin/api-policy', static function () use ($k): Response {
            return Response::data($k->omniversalSdk()->apiPolicy()->snapshot());
        }, 'admin');
        $r->add('PUT', '/admin/api-policy', static function (Request $request) use ($k): Response {
            $proxies = $request->data['trusted_proxies'] ?? null;
            if (!is_array($proxies) || array_values($proxies) !== $proxies) throw new \WebEngine\Backend\Http\Exception(422, 'Trusted proxies must be a list of IP addresses.');
            try {
                $result = $k->omniversalSdk()->apiPolicy()->replace(
                    $request->boolean('enabled'), $request->int('max_body_bytes', 1024, 10485760),
                    $request->int('requests_per_minute', 1, 100000), $request->boolean('shared_connections'),
                    $proxies, $request->string('revision'), $k->identity()->user()['username']
                );
            } catch (\DomainException $error) {
                throw new \WebEngine\Backend\Http\Exception(422, $error->getMessage(), [], $error);
            }
            return Response::data($result);
        }, 'admin', ['enabled'=>'boolean', 'max_body_bytes'=>'integer', 'requests_per_minute'=>'integer', 'shared_connections'=>'boolean', 'trusted_proxies'=>'array', 'revision'=>'string']);
        $r->add('GET', '/admin/news-settings', static function () use ($k): Response {
            $actor = $k->identity()->user()['username'];
            $admins = (array)($k->config()->legacy()['admins'] ?? []);
            if (!\WebEngine\Backend\Security\AdminPolicy::isOwner($admins, $actor)) {
                throw new \WebEngine\Backend\Http\Exception(403, 'Only the website owner can access news publishing settings.');
            }
            return Response::data($k->omniversalSdk()->newsSettings()->snapshot());
        }, 'admin');
        $r->add('PUT', '/admin/news-settings', static function (Request $request) use ($k): Response {
            $actor = $k->identity()->user()['username'];
            $admins = (array)($k->config()->legacy()['admins'] ?? []);
            if (!\WebEngine\Backend\Security\AdminPolicy::isOwner($admins, $actor)) {
                throw new \WebEngine\Backend\Http\Exception(403, 'Only the website owner can change news publishing settings.');
            }
            try {
                $result = $k->omniversalSdk()->newsSettings()->replace(
                    $request->boolean('active'),
                    $request->int('news_expanded', 0, 100),
                    $request->int('news_list_limit', 1, 100),
                    $request->boolean('news_short'),
                    $request->int('news_short_char_limit', 10, 2000),
                    $request->string('revision'),
                    $actor
                );
            } catch (\DomainException $error) {
                throw new \WebEngine\Backend\Http\Exception(422, $error->getMessage(), [], $error);
            }
            return Response::data($result);
        }, 'admin', ['active'=>'boolean', 'news_expanded'=>'integer', 'news_list_limit'=>'integer', 'news_short'=>'boolean', 'news_short_char_limit'=>'integer', 'revision'=>'string']);
        DownloadSettingsRoutes::register($r, $k->identity(), $k->config(), static function () use ($k) {
            return $k->omniversalSdk()->downloadSettings();
        });
        $r->add('GET', '/admin/ranking-settings', static function () use ($k): Response {
            $actor = $k->identity()->user()['username'];
            $admins = (array)($k->config()->legacy()['admins'] ?? []);
            if (!\WebEngine\Backend\Security\AdminPolicy::isOwner($admins, $actor)) {
                throw new \WebEngine\Backend\Http\Exception(403, 'Only the website owner can access rankings settings.');
            }
            return Response::data($k->omniversalSdk()->rankingSettings()->snapshot());
        }, 'admin');
        $r->add('PUT', '/admin/ranking-settings', static function (Request $request) use ($k): Response {
            $actor = $k->identity()->user()['username'];
            $admins = (array)($k->config()->legacy()['admins'] ?? []);
            if (!\WebEngine\Backend\Security\AdminPolicy::isOwner($admins, $actor)) {
                throw new \WebEngine\Backend\Http\Exception(403, 'Only the website owner can change rankings settings.');
            }
            $defaultRanking = isset($request->data['default_ranking']) && is_string($request->data['default_ranking'])
                ? trim($request->data['default_ranking']) : '';
            $allowedChoices = isset($request->data['allowed_choices']) && is_array($request->data['allowed_choices'])
                ? $request->data['allowed_choices'] : [];
            try {
                $result = $k->omniversalSdk()->rankingSettings()->replace(
                    $request->boolean('active'),
                    $defaultRanking,
                    $request->string('revision'),
                    $actor,
                    $allowedChoices
                );
            } catch (\DomainException $error) {
                throw new \WebEngine\Backend\Http\Exception(422, $error->getMessage(), [], $error);
            }
            return Response::data($result);
        }, 'admin', ['active'=>'boolean', 'default_ranking'=>'string', 'revision'=>'string']);
        $r->add('GET', '/admin/email-settings', static function () use ($k): Response {
            $actor = $k->identity()->user()['username'];
            $admins = (array)($k->config()->legacy()['admins'] ?? []);
            if (!\WebEngine\Backend\Security\AdminPolicy::isOwner($admins, $actor)) {
                throw new \WebEngine\Backend\Http\Exception(403, 'Only the website owner can access email settings.');
            }
            return Response::data($k->omniversalSdk()->emailSettings()->snapshot());
        }, 'admin');
        $r->add('PUT', '/admin/email-settings', static function (Request $request) use ($k): Response {
            $actor = $k->identity()->user()['username'];
            $admins = (array)($k->config()->legacy()['admins'] ?? []);
            if (!\WebEngine\Backend\Security\AdminPolicy::isOwner($admins, $actor)) {
                throw new \WebEngine\Backend\Http\Exception(403, 'Only the website owner can change email settings.');
            }
            $smtpPass = isset($request->data['smtp_pass']) && is_string($request->data['smtp_pass'])
                ? $request->data['smtp_pass'] : null;
            $clearPass = isset($request->data['clear_pass']) && in_array($request->data['clear_pass'], [true, 1, '1'], true);
            try {
                $result = $k->omniversalSdk()->emailSettings()->replace(
                    $request->boolean('active'),
                    $request->string('send_from'),
                    $request->string('send_name'),
                    $request->boolean('smtp_active'),
                    $request->string('smtp_host'),
                    $request->int('smtp_port', 1, 65535),
                    $request->string('smtp_user'),
                    $smtpPass,
                    $clearPass,
                    $request->string('revision'),
                    $actor
                );
            } catch (\DomainException $error) {
                throw new \WebEngine\Backend\Http\Exception(422, $error->getMessage(), [], $error);
            }
            return Response::data($result);
        }, 'admin', ['active'=>'boolean', 'send_from'=>'string', 'send_name'=>'string', 'smtp_active'=>'boolean', 'smtp_host'=>'string', 'smtp_port'=>'integer', 'smtp_user'=>'string', 'revision'=>'string']);
        $r->add('GET', '/admin/website-settings', static function () use ($k): Response {
            $actor = $k->identity()->user()['username'];
            $admins = (array)($k->config()->legacy()['admins'] ?? []);
            if (!\WebEngine\Backend\Security\AdminPolicy::isOwner($admins, $actor)) {
                throw new \WebEngine\Backend\Http\Exception(403, 'Only the website owner can access website settings.');
            }
            return Response::data($k->omniversalSdk()->websiteSettings()->snapshot());
        }, 'admin');
        $r->add('PUT', '/admin/website-settings', static function (Request $request) use ($k): Response {
            $actor = $k->identity()->user()['username'];
            $admins = (array)($k->config()->legacy()['admins'] ?? []);
            if (!\WebEngine\Backend\Security\AdminPolicy::isOwner($admins, $actor)) {
                throw new \WebEngine\Backend\Http\Exception(403, 'Only the website owner can change website settings.');
            }
            try {
                $result = $k->omniversalSdk()->websiteSettings()->replace(
                    $request->data,
                    $request->string('revision'),
                    $actor
                );
            } catch (\DomainException $error) {
                throw new \WebEngine\Backend\Http\Exception(422, $error->getMessage(), [], $error);
            }
            return Response::data($result);
        }, 'admin', ['revision'=>'string']);
        $r->add('POST', '/admin/autodraft/commerce', static function (Request $request) use ($k): Response {
            try {
                $contract=\WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory::stageLegacy(
                    $k->config(),$k->omniversalSdk()->itemCommerce()->settings(),$request->string('revision'));
            } catch (\DomainException $error) { throw new \WebEngine\Backend\Http\Exception(422,$error->getMessage(),[],$error); }
            $k->logger()->audit('autodraft.commerce',$k->identity()->user()['username'],'game_autodraft');
            return Response::data(['contract'=>$contract,'revision'=>$k->autoDraft()->revision(),'active_changed'=>false]);
        }, 'admin', ['revision'=>'string']);
        $r->add('POST', '/admin/autodraft/autoconfigure', static function (Request $request) use ($k): Response {
            $overrides = $request->data['mappings'] ?? [];
            if (!is_array($overrides)) throw new \WebEngine\Backend\Http\Exception(422, 'Submit valid mapping corrections.');
            try {
                $runtime = $k->autoDraft(); $revision = $request->string('revision');
                if (!hash_equals($runtime->revision(),$revision)) throw new \DomainException('Configuration changed. Reload before AutoConfigure.');
                $stored = $k->config()->json('webengine');
                $existing = $stored['game_autodraft']['draft'] ?? $stored['game_autodraft']['active'] ?? null;
                $fetch = $runtime->metadataFetcher($k->connections());
                $result = (new \WebEngine\Backend\Game\UniversalDraftCreator())->autoConfigure(
                    ['MuOnline'=>$fetch('MuOnline'),'Me_MuOnline'=>$fetch('Me_MuOnline')],$k->config()->legacy(),
                    is_array($GLOBALS['custom'] ?? null) ? $GLOBALS['custom'] : [],$existing,$overrides);
                if ($result['complete']) $runtime->stage($result['contract'],$revision);
            } catch (\DomainException $error) { throw new \WebEngine\Backend\Http\Exception(422,$error->getMessage(),[],$error); }
            $k->logger()->audit('autodraft.autoconfigure',$k->identity()->user()['username'],'game_autodraft',['complete'=>$result['complete']]);
            return Response::data($result + ['revision'=>$runtime->revision()]);
        }, 'admin', ['revision'=>'string','mappings'=>'object']);
        $r->add('POST', '/admin/autodraft/create', static function (Request $request) use ($k): Response {
            if (!is_array($request->data['behavior'] ?? null) || !is_array($request->data['mappings'] ?? [])) throw new \WebEngine\Backend\Http\Exception(422, 'Submit reviewed behavior and mapping overrides.');
            try {
                $runtime = $k->autoDraft();
                $revision = $request->string('revision');
                if (!hash_equals($runtime->revision(), $revision)) throw new \DomainException('Configuration changed. Reload before discovery.');
                $fetch = $runtime->metadataFetcher($k->connections());
                $metadata = ['MuOnline'=>$fetch('MuOnline'), 'Me_MuOnline'=>$fetch('Me_MuOnline')];
                $result = (new \WebEngine\Backend\Game\UniversalDraftCreator())->create($metadata, $k->config()->legacy(), $request->data['behavior'], $request->data['mappings'] ?? []);
                if ($result['complete']) $runtime->stage($result['contract'], $revision);
            } catch (\DomainException $error) { throw new \WebEngine\Backend\Http\Exception(422, $error->getMessage(), [], $error); }
            $k->logger()->audit('autodraft.create', $k->identity()->user()['username'], 'game_autodraft', ['complete'=>$result['complete']]);
            return Response::data($result + ['revision'=>$runtime->revision(), 'active_changed'=>false]);
        }, 'admin', ['behavior'=>'object', 'mappings'=>'object', 'revision'=>'string']);
        $r->add('PUT', '/admin/autodraft', static function (Request $request) use ($k): Response {
            if (!is_array($request->data['contract'] ?? null)) throw new \WebEngine\Backend\Http\Exception(422, 'Submit a complete runtime contract.');
            try {
                $runtime = $k->autoDraft();
                $runtime->stage($request->data['contract'], $request->string('revision'));
            } catch (\DomainException $error) { throw new \WebEngine\Backend\Http\Exception(422, $error->getMessage(), [], $error); }
            $k->logger()->audit('autodraft.stage', $k->identity()->user()['username'], 'game_autodraft');
            return Response::data(['revision'=>$runtime->revision(), 'active_changed'=>false]);
        }, 'admin', ['contract'=>'object', 'revision'=>'string']);
        $r->add('GET', '/admin/autodraft', static function () use ($k): Response {
            $runtime = $k->autoDraft();
            return Response::data(['enabled'=>$runtime->enabled(), 'active'=>$runtime->enabled() ? $runtime->active() : null, 'draft'=>$k->config()->json('webengine')['game_autodraft']['draft'] ?? null, 'revision'=>$runtime->revision(),
                'removal_ready'=>false, 'remaining_dependencies'=>['Legacy migration and Kayito pending account-addon discovery still use deployed adapter catalogs.', 'Repository-wide behavior/commerce consumer parity and file-deletion tests are not complete.'],
                'standalone_workflows'=>['runtime'=>true, 'creator'=>true, 'admin_editor'=>true, 'installer'=>true]]);
        }, 'admin');
        $r->add('POST', '/admin/autodraft/migrate', static function (Request $request) use ($k): Response {
            $revision = $request->string('revision');
            try {
                $runtime = $k->autoDraft();
                if (!hash_equals($runtime->revision(), $revision)) throw new \DomainException('Configuration changed. Reload before migrating.');
                $contract = $k->serverModes()->exportAutoDraft();
                $runtime->stage($contract, $revision);
            } catch (\DomainException $error) { throw new \WebEngine\Backend\Http\Exception(422, $error->getMessage(), [], $error); }
            $k->logger()->audit('autodraft.migrate', $k->identity()->user()['username'], 'game_autodraft');
            return Response::data(['draft'=>$contract, 'revision'=>$runtime->revision(), 'active_changed'=>false]);
        }, 'admin', ['revision'=>'string']);
        $r->add('POST', '/admin/autodraft/check', static function () use ($k): Response {
            try { return Response::data($k->autoDraft()->check($k->autoDraft()->metadataFetcher($k->connections()))); }
            catch (\DomainException $error) { throw new \WebEngine\Backend\Http\Exception(422, $error->getMessage(), [], $error); }
        }, 'admin');
        $r->add('POST', '/admin/autodraft/activate', static function (Request $request) use ($k): Response {
            if (!$request->boolean('confirm')) throw new \WebEngine\Backend\Http\Exception(422, 'Review the runtime contract before activation.');
            try {
                $runtime = $k->autoDraft();
                $runtime->activate($request->string('revision'), $runtime->metadataFetcher($k->connections()));
            } catch (\DomainException $error) { throw new \WebEngine\Backend\Http\Exception(422, $error->getMessage(), [], $error); }
            $k->logger()->audit('autodraft.activate', $k->identity()->user()['username'], 'game_autodraft');
            return Response::data(['enabled'=>true, 'revision'=>$runtime->revision(), 'applies'=>'next request']);
        }, 'admin', ['revision'=>'string', 'confirm'=>'boolean']);
        $r->add('POST', '/admin/autodraft/deactivate', static function (Request $request) use ($k): Response {
            if (!$request->boolean('confirm')) throw new \WebEngine\Backend\Http\Exception(422, 'Confirm rollback to the preserved legacy configuration.');
            try { $k->autoDraft()->deactivate($request->string('revision')); }
            catch (\DomainException $error) { throw new \WebEngine\Backend\Http\Exception(422, $error->getMessage(), [], $error); }
            $k->logger()->audit('autodraft.deactivate', $k->identity()->user()['username'], 'game_autodraft');
            return Response::data(['enabled'=>false, 'revision'=>$k->autoDraft()->revision(), 'applies'=>'next request']);
        }, 'admin', ['revision'=>'string', 'confirm'=>'boolean']);
        $r->add('GET', '/health', static function (): Response { return Response::data(['status' => 'ok', 'api_version' => 'v1', 'database_checked' => false]); });
        LoginRoutes::registerSession($r, $k->identity());
        $r->add('GET', '/me', static function () use ($k): Response { return Response::data($k->identity()->user()); }, 'session');
        // Both inventories are read-only: a registered backend member and a website feature are always active.
        $r->add('GET', '/admin/modules', static function () use ($k): Response { return Response::data(['backend' => $k->modules()->all(), 'website' => $k->legacyModules()]); }, 'admin');
        $r->add('GET', '/admin/server-modes', static function () use ($k): Response {
            $modes = $k->serverModes();
            return Response::data(['profiles'=>$modes->profiles(), 'active'=>$modes->active(), 'revision'=>$modes->revision()]);
        }, 'admin');
        $r->add('POST', '/admin/server-modes/autodraft', static function (Request $request) use ($k): Response {
            $id = $request->string('id'); $name = $request->string('name');
            $revision = $request->string('revision');
            $base = $request->optionalString('base', '') ?? '';
            $notes = $request->optionalString('notes', '') ?? '';
            $modes = $k->serverModes();
            try {
                $result = $modes->createAutoDraft($id, $name, $modes->metadataFetcher($k->connections()), $base, $notes, $revision);
            } catch (\DomainException $error) {
                throw new \WebEngine\Backend\Http\Exception(422, $error->getMessage(), [], $error);
            }
            $k->logger()->audit('server_mode.autodraft', $k->identity()->user()['username'], $id, ['base'=>$result['base'], 'saved'=>$result['saved'], 'complete'=>$result['complete']]);
            return Response::data($result);
        }, 'admin', ['id'=>'string', 'name'=>'string', 'revision'=>'string', 'base'=>'string', 'notes'=>'string']);
        // Registered backend modules are always active: the registry is a read-only inventory.
        $r->add('GET', '/admin/modules/family', static function () use ($k): Response {
            return Response::data(['members' => $k->modules()->familyMembers()]);
        }, 'admin');
        $r->add('GET', '/openapi', static function () use ($k): Response { return new Response(\WebEngine\Backend\Http\OpenApi::generate($k->router())); });
    }
}
