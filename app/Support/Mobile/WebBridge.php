<?php

namespace App\Support\Mobile;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs a web route's controller action for the mobile app, as the signed-in API user.
 *
 * The mobile app never re-implements business rules: saving a PO, approving a GRN, booking cutting,
 * posting a receipt ... all go through the very same controller method the web form posts to, with the
 * same validation, permissions, stock and voucher logic. Only the response is translated:
 *   - a redirect with "success"           → 200 {message, target:{route, params}}
 *   - a redirect with "error" / errors    → 422 {message, errors}
 *   - a validation exception              → 422 (Laravel's normal JSON)
 *   - a view (GET pages)                  → its data, for the mobile presenters to shape
 *   - JSON / files                        → passed through
 */
class WebBridge
{
    /** Permission the web route asks for (its check.permission middleware), or null. */
    public static function permissionOf(Route $route): ?string
    {
        foreach ($route->gatherMiddleware() as $m) {
            if (is_string($m) && str_starts_with($m, 'check.permission:')) return substr($m, strlen('check.permission:'));
        }
        return null;
    }

    public static function route(string $name): Route
    {
        $route = RouteFacade::getRoutes()->getByName($name);
        abort_unless($route, 404, "Unknown action {$name}.");
        return $route;
    }

    /**
     * @return array{response: mixed, status:int, message:?string, errors:?array, target:?array, view:?View}
     */
    public static function call(string $routeName, array $params = [], array $input = [], array $files = [], ?string $method = null): array
    {
        $route = self::route($routeName);
        $user = auth()->user();
        abort_unless($user, 401, 'Please sign in again.');
        if ($perm = self::permissionOf($route)) {
            abort_unless($user->can($perm), 403, 'You do not have permission to perform this action.');
        }

        $method = strtoupper($method ?: collect($route->methods())->first(fn($m) => $m !== 'HEAD'));
        $url = route($routeName, $params, false);
        $orig = app('request');

        $sub = Request::create($url, $method, $method === 'GET' ? $input : [], [], [], [
            'HTTP_ACCEPT' => 'text/html', 'HTTP_X_MOBILE_BRIDGE' => '1', 'REMOTE_ADDR' => $orig->ip(),
        ]);
        if ($method !== 'GET') $sub->request->replace($input);
        foreach ($files as $k => $f) $sub->files->set($k, $f);
        $sub->setUserResolver(fn() => $user);

        // a throw-away session, so redirect()->with() / back() work and we can read the flash afterwards
        $session = app('session')->driver('array');
        $session->flush();
        $session->start();
        $sub->setLaravelSession($session);
        $redirector = app('redirect');
        $redirector->setSession($session);

        $route = clone $route;
        $route->bind($sub);
        $sub->setRouteResolver(fn() => $route);

        app()->instance('request', $sub);
        Facade::clearResolvedInstance('request');
        app('url')->setRequest($sub);

        // run as the web guard, like the browser: guard-aware code (e.g. Role::findById) looks up the "web" guard's records
        $prevGuard = auth()->getDefaultDriver();
        auth()->shouldUse('web');
        auth()->guard('web')->setUser($user);

        try {
            // route-model binding (e.g. roles/{role}), as the SubstituteBindings middleware would do
            app('router')->substituteBindings($route);
            \Illuminate\Routing\ImplicitRouteBinding::resolveForRoute(app(), $route);
            [$class, $action] = explode('@', $route->getActionName());
            $controller = app($class);
            $args = array_filter($route->parameters(), fn($v) => $v !== null);
            $response = app()->call([$controller, $action], $args);
        } finally {
            auth()->shouldUse($prevGuard);
            app()->instance('request', $orig);
            Facade::clearResolvedInstance('request');
            app('url')->setRequest($orig);
        }

        return self::translate($response, $session);
    }

    private static function translate($response, $session): array
    {
        $out = ['response' => $response, 'status' => 200, 'message' => null, 'errors' => null, 'target' => null, 'view' => null];

        if ($response instanceof View) { $out['view'] = $response; return $out; }
        if (is_object($response) && method_exists($response, 'render') && !$response instanceof Response) {
            $out['view'] = $response; return $out;
        }
        if ($response instanceof RedirectResponse) {
            $bag = $session->get('errors');
            $errors = $bag instanceof ViewErrorBag ? $bag->getBag('default') : ($bag instanceof MessageBag ? $bag : null);
            $error = $session->get('error');
            if ($errors && $errors->isNotEmpty()) {
                $out['status'] = 422; $out['errors'] = $errors->toArray(); $out['message'] = $errors->first();
            } elseif ($error) {
                $out['status'] = 422; $out['message'] = is_string($error) ? $error : 'Could not complete the action.';
            } else {
                $out['message'] = $session->get('success') ?: ($session->get('status') ?: 'Done.');
                if (is_array($warn = $session->get('import_errors')) && $warn) $out['warnings'] = array_values($warn);
                $out['target'] = self::targetOf($response->getTargetUrl());
            }
            return $out;
        }
        if ($response instanceof JsonResponse) {
            $out['status'] = $response->getStatusCode();
            $data = $response->getData(true);
            $out['message'] = is_array($data) ? ($data['message'] ?? null) : null;
            if ($out['status'] >= 400 && is_array($data)) $out['errors'] = $data['errors'] ?? null;
            return $out;
        }
        if ($response instanceof Response) {
            $out['status'] = $response->getStatusCode();
            return $out;
        }
        return $out;
    }

    /** Which web page a redirect points at: route name + parameters, so the app can open the same record. */
    public static function targetOf(string $url): ?array
    {
        try {
            $path = parse_url($url, PHP_URL_PATH) ?: '/';
            $match = RouteFacade::getRoutes()->match(Request::create($path, 'GET'));
            return ['route' => $match->getName(), 'params' => $match->parameters()];
        } catch (\Throwable $e) {
            return null;
        }
    }
}
