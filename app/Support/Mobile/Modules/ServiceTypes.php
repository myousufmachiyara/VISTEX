<?php

namespace App\Support\Mobile\Modules;

use App\Models\{ChartOfAccounts, ServiceType};
use App\Support\Mobile\{ResourceModule, Ui};

class ServiceTypes extends ResourceModule
{
    public string $key = 'service_types';
    public string $title = 'Service Types';
    public string $icon = 'build';
    public string $group = 'Catalog';
    public int $order = 40;
    public string $routePrefix = 'service_types';
    public string $collection = 'serviceTypes';
    public string $model = ServiceType::class;

    public function row($s): array { return ['id' => $s->id, 'title' => $s->name, 'subtitle' => $s->costAccount->name ?? null, 'status' => $s->is_active ? null : 'Inactive']; }
    protected function singular(): string { return 'Service Type'; }
    protected function recordFields($s): array { return ['Cost account' => $s->costAccount->name ?? null]; }
    protected function formFields(?object $s): array
    {
        return [Ui::req(Ui::input('name', 'Name')),
            Ui::select('service_cost_account_id', 'Cost account', Ui::options(ChartOfAccounts::active()->orderBy('account_code')->get(), 'id', fn($a) => $a->account_code . ' — ' . $a->name)),
            Ui::input('is_active', 'Active', 'checkbox')];
    }
    protected function defaults(): array { return ['is_active' => '1']; }
}
