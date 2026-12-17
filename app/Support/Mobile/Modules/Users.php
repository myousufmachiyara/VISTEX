<?php

namespace App\Support\Mobile\Modules;

use App\Models\User;
use App\Support\Mobile\{ResourceModule, Ui};
use Spatie\Permission\Models\Role;

class Users extends ResourceModule
{
    public string $key = 'users';
    public string $title = 'Users';
    public string $icon = 'person';
    public string $group = 'System';
    public int $order = 20;
    public string $routePrefix = 'users';
    public string $collection = 'users';
    public string $model = User::class;

    public function row($u): array
    {
        return ['id' => $u->id, 'title' => $u->name, 'subtitle' => $u->username . ' · ' . $u->roles->pluck('name')->implode(', '), 'status' => ($u->is_active ?? true) ? null : 'Inactive'];
    }
    protected function recordStatus($u): ?string { return ($u->is_active ?? true) ? 'Active' : 'Inactive'; }
    protected function recordFields($u): array { return ['Username' => $u->username, 'Role' => $u->roles->pluck('name')->implode(', '), 'Email' => $u->email]; }
    protected function formFields(?object $u): array
    {
        $f = [Ui::req(Ui::input('name', 'Name')), Ui::req(Ui::input('username', 'Username')),
            Ui::req(Ui::select('role', 'Role', Ui::options(Role::orderBy('name')->get())))];
        if (!$u) {
            $f[] = Ui::req(Ui::input('password', 'Password', 'password', ['help' => 'At least 8 characters']));
            $f[] = Ui::req(Ui::input('password_confirmation', 'Confirm password', 'password'));
        }
        return $f;
    }
    protected function formValues($u): array { return ['name' => $u->name, 'username' => $u->username, 'role' => (string) ($u->roles->first()->id ?? '')]; }

    public function actions(array $data, int $id): array
    {
        $u = User::find($id);
        $a = [$this->formAct('Edit', 'edit', ['id' => $id]), $this->formAct('Change password', 'password', ['id' => $id])];
        $a[] = $this->act(($u->is_active ?? true) ? 'Deactivate' : 'Activate', 'users.toggleActive', ['id' => $id], ['confirm' => 'Change this user\'s access?']);
        $a[] = $this->act('Delete', 'users.destroy', ['id' => $id], ['style' => 'danger', 'confirm' => 'Delete this user?']);
        return $a;
    }

    public function forms(): array
    {
        return parent::forms() + ['password' => ['title' => 'Change password', 'route' => 'users.changePassword', 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
            'perm' => 'users.edit',
            'fields' => fn($s, $ctx) => [Ui::req(Ui::input('password', 'New password', 'password')), Ui::req(Ui::input('password_confirmation', 'Confirm password', 'password'))]]];
    }
}
