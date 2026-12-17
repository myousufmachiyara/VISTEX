<?php

namespace App\Support\Mobile\Modules;

use App\Models\ProductionMaster;
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** Production masters: QC defects, remedy types, wastage categories (by size), articles. */
class ProductionMasters extends Module
{
    public string $key = 'production_masters';
    public string $title = 'Production Masters';
    public string $icon = 'tune';
    public string $group = 'Production';
    public int $order = 90;
    public ?string $perm = 'production_masters.index';
    public ?string $indexRoute = 'production_masters.index';

    public function detailWithoutRoute(): bool { return true; }
    public function indexQuery(Request $r): array { return ['type' => $r->query('type', 'defect')]; }
    public function items(array $data, Request $r): iterable { return $data['rows'] ?? []; }
    public function row($x): array
    {
        return ['id' => $x->id, 'title' => $x->name, 'subtitle' => ProductionMaster::TYPES[$x->type]['label'] ?? $x->type,
            'meta' => implode(' · ', array_filter([$x->code ? 'Code ' . $x->code : null, $x->type === 'wastage' ? $x->range_label : null, $x->type === 'wastage' && !$x->is_waste ? 'usable' : null])),
            'status' => $x->is_active ? null : 'Inactive'];
    }
    public function filters(array $data, Request $r): array { return [Ui::select('type', 'List', Ui::pairs(array_map(fn($t) => $t['label'], ProductionMaster::TYPES)))]; }
    public function createForms(): array
    {
        return array_map(fn($k) => ['form' => 'create', 'label' => 'New ' . rtrim(ProductionMaster::TYPES[$k]['label'], 's'), 'ctx' => ['type' => $k]], array_keys(ProductionMaster::TYPES));
    }

    public function detail(array $data, int $id): array
    {
        $x = ProductionMaster::findOrFail($id);
        return ['title' => $x->name, 'subtitle' => ProductionMaster::TYPES[$x->type]['label'] ?? $x->type, 'status' => $x->is_active ? 'Active' : 'Inactive',
            'sections' => [Ui::fields(null, ['Code' => $x->code, 'Size' => $x->type === 'wastage' ? $x->range_label : null, 'Waste' => $x->type === 'wastage' ? ($x->is_waste ? 'Yes' : 'No (usable piece)') : null, 'Sort' => $x->sort])]];
    }
    public function actions(array $data, int $id): array
    {
        return [$this->formAct('Edit', 'edit', ['id' => $id]),
            $this->act('Delete', 'production_masters.destroy', ['id' => $id], ['style' => 'danger', 'confirm' => 'Delete it? If it is used on records it is deactivated instead.'])];
    }

    public function forms(): array
    {
        $fields = function ($type) {
            $f = [Ui::input('type', '', 'hidden'), Ui::req(Ui::input('name', 'Name')), Ui::input('code', 'Code')];
            if ($type === 'wastage') {
                $f[] = Ui::input('min_length', 'From (yd)', 'number'); $f[] = Ui::input('max_length', 'To (yd)', 'number');
                $f[] = Ui::input('is_waste', 'Counts as waste (untick for usable pieces)', 'checkbox');
            }
            $f[] = Ui::input('sort', 'Sort order', 'number');
            $f[] = Ui::input('is_active', 'Active', 'checkbox');
            return $f;
        };
        return [
            'create' => ['title' => fn($s, $ctx) => 'New · ' . (ProductionMaster::TYPES[$ctx['type'] ?? 'defect']['label'] ?? ''), 'route' => 'production_masters.store',
                'notes' => fn($s, $ctx) => ProductionMaster::TYPES[$ctx['type'] ?? 'defect']['help'] ?? null,
                'fields' => fn($s, $ctx) => $fields($ctx['type'] ?? 'defect'), 'values' => fn($s, $ctx) => ['type' => $ctx['type'] ?? 'defect', 'is_active' => '1', 'is_waste' => '1']],
            'edit' => ['title' => 'Edit', 'route' => 'production_masters.update', 'method' => 'PUT', 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
                'fields' => fn($s, $ctx) => $fields(ProductionMaster::find($ctx['id'] ?? 0)?->type),
                'values' => function ($s, $ctx) {
                    $x = ProductionMaster::findOrFail($ctx['id'] ?? 0);
                    return ['type' => $x->type, 'name' => $x->name, 'code' => $x->code, 'min_length' => $x->min_length, 'max_length' => $x->max_length, 'sort' => $x->sort,
                        'is_active' => $x->is_active ? '1' : '0', 'is_waste' => $x->is_waste ? '1' : '0'];
                }],
        ];
    }
}
