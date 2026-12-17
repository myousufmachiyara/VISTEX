<?php

namespace App\Support\Mobile\Modules;

use App\Models\{MeasurementUnit, Product, ProductCategory};
use App\Services\ProductAttributeService;
use App\Support\Mobile\{ResourceModule, Ui};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class Products extends ResourceModule
{
    public string $key = 'products';
    public string $title = 'Products';
    public string $icon = 'inventory';
    public string $group = 'Catalog';
    public int $order = 30;
    public string $routePrefix = 'products';
    public string $collection = 'products';
    public string $model = Product::class;
    public array $fileRoutes = ['products.export'];

    public function filters(array $data, Request $r): array
    {
        return [Ui::select('category_id', 'Category', Ui::options($data['categories'] ?? []))];
    }

    public function row($p): array
    {
        return ['id' => $p->id, 'title' => $p->name, 'subtitle' => trim(($p->category->name ?? '') . ' · ' . $p->sku, ' ·'),
            'meta' => $p->measurementUnit->shortcode ?? null, 'status' => $p->is_active ? null : 'Inactive'];
    }

    protected function loadRecord(int $id) { return Product::with('category', 'measurementUnit')->findOrFail($id); }

    protected function recordFields($p): array
    {
        $stock = (float) DB::table('location_stock_ledger')->where('product_id', $p->id)->sum('quantity');
        $out = ['SKU' => $p->sku, 'Category' => $p->category->name ?? null, 'Unit' => $p->measurementUnit->name ?? null,
            'Stock in hand' => Ui::qty($stock, 3) . ' ' . ($p->measurementUnit->shortcode ?? ''), 'Reorder level' => $p->reorder_level !== null ? Ui::qty($p->reorder_level) : null,
            'Selling price' => (float) $p->selling_price ? Ui::money($p->selling_price) : null, 'Track lots' => $p->track_lots ? 'Yes' : null, 'Description' => $p->description];
        $schema = app(ProductAttributeService::class)->schemaFor($p->category_id);
        foreach ($schema as $f) $out[$f['label']] = $p->attributes[$f['key']] ?? null;
        return $out;
    }

    protected function extraSections($p): array
    {
        $rows = DB::table('location_stock_ledger as l')->join('locations as loc', 'loc.id', '=', 'l.location_id')
            ->where('l.product_id', $p->id)->groupBy('loc.name', 'l.status')->havingRaw('ABS(SUM(l.quantity)) > 0.0005')
            ->selectRaw('loc.name, l.status, SUM(l.quantity) q')->orderBy('loc.name')->get()
            ->map(fn($r) => [$r->name, str_replace('_', ' ', $r->status), Ui::qty($r->q, 3)])->all();
        return $rows ? [Ui::table('Stock by location', ['Location', 'Status', ['label' => 'Qty', 'align' => 'right']], $rows)] : [];
    }

    protected function formFields(?object $p): array { return []; }

    /** Category-specific fields come from the web's attribute config; picking the category reloads the form. */
    private function fields(?int $categoryId, bool $edit): array
    {
        $f = [
            Ui::req(Ui::select('category_id', 'Category', Ui::options(ProductCategory::orderBy('name')->get()), ['reload' => true])),
            Ui::req(Ui::input('name', 'Name')),
            $edit ? Ui::req(Ui::input('sku', 'SKU')) : Ui::input('sku', 'SKU', 'text', ['help' => 'Leave blank to generate one from the name']),
            Ui::req(Ui::select('measurement_unit', 'Unit', Ui::options(MeasurementUnit::orderBy('name')->get(), 'id', fn($u) => $u->name . ' (' . $u->shortcode . ')'))),
        ];
        foreach (app(ProductAttributeService::class)->schemaFor($categoryId) as $a) {
            $f[] = Ui::input('attributes.' . $a['key'], $a['label'], ($a['type'] ?? 'text') === 'number' ? 'number' : 'text');
        }
        return array_merge($f, [
            Ui::input('description', 'Description', 'textarea'), Ui::input('opening_stock', 'Opening stock', 'number'),
            Ui::input('reorder_level', 'Reorder level', 'number'), Ui::input('selling_price', 'Selling price', 'number'),
            Ui::input('track_lots', 'Track lots', 'checkbox'), Ui::input('is_active', 'Active', 'checkbox'),
        ]);
    }

    public function forms(): array
    {
        return [
            'create' => ['title' => 'New Product', 'route' => 'products.store',
                'fields' => fn($s, $ctx) => $this->fields(isset($ctx['category_id']) ? (int) $ctx['category_id'] : null, false),
                'values' => fn($s, $ctx) => ['is_active' => '1', 'category_id' => $ctx['category_id'] ?? null]],
            'edit' => ['title' => 'Edit Product', 'route' => 'products.update', 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
                'fields' => function ($s, $ctx) {
                    $p = Product::findOrFail((int) ($ctx['id'] ?? 0));
                    return $this->fields((int) ($ctx['category_id'] ?? $p->category_id), true);
                },
                'values' => function ($s, $ctx) {
                    $p = Product::findOrFail((int) ($ctx['id'] ?? 0));
                    $v = ['category_id' => (string) $p->category_id, 'name' => $p->name, 'sku' => $p->sku, 'measurement_unit' => (string) $p->measurement_unit,
                        'description' => $p->description, 'opening_stock' => $p->opening_stock, 'reorder_level' => $p->reorder_level, 'selling_price' => $p->selling_price,
                        'track_lots' => $p->track_lots ? '1' : '0', 'is_active' => $p->is_active ? '1' : '0'];
                    foreach ((array) $p->attributes as $k => $val) $v['attributes.' . $k] = is_array($val) ? implode(', ', $val) : $val;
                    return $v;
                }],
        ];
    }
}
