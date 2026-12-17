<?php

namespace App\Support\Mobile\Modules;

use App\Models\CuttingProgramLine;
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** Cutting program — management's cutting plan (imported from Excel on the web), with filters. */
class CuttingPrograms extends Module
{
    public string $key = 'cutting_programs';
    public string $title = 'Cutting Program';
    public string $icon = 'content_cut';
    public string $group = 'Production';
    public int $order = 32;
    public ?string $perm = 'cutting_programs.index';
    public ?string $indexRoute = 'cutting_programs.index';

    public function detailWithoutRoute(): bool { return true; }
    public function items(array $data, Request $r): iterable { $this->jobs = $data['jobs'] ?? collect(); return $data['lines'] ?? []; }
    private $jobs;
    public function row($l): array
    {
        return ['id' => $l->id, 'title' => $l->sku . ' · ' . trim($l->article . ' ' . $l->put_up), 'subtitle' => $l->customer_name . ' · PO ' . $l->po_number . ($l->consignee ? ' · ' . $l->consignee : ''),
            'meta' => trim($l->design . ' ' . $l->quality) . ' · ' . Ui::qty($l->total_yards, 2) . ' yd' . ($l->total_units ? ' · ' . Ui::qty($l->total_units) . ' units' : ''),
            'status' => $l->in_latest_sheet ? (isset($this->jobs[$l->po_number]) ? $this->jobs[$l->po_number]->job_no : null) : 'Removed', 'date' => Ui::date($l->planned_ship_date)];
    }
    public function filters(array $data, Request $r): array
    {
        $c = fn($list) => Ui::pairs(collect($list)->mapWithKeys(fn($v) => [$v => $v])->all());
        return [Ui::select('customer', 'Customer', $c($data['customers'] ?? [])), Ui::select('po', 'PO #', $c($data['pos'] ?? [])),
            Ui::select('article', 'Article', $c($data['articles'] ?? [])), Ui::input('from', 'Ship from', 'date'), Ui::input('to', 'Ship to', 'date'),
            Ui::select('show', 'Lines', Ui::pairs(['' => 'In latest sheet', 'removed' => 'Removed', 'all' => 'All']))];
    }
    public function createForms(): array { return []; }

    public function detail(array $data, int $id): array
    {
        $l = CuttingProgramLine::findOrFail($id);
        $job = \App\Models\Job::where('customer_po_number', $l->po_number)->first();
        $s = [Ui::fields(null, ['Planned ship' => Ui::date($l->planned_ship_date), 'Customer' => $l->customer_name, 'Shipment' => $l->shipment_type, 'Consignee' => $l->consignee,
            'PO #' => $l->po_number, 'SKU' => $l->sku, 'Design' => $l->design, 'Width' => $l->width, 'Quality' => $l->quality, 'Article' => $l->article, 'Put-up' => $l->put_up,
            'Yards per unit' => Ui::qty($l->put_up_yards, 3), 'Total yards' => Ui::qty($l->total_yards, 2), 'Total units' => Ui::qty($l->total_units, 2),
            'Allowance' => $l->allowance_pct !== null ? Ui::qty($l->allowance_pct) . '%' : null, 'TP allowed' => $l->tp_allowed ? 'Yes' : null,
            'Bolt tube' => $l->bolt_tube_size, 'Belly band' => $l->belly_band, 'Sheet row' => $l->sheet_row, 'In latest sheet' => $l->in_latest_sheet ? 'Yes' : 'No (removed)'])];
        if ($job) $s[] = Ui::links(null, [Ui::link('jobs', $job->id, $job->job_no, 'Customer order')]);
        return ['title' => $l->sku, 'subtitle' => $l->customer_name . ' · PO ' . $l->po_number, 'sections' => $s];
    }
    public function actions(array $data, int $id): array
    {
        return [$this->act('Delete line', 'cutting_programs.destroy', ['id' => $id], ['style' => 'danger', 'confirm' => 'Delete this cutting program line?'])];
    }
}
