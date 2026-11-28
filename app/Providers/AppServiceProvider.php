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

        $formatUserLabel = function (): string {
            $user = auth()->user();
            if (!$user) {
                return 'User - Système';
            }

            $name = $user->name
                ?? $user->nom_complet
                ?? trim(($user->nom ?? '').' '.($user->prenom ?? ''))
                ?: ($user->email ?? ('ID #' . $user->id));

            return "User - {$name}";
        };

        $buildDescription = function (string $actionText, ?string $permissionDesc, bool $forceActionText) use ($formatUserLabel): string {
            $userLabel = $formatUserLabel();

            if ($forceActionText) {
                return $permissionDesc
                    ? "{$userLabel} a {$actionText} ({$permissionDesc})"
                    : "{$userLabel} a {$actionText}";
            }

            $desc = $permissionDesc ?? $actionText;

            return "{$userLabel} a {$desc}";
        };

        $resolveCentreId = function (?Model $model = null) {
            if ($model && !empty($model->centre_id)) {
                return $model->centre_id;
            }

            if (app()->bound('request') && request()->header('centre')) {
                return request()->header('centre');
            }

            return auth()->user()?->centre_id ?? null;
        };

        $resolveActionContext = function (string $actionText, bool $forceActionText = false) use ($resolvePermissionDesc, $buildDescription): array {
            $permissionDesc = $resolvePermissionDesc();
            $description = $buildDescription($actionText, $permissionDesc, $forceActionText);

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
        Event::listen('eloquent.created: *', function (string $eventName, array $models) use ($ignoredModules, $resolveCentreId, $resolveActionContext) {
            $model = $models[0] ?? null;
            if (!$model instanceof Model) {
                return;
            }

            $module = class_basename($model);
            if (in_array($module, $ignoredModules, true)) {
                return;
            }

            $attributes = collect($model->getAttributes())
                ->except(['password', 'remember_token', 'created_at', 'updated_at'])
                ->all();

            $ctx = $resolveActionContext("créé un élément {$module} #{$model->getKey()}", true);

            ActivityLogSystem::create([
                'centre_id' => $resolveCentreId($model),
                'user_id' => auth()->id(),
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
        Event::listen('eloquent.updated: *', function (string $eventName, array $models) use ($ignoredModules, $resolveCentreId, $resolveActionContext) {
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

            $ctx = $resolveActionContext("modifié un élément {$module} #{$model->getKey()}", true);

            ActivityLogSystem::create([
                'centre_id' => $resolveCentreId($model),
                'user_id' => auth()->id(),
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
        Event::listen('eloquent.deleted: *', function (string $eventName, array $models) use ($ignoredModules, $resolveCentreId, $resolveActionContext) {
            $model = $models[0] ?? null;
            if (!$model instanceof Model) {
                return;
            }

            $module = class_basename($model);
            if (in_array($module, $ignoredModules, true)) {
                return;
            }

            $attributes = collect($model->getOriginal())
                ->except(['password', 'remember_token'])
                ->all();

            $ctx = $resolveActionContext("supprimé un élément {$module} #{$model->getKey()}", true);

            ActivityLogSystem::create([
                'centre_id' => $resolveCentreId($model),
                'user_id' => auth()->id(),
                'category' => 'model',
                'module' => $module,
                'event' => 'deleted',
                'subject_id' => $model->getKey(),
                'route_or_action' => $ctx['route_or_action'],
                'changes' => ['old' => $attributes],
                'meta' => array_merge($ctx['meta'], ['description' => $ctx['description']]),
            ]);
        });

        // 4. Consultations (GET avec @permission_desc)
        Event::listen(RouteMatched::class, function (RouteMatched $event) use ($resolveCentreId, $resolveActionContext, $ignoredModules) {
            $request = $event->request;
            if ($request->method() !== 'GET' || $request->is('api/kpi/*', 'api/activity-logs*')) {
                return;
            }

            $ctx = $resolveActionContext('consulté une ressource', false);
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
                'user_id' => auth()->id(),
                'category' => 'consultation',
                'module' => $module,
                'event' => 'viewed',
                'route_or_action' => $ctx['route_or_action'],
                'meta' => array_merge($ctx['meta'], ['description' => $ctx['description']]),
            ]);
        });

        // 5. Connexions & déconnexions
        Event::listen(Login::class, function (Login $event) use ($resolveCentreId, $resolveActionContext) {
            $ctx = $resolveActionContext('consulté/ouvert sa session (connexion)', true);
            $userName = $event->user->nom_utilisateur ?? $event->user->login ?? ('ID #' . ($event->user->id ?? ''));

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
            $ctx = $resolveActionContext('fermé sa session (déconnexion)', true);
            $userName = $event->user->nom_utilisateur ?? $event->user->login ?? ('ID #' . ($event->user->id ?? ''));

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
