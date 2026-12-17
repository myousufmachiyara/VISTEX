<?php

namespace App\Support\Mobile\Modules;

use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;
use Spatie\Permission\Models\{Permission, Role};

/** Roles and their permissions (web: Roles page). */
class Roles extends Module
{
    public string $key = 'roles';
    public string $title = 'Roles & Permissions';
    public string $icon = 'admin';
    public string $group = 'System';
    public int $order = 10;
    public ?string $perm = 'user_roles.index';
    public ?string $indexRoute = 'roles.index';

    public function items(array $data, Request $r): iterable { return $data['roles'] ?? []; }
    public function row($r): array { return ['id' => $r->id, 'title' => $r->name, 'subtitle' => $r->permissions()->count() . ' permissions', 'meta' => $r->users()->count() . ' users']; }
    public function detailWithoutRoute(): bool { return true; }

    public function detail(array $data, int $id): array
    {
        $role = Role::with('permissions')->findOrFail($id);
        $by = $role->permissions->pluck('name')->groupBy(fn($p) => explode('.', $p)[0]);
        $rows = $by->map(fn($ps, $mod) => [str_replace('_', ' ', ucfirst($mod)), $ps->map(fn($p) => explode('.', $p, 2)[1] ?? $p)->implode(', ')])->values()->all();
        return ['title' => $role->name, 'subtitle' => $role->permissions->count() . ' permissions',
            'sections' => [Ui::table('Permissions', ['Module', 'Allowed'], $rows)]];
    }

    public function actions(array $data, int $id): array
    {
        return [$this->formAct('Edit', 'edit', ['id' => $id]),
            $this->act('Delete', 'roles.destroy', ['role' => $id], ['style' => 'danger', 'confirm' => 'Delete this role?'])];
    }

    public function createForms(): array { return [['form' => 'create', 'label' => 'New role']]; }

    private function fields(): array
    {
        return [Ui::req(Ui::input('name', 'Role name')),
            Ui::input('permissions', 'Permissions', 'multiselect', ['options' => Ui::options(Permission::orderBy('name')->get(), 'name', 'name'), 'grouped' => true])];
    }

    public function forms(): array
    {
        return [
            'create' => ['title' => 'New role', 'route' => 'roles.store', 'fields' => fn($s, $c) => $this->fields()],
            'edit' => ['title' => 'Edit role', 'route' => 'roles.update', 'params' => fn($ctx) => ['role' => $ctx['id'] ?? 0], 'fields' => fn($s, $c) => $this->fields(),
                'values' => function ($s, $ctx) {
                    $r = Role::with('permissions')->findOrFail((int) ($ctx['id'] ?? 0));
                    return ['name' => $r->name, 'permissions' => $r->permissions->pluck('name')->values()->all()];
                }],
        ];
    }
}
