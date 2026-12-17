<?php

namespace App\Support\Mobile;

/** Every module the mobile app offers, in the order of the web sidebar. */
class Registry
{
    public const GROUPS = ['Purchase', 'Production', 'Sales', 'Finance', 'Reports', 'Parties', 'Catalog', 'Accounts', 'System'];

    /** @var array<string, Module>|null */
    private static ?array $modules = null;

    public static function classes(): array
    {
        $out = [];
        foreach (glob(__DIR__ . '/Modules/*.php') as $f) $out[] = 'App\\Support\\Mobile\\Modules\\' . basename($f, '.php');
        return $out;
    }

    /** @return array<string, Module> */
    public static function all(): array
    {
        if (self::$modules === null) {
            $list = [];
            foreach (self::classes() as $c) {
                if (!is_subclass_of($c, Module::class) || (new \ReflectionClass($c))->isAbstract()) continue;
                $m = new $c;
                $list[$m->key] = $m;
            }
            uasort($list, fn($a, $b) => [array_search($a->group, self::GROUPS), $a->order ?? 50, $a->title] <=> [array_search($b->group, self::GROUPS), $b->order ?? 50, $b->title]);
            self::$modules = $list;
        }
        return self::$modules;
    }

    public static function get(string $key): Module
    {
        return self::all()[$key] ?? abort(404, 'Unknown module.');
    }

    public static function optionRoutes(): array
    {
        return array_values(array_unique(array_merge(...array_map(fn($m) => $m->optionRoutes, array_values(self::all())))));
    }

    public static function fileRoutes(): array
    {
        return array_values(array_unique(array_merge(...array_map(fn($m) => $m->fileRoutes, array_values(self::all())))));
    }

    /** Which app page a web redirect lands on. */
    public static function targetFor(?string $route, array $params): ?array
    {
        if (!$route) return null;
        foreach (self::all() as $m) {
            if ($m->showRoute === $route) return ['module' => $m->key, 'id' => (int) ($params[$m->idParam] ?? 0) ?: null];
        }
        foreach (self::all() as $m) {
            if (in_array($route, $m->targetRoutes ?? [], true)) {
                $id = $params[$m->idParam] ?? ($params['id'] ?? null);
                return ['module' => $m->key, 'id' => $id ? (int) $id : null];
            }
        }
        foreach (self::all() as $m) {
            if ($m->indexRoute === $route) return ['module' => $m->key, 'id' => null];
        }
        return null;
    }
}
