<?php

namespace App\Support\Mobile\Modules;

use App\Models\{ProductCategory, User};
use App\Support\Mobile\{ResourceModule, Ui};

class ProductCategories extends ResourceModule
{
    public string $key = 'product_categories';
    public string $title = 'Product Categories';
    public string $icon = 'category';
    public string $group = 'Catalog';
    public int $order = 10;
    public string $routePrefix = 'product_categories';
    public string $collection = 'categories';
    public string $model = ProductCategory::class;

    public function row($c): array { return ['id' => $c->id, 'title' => $c->name, 'subtitle' => $c->code, 'meta' => $c->inchargeUsers->pluck('name')->implode(', ')]; }
    protected function singular(): string { return 'Category'; }
    protected function recordStatus($c): ?string { return null; }
    protected function loadRecord(int $id) { return ProductCategory::with('inchargeUsers')->findOrFail($id); }
    protected function recordFields($c): array { return ['Code' => $c->code, 'In-charge' => $c->inchargeUsers->pluck('name')->implode(', '), 'Products' => $c->products()->count()]; }
    protected function formFields(?object $c): array
    {
        return [Ui::req(Ui::input('name', 'Name')), Ui::req(Ui::input('code', 'Code', 'text', ['help' => 'e.g. yarn, greige, processed, packaging'])),
            Ui::input('incharge_ids', 'In-charge users (they inspect challans of this category)', 'multiselect', ['options' => Ui::options(User::orderBy('name')->get())])];
    }
    protected function formValues($c): array
    {
        return ['name' => $c->name, 'code' => $c->code, 'incharge_ids' => $c->inchargeUsers->pluck('id')->map(fn($v) => (string) $v)->values()->all()];
    }
}
