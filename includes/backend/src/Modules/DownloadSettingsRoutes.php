<?php
declare(strict_types=1);
namespace WebEngine\Backend\Modules;

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Http\Router;
use WebEngine\Backend\Omniversal\DownloadSettingsInterface;
use WebEngine\Backend\Security\AdminPolicy;
use WebEngine\Backend\Security\SessionIdentity;

/** Shared production routes: executable without Kernel or the legacy CMS bootstrap. */
final class DownloadSettingsRoutes
{
    public static function register(Router $router, SessionIdentity $identity, Repository $config, callable $factory): void
    {
        $owner = static function () use ($identity, $config): string {
            $actor = (string)($identity->user()['username'] ?? '');
            if ($actor === '' || !AdminPolicy::isOwner((array)($config->legacy()['admins'] ?? []), $actor)) {
                throw new Exception(403, 'Only the website owner can access download library settings.');
            }
            return $actor;
        };
        $service = static function () use ($factory): DownloadSettingsInterface {
            $settings = $factory();
            if (!$settings instanceof DownloadSettingsInterface) throw new \LogicException('Invalid download settings service.');
            return $settings;
        };
        $router->add('GET', '/admin/download-settings', static function () use ($owner, $service): Response {
            $owner();
            return Response::data($service()->snapshot());
        }, 'admin');
        $router->add('PUT', '/admin/download-settings', static function (Request $request) use ($owner, $service): Response {
            $actor = $owner();
            try {
                $result = $service()->replace($request->boolean('active'), $request->boolean('show_client_downloads'),
                    $request->boolean('show_patch_downloads'), $request->boolean('show_tool_downloads'),
                    $request->boolean('show_apk_downloads'), $request->string('revision'), $actor);
            } catch (\DomainException $error) {
                throw new Exception(422, $error->getMessage(), [], $error);
            }
            return Response::data($result);
        }, 'admin', ['active'=>'boolean','show_client_downloads'=>'boolean','show_patch_downloads'=>'boolean',
            'show_tool_downloads'=>'boolean','show_apk_downloads'=>'boolean','revision'=>'string']);
    }
}
