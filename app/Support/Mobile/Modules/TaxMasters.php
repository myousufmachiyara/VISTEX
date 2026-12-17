<?php

namespace App\Support\Mobile\Modules;

use App\Models\TaxMaster;
use App\Support\Mobile\{ResourceModule, Ui};

class TaxMasters extends ResourceModule
{
    public string $key = 'tax_masters';
    public string $title = 'Tax Master';
    public string $icon = 'percent';
    public string $group = 'Accounts';
    public int $order = 30;
    public string $routePrefix = 'tax-masters';
    public string $collection = 'taxes';
    public string $model = TaxMaster::class;
    public ?string $perm = 'tax_masters.index';

    public function row($t): array { return ['id' => $t->id, 'title' => $t->name, 'subtitle' => Ui::qty($t->rate) . '%' . ($t->is_default ? ' · default' : ''), 'status' => $t->is_active ? null : 'Inactive']; }
    protected function singular(): string { return 'Tax'; }
    protected function recordFields($t): array { return ['Rate' => Ui::qty($t->rate) . '%', 'Default' => $t->is_default ? 'Yes' : 'No']; }
    protected function formFields(?object $t): array
    {
        return [Ui::req(Ui::input('name', 'Name')), Ui::req(Ui::input('rate', 'Rate %', 'number')), Ui::input('is_default', 'Default', 'checkbox'), Ui::input('is_active', 'Active', 'checkbox')];
    }
    protected function defaults(): array { return ['is_active' => '1']; }
}
