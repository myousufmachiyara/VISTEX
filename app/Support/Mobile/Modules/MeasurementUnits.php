<?php

namespace App\Support\Mobile\Modules;

use App\Models\MeasurementUnit;
use App\Support\Mobile\{ResourceModule, Ui};

class MeasurementUnits extends ResourceModule
{
    public string $key = 'measurement_units';
    public string $title = 'Measurement Units';
    public string $icon = 'straighten';
    public string $group = 'Catalog';
    public int $order = 20;
    public string $routePrefix = 'measurement_units';
    public string $collection = 'units';
    public string $model = MeasurementUnit::class;

    public function row($u): array { return ['id' => $u->id, 'title' => $u->name, 'subtitle' => $u->shortcode]; }
    protected function singular(): string { return 'Unit'; }
    protected function recordFields($u): array { return ['Short code' => $u->shortcode]; }
    protected function recordStatus($u): ?string { return null; }
    protected function formFields(?object $u): array { return [Ui::req(Ui::input('name', 'Name')), Ui::req(Ui::input('shortcode', 'Short code', 'text', ['help' => 'e.g. mtr, kg, lbs, pcs']))]; }
}
