<?php

namespace App\Providers;

use App\Models\ActivityLogSystem;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\Paginator;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use ReflectionMethod;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        ResetPassword::createUrlUsing(function (object $notifiable, string $token) {
            return config('app.frontend_url')."/password-reset/$token?email={$notifiable->getEmailForPasswordReset()}";
        });

        Paginator::useBootstrapFour();

        Carbon::setLocale('fr');

        $ignoredModules = [
            'Activity',
            'ActivityLog',
            'ActivityLogSystem',
            'PersonalAccessToken',
            'Session',
            'Cache',
            'Job',
            'FailedJob',
        ];

        $docDescriptionCache = [];

        $resolveAuthUser = function () {
            if (!app()->bound('request')) {
                return auth()->user();
            }

            $request = request();

            if ($request->user()) {
                return $request->user();
            }

            if ($request->bearerToken()) {
                foreach (['sanctum', 'api'] as $guard) {
                    try {
                        if ($guardUser = auth($guard)->user()) {
                            return $guardUser;
                        }
                    } catch (\Throwable) {
                        // Ignore si le guard n'existe pas
                    }
                }
            }

            return auth()->user();
        };

        $resolvePermissionDesc = function () use (&$docDescriptionCache): ?string {
            if (!app()->bound('request')) {
                return null;
            }

            $actionName = request()->route()?->getActionName();
            if (!$actionName || str_contains($actionName, 'Closure') || !str_contains($actionName, '@')) {
                return null;
            }

            if (array_key_exists($actionName, $docDescriptionCache)) {
                return $docDescriptionCache[$actionName];
            }

            [$controller, $method] = explode('@', $actionName, 2);

            if (!class_exists($controller) || !method_exists($controller, $method)) {
                return $docDescriptionCache[$actionName] = null;
            }

            try {
                $docComment = (new ReflectionMethod($controller, $method))->getDocComment();
                if (!$docComment) {
                    return $docDescriptionCache[$actionName] = null;
                }

                if (preg_match('/@permission_desc\s+(.+)/', $docComment, $matches)) {
                    return $docDescriptionCache[$actionName] = trim($matches[1]);
                }
            } catch (\Throwable) {
                // Ignore reflection errors
            }

            return $docDescriptionCache[$actionName] = null;
        };

        $formatUserLabel = function ($user = null) use ($resolveAuthUser): string {
            $resolvedUser = $user ?? $resolveAuthUser();
            if (!$resolvedUser) {
                return 'User - Système';
            }

            $identifier = trim((string) ($resolvedUser->nom_utilisateur ?? ''))
                ?: trim((string) ($resolvedUser->login ?? ''));

            if ($identifier === '') {
                $identifier = $resolvedUser->email ?? ('ID #' . $resolvedUser->id);
            }

            return "User - {$identifier}";
        };

        $buildDescription = function (string $actionText, ?string $permissionDesc, bool $forceActionText, $user = null) use ($formatUserLabel): string {
            $userLabel = $formatUserLabel($user);

            if ($forceActionText) {
                return $permissionDesc
                    ? "{$userLabel} a {$actionText} ({$permissionDesc})"
                    : "{$userLabel} a {$actionText}";
            }

            $desc = $permissionDesc ?? $actionText;

            return "{$userLabel} a {$desc}";
        };

        $resolveCentreId = function (?Model $model = null) use ($resolveAuthUser) {
            if ($model && !empty($model->centre_id)) {
                return $model->centre_id;
            }

            if (app()->bound('request') && request()->header('centre')) {
                return request()->header('centre');
            }

            return $resolveAuthUser()?->centre_id ?? null;
        };

        $resolveActionContext = function (string $actionText, bool $forceActionText = false, $user = null) use ($resolvePermissionDesc, $buildDescription): array {
            $permissionDesc = $resolvePermissionDesc();
            $description = $buildDescription($actionText, $permissionDesc, $forceActionText, $user);

            if (!app()->bound('request')) {
                return [
                    'route_or_action' => 'console/cli',
                    'description' => $description,
                    'meta' => ['source' => 'cli', 'permission_desc' => $permissionDesc],
                ];
            }

            $request = request();
            $routeName = $request->route()?->getName();
            $actionName = $request->route()?->getActionName();

            return [
                'route_or_action' => $routeName ?: ($request->method().' /'.ltrim($request->path(), '/')),
                'description' => $description,
                'meta' => [
                    'method' => $request->method(),
                    'path' => $request->path(),
                    'controller_action' => $actionName && !str_contains($actionName, 'Closure')
                        ? class_basename($actionName)
                        : null,
                    'permission_desc' => $permissionDesc,
                    'ip' => $request->ip(),
                ],
            ];
        };

        // 1. Créations de modèles
        Event::listen('eloquent.created: *', function (string $eventName, array $models) use ($ignoredModules, $resolveCentreId, $resolveActionContext, $resolveAuthUser) {
            $model = $models[0] ?? null;
            if (!$model instanceof Model) {
                return;
            }

            $module = class_basename($model);
            if (in_array($module, $ignoredModules, true)) {
                return;
            }

            $user = $resolveAuthUser();
            $attributes = collect($model->getAttributes())
                ->except(['password', 'remember_token', 'created_at', 'updated_at'])
                ->all();

            $ctx = $resolveActionContext("créé un élément {$module} #{$model->getKey()}", true, $user);

            ActivityLogSystem::create([
                'centre_id' => $resolveCentreId($model),
                'user_id' => $user?->id,
                'category' => 'model',
                'module' => $module,
                'event' => 'created',
                'subject_id' => $model->getKey(),
                'route_or_action' => $ctx['route_or_action'],
                'changes' => ['new' => $attributes],
                'meta' => array_merge($ctx['meta'], ['description' => $ctx['description']]),
            ]);
        });

        // 2. Modifications de modèles
        Event::listen('eloquent.updated: *', function (string $eventName, array $models) use ($ignoredModules, $resolveCentreId, $resolveActionContext, $resolveAuthUser) {
            $model = $models[0] ?? null;
            if (!$model instanceof Model) {
                return;
            }

            $module = class_basename($model);
            if (in_array($module, $ignoredModules, true)) {
                return;
            }

            $dirty = collect($model->getDirty())
                ->except(['password', 'remember_token', 'updated_at', 'updated_by'])
                ->all();

            if (empty($dirty)) {
                return;
            }

            $changes = [];
            foreach ($dirty as $field => $newValue) {
                $changes[$field] = [
                    'old' => $model->getOriginal($field),
                    'new' => $newValue,
                ];
            }

            $user = $resolveAuthUser();
            $ctx = $resolveActionContext("modifié un élément {$module} #{$model->getKey()}", true, $user);

            ActivityLogSystem::create([
                'centre_id' => $resolveCentreId($model),
                'user_id' => $user?->id,
                'category' => 'model',
                'module' => $module,
                'event' => 'updated',
                'subject_id' => $model->getKey(),
                'route_or_action' => $ctx['route_or_action'],
                'changes' => $changes,
                'meta' => array_merge($ctx['meta'], ['description' => $ctx['description']]),
            ]);
        });

        // 3. Suppressions de modèles
        Event::listen('eloquent.deleted: *', function (string $eventName, array $models) use ($ignoredModules, $resolveCentreId, $resolveActionContext, $resolveAuthUser) {
            $model = $models[0] ?? null;
            if (!$model instanceof Model) {
                return;
            }

            $module = class_basename($model);
            if (in_array($module, $ignoredModules, true)) {
                return;
            }

            $user = $resolveAuthUser();
            $attributes = collect($model->getOriginal())
                ->except(['password', 'remember_token'])
                ->all();

            $ctx = $resolveActionContext("supprimé un élément {$module} #{$model->getKey()}", true, $user);

            ActivityLogSystem::create([
                'centre_id' => $resolveCentreId($model),
                'user_id' => $user?->id,
                'category' => 'model',
                'module' => $module,
                'event' => 'deleted',
                'subject_id' => $model->getKey(),
                'route_or_action' => $ctx['route_or_action'],
                'changes' => ['old' => $attributes],
                'meta' => array_merge($ctx['meta'], ['description' => $ctx['description']]),
            ]);
        });

        // 4. Consultations (GET avec @permission_desc) — enregistrées en fin de requête après authentification par token
        Event::listen(RouteMatched::class, function (RouteMatched $event) use ($resolveCentreId, $resolveActionContext, $resolveAuthUser, $ignoredModules) {
            $request = $event->request;
            if ($request->method() !== 'GET' || $request->is('api/kpi/*', 'api/activity-logs*')) {
                return;
            }

            $this->app->terminating(function () use ($request, $resolveCentreId, $resolveActionContext, $resolveAuthUser, $ignoredModules) {
                $user = $resolveAuthUser();
                if (!$user) {
                    return;
                }

                $ctx = $resolveActionContext('consulté une ressource', false, $user);
                if (empty($ctx['meta']['permission_desc'])) {
                    return;
                }

                $controller = $request->route()?->getController();
                $module = $controller ? str_replace('Controller', '', class_basename($controller)) : 'System';

                if (in_array($module, $ignoredModules, true)) {
                    return;
                }

                ActivityLogSystem::create([
                    'centre_id' => $resolveCentreId(),
                    'user_id' => $user->id,
                    'category' => 'consultation',
                    'module' => $module,
                    'event' => 'viewed',
                    'route_or_action' => $ctx['route_or_action'],
                    'meta' => array_merge($ctx['meta'], ['description' => $ctx['description']]),
                ]);
            });
        });

        // 5. Connexions & déconnexions
        Event::listen(Login::class, function (Login $event) use ($resolveCentreId, $resolveActionContext) {
            $ctx = $resolveActionContext('consulté/ouvert sa session (connexion)', true, $event->user);
            $userName = trim((string) ($event->user->nom_utilisateur ?? ''))
                ?: (trim((string) ($event->user->login ?? '')) ?: ('ID #' . ($event->user->id ?? '')));

            ActivityLogSystem::create([
                'centre_id' => $resolveCentreId(),
                'user_id' => $event->user->id ?? null,
                'category' => 'auth',
                'module' => 'Auth',
                'event' => 'login',
                'subject_id' => $event->user->id ?? null,
                'route_or_action' => $ctx['route_or_action'],
                'meta' => array_merge($ctx['meta'], [
                    'user_id' => $event->user->id ?? null,
                    'description' => "User - {$userName} s'est connecté",
                ]),
            ]);
        });

        Event::listen(Logout::class, function (Logout $event) use ($resolveCentreId, $resolveActionContext) {
            $ctx = $resolveActionContext('fermé sa session (déconnexion)', true, $event->user);
            $userName = trim((string) ($event->user->nom_utilisateur ?? ''))
                ?: (trim((string) ($event->user->login ?? '')) ?: ('ID #' . ($event->user->id ?? '')));

            ActivityLogSystem::create([
                'centre_id' => $resolveCentreId(),
                'user_id' => $event->user->id ?? null,
                'category' => 'auth',
                'module' => 'Auth',
                'event' => 'logout',
                'subject_id' => $event->user->id ?? null,
                'route_or_action' => $ctx['route_or_action'],
                'meta' => array_merge($ctx['meta'], [
                    'user_id' => $event->user->id ?? null,
                    'description' => "User - {$userName} s'est déconnecté",
                ]),
            ]);
        });
    }
}
