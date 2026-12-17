<?php

namespace App\Support\Mobile\Modules;

use App\Models\{PackingList, StockMovement};
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** Packing lists (bolting / rolling) of a production order: draft → final → dispatch gate pass → invoice. Opened from the order. */
class PackingLists extends Module
{
    public string $key = 'packing_lists';
    public string $title = 'Packing Lists';
    public string $icon = 'inventory';
    public string $group = 'Production';
    public int $order = 35;
    public ?string $perm = 'production_orders.index';
    public ?string $showRoute = 'job_production.packing.show';
    public string $idParam = 'plId';
    public array $fileRoutes = ['job_production.packing.print', 'job_production.packing.consumption'];
    public array $targetRoutes = ['job_production.packing.edit'];

    /** Not a menu entry of its own: lists live on their production order. */
    public bool $inMenu = false;

    private function f($v): string { return rtrim(rtrim(number_format((float) $v, 4, '.', ','), '0'), '.'); }
    private function list(int $id): PackingList { return PackingList::findOrFail($id); }
    public function showParams(int $id): array { return ['id' => $this->list($id)->job_production_id, 'plId' => $id]; }

    public function detail(array $data, int $id): array
    {
        $p = $data['p']; $pl = $data['pl'];
        $s = [Ui::fields(null, ['Production' => $p->production_no, 'Customer' => $p->job->customer->name ?? null, 'Layout' => ucfirst($pl->layout),
            'Date' => Ui::date($pl->packing_date), 'Warehouse' => $pl->location->name ?? null, 'Ship to' => $pl->ship_to, 'Collection' => $pl->collection,
            ucfirst(strtolower($pl->package_label)) => $pl->total_packages, 'Bolts' => $pl->isBolting() ? $this->f($pl->total_bolts) : null, 'Yards' => number_format($pl->total_yards, 2),
            'Finalized' => !$pl->isDraft() ? $pl->finalized_at?->format('d-M-Y H:i') . ' by ' . ($pl->finalizer->name ?? '') : null, 'Remarks' => $pl->remarks])];
        $rows = $pl->rows->map(fn($r) => array_merge([$r->package_no, $r->programLine->sku ?? '', $r->pallet_no ?: ''],
            $pl->isBolting() ? [$this->f($r->yards_per_bolt), $this->f($r->bolts), $r->is_tp ? 'TP' : ''] : [], [number_format($r->yards, 2)]))->all();
        $cols = array_merge(['#', 'SKU', 'Pallet'], $pl->isBolting() ? [['label' => 'Yd/bolt', 'align' => 'right'], ['label' => 'Bolts', 'align' => 'right'], 'TP'] : [], [['label' => 'Yards', 'align' => 'right']]);
        $s[] = Ui::table(ucfirst(strtolower($pl->package_label)), $cols, $rows);
        $s[] = Ui::table('Packaging used', ['Item', ['label' => 'Qty', 'align' => 'right'], ['label' => 'Cost', 'align' => 'right']],
            $pl->consumptions->map(fn($c) => [$c->product->name ?? '', $this->f($c->quantity) . ' ' . ($c->product->measurementUnit->shortcode ?? ''), $pl->isDraft() ? '—' : Ui::money($c->amount)])->all());
        $links = [Ui::link('job_production', $p->id, $p->production_no, 'Production order')];
        foreach ($pl->dispatches as $m) $links[] = Ui::link('stock_movements', $m->id, $m->movement_no, 'Gate pass · ' . $m->status_label);
        if ($pl->invoice) $links[] = Ui::link('customer_invoices', $pl->invoice->id, $pl->invoice->invoice_no, 'Commercial invoice');
        $s[] = Ui::links('Related', $links);
        $state = $pl->isDraft() ? 'Draft' : ($pl->invoice ? 'Invoiced' : ($pl->dispatch_state === 'delivered' ? 'Delivered' : ($pl->dispatch_state === 'pending' ? 'Dispatch pending' : 'Final')));
        return ['title' => $pl->packing_no, 'subtitle' => $p->production_no . ' · ' . ucfirst($pl->layout), 'status' => $state, 'sections' => $s];
    }

    public function actions(array $data, int $id): array
    {
        $p = $data['p']; $pl = $data['pl'];
        $canEdit = $this->can('production_orders.edit') && $p->isOpen();
        $ids = ['id' => $p->id, 'plId' => $id];
        $a = [['label' => 'Print packing list', 'print' => 'job_production.packing.print', 'params' => $ids],
            ['label' => 'Print consumption', 'print' => 'job_production.packing.consumption', 'params' => $ids]];
        if ($canEdit && $pl->isDraft()) {
            $a[] = $this->formAct('Edit', 'edit', ['id' => $id]);
            $a[] = $this->act('Finalize', 'job_production.packing.finalize', $ids, ['style' => 'primary', 'confirm' => 'Finalize ' . $pl->packing_no . '? Cut pieces move to packed stock and packaging is deducted.']);
            $a[] = $this->act('Delete draft', 'job_production.packing.destroy', $ids, ['style' => 'danger', 'confirm' => 'Delete draft ' . $pl->packing_no . '?']);
        }
        $active = $pl->dispatches->sortByDesc('id')->firstWhere('status', '!=', StockMovement::REJECTED);
        if ($canEdit && !$pl->isDraft() && !$active) {
            $a[] = $this->act('Put back to draft', 'job_production.packing.reopen', $ids, ['confirm' => 'Put ' . $pl->packing_no . ' back to draft? Its stock moves and packaging are reversed.']);
            $a[] = $this->formAct('Create dispatch gate pass', 'dispatch', ['id' => $id], ['style' => 'primary']);
        }
        if ($active && $active->status === StockMovement::RECEIVED && !$pl->invoice) {
            $a[] = $this->formAct('Commercial invoice', 'invoice', ['id' => $p->id, 'lists' => (string) $pl->id], ['module' => 'job_production']);
        }
        return $a;
    }

    // ── forms ──
    public function forms(): array
    {
        $fields = function ($src) {
            $bolting = $src['layout'] === 'bolting';
            $lines = collect($src['packable'])->map(fn($g) => ['value' => (string) $g['line']->id, 'label' => $g['line']->sku . ' · ' . $g['line']->article . ' ' . $g['line']->put_up_label
                . ' — ' . $this->f($g['to_pack_yards']) . ' yd to pack'])->values()->all();
            $rowFields = [Ui::input('package_no', $bolting ? 'Carton #' : 'Roll #', 'number', ['help' => 'Blank = next number']),
                Ui::req(Ui::select('cutting_program_line_id', 'Program line (SKU)', $lines))];
            $rowFields = array_merge($rowFields, $bolting
                ? [Ui::input('yards_per_bolt', 'Yards per bolt', 'number'), Ui::input('bolts', 'Bolts', 'number'), Ui::input('is_tp', 'TP (part carton)', 'checkbox')]
                : [Ui::req(Ui::input('yards', 'Yards', 'number'))]);
            $rowFields[] = Ui::input('pallet_no', 'Pallet #', 'number');
            return [
                Ui::input('layout', '', 'hidden'),
                Ui::req(Ui::input('packing_date', 'Packing date', 'date')),
                Ui::req(Ui::select('location_id', 'Packed at (warehouse)', Ui::options($src['warehouses'] ?? []))),
                Ui::input('ship_to', 'Ship to'), Ui::input('collection', 'Collection'),
                ['type' => 'lines', 'name' => 'rows', 'label' => $bolting ? 'Cartons' : 'Rolls', 'min' => 1, 'fields' => $rowFields],
                ['type' => 'lines', 'name' => 'consumptions', 'label' => 'Packaging used', 'fields' => [
                    Ui::select('product_id', 'Packaging item', Ui::options($src['packaging'] ?? [], 'id', fn($x) => $x->name . ' (' . ($x->measurementUnit->shortcode ?? '') . ')')),
                    Ui::input('quantity', 'Qty used', 'number')]],
                Ui::input('remarks', 'Remarks', 'textarea'),
            ];
        };
        $transform = function ($in, $ctx) {
            $next = (int) ($in['_next_no'] ?? 1);
            $used = array_filter(array_map(fn($r) => (int) ($r['package_no'] ?? 0), $in['rows'] ?? []));
            $next = max($next, $used ? max($used) + 1 : $next);
            foreach ($in['rows'] ?? [] as $i => $r) {
                if (($r['package_no'] ?? '') === '' || $r['package_no'] === null) $in['rows'][$i]['package_no'] = $next++;
                foreach ($r as $k => $v) if ($v === '') $in['rows'][$i][$k] = null;
            }
            $in['consumptions'] = array_values(array_filter($in['consumptions'] ?? [], fn($c) => !empty($c['product_id'])));
            unset($in['_next_no']);
            return $in;
        };
        return [
            'create' => ['title' => fn($src) => 'New ' . $src['layout'] . ' list · ' . $src['p']->production_no, 'route' => 'job_production.packing.store',
                'perm' => 'production_orders.create', 'params' => fn($ctx) => ['id' => $ctx['production_id'] ?? 0],
                'source' => 'job_production.packing.create', 'source_params' => fn($ctx) => ['id' => $ctx['production_id'] ?? 0],
                'source_query' => fn($ctx) => ['layout' => $ctx['layout'] ?? 'bolting'], 'fields' => $fields, 'transform' => $transform, 'submit_label' => 'Save as draft',
                'values' => fn($src) => ['layout' => $src['layout'], 'packing_date' => now()->toDateString(), 'location_id' => (string) ($src['defaultLocation'] ?? ''),
                    '_next_no' => $src['nextNo'], 'collection' => $src['p']->job->items->pluck('collection')->filter()->unique()->implode(', ')]],
            'edit' => ['title' => fn($src) => 'Edit ' . $src['pl']->packing_no, 'route' => 'job_production.packing.update', 'method' => 'PUT', 'perm' => 'production_orders.edit',
                'params' => fn($ctx) => $this->showParams((int) ($ctx['id'] ?? 0)),
                'source' => 'job_production.packing.edit', 'source_params' => fn($ctx) => $this->showParams((int) ($ctx['id'] ?? 0)),
                'fields' => $fields, 'transform' => $transform,
                'values' => fn($src) => ['layout' => $src['layout'], 'packing_date' => Ui::ymd($src['pl']->packing_date), 'location_id' => (string) $src['pl']->location_id,
                    'ship_to' => $src['pl']->ship_to, 'collection' => $src['pl']->collection, 'remarks' => $src['pl']->remarks,
                    'rows' => $src['pl']->rows->map(fn($r) => ['package_no' => $r->package_no, 'cutting_program_line_id' => (string) $r->cutting_program_line_id, 'pallet_no' => $r->pallet_no,
                        'yards_per_bolt' => $r->yards_per_bolt, 'bolts' => $r->bolts, 'yards' => $r->yards, 'is_tp' => $r->is_tp ? '1' : '0'])->all(),
                    'consumptions' => $src['pl']->consumptions->map(fn($c) => ['product_id' => (string) $c->product_id, 'quantity' => $c->quantity])->all()]],
            'dispatch' => ['title' => 'Dispatch gate pass', 'route' => 'job_production.packing.dispatch', 'perm' => 'production_orders.edit',
                'params' => fn($ctx) => $this->showParams((int) ($ctx['id'] ?? 0)),
                'notes' => "Takes exactly this list's packed goods. The warehouse in-charge approves the gate pass, then the gate checks it out.",
                'fields' => fn() => [Ui::req(Ui::input('dispatch_date', 'Dispatch date', 'date')), Ui::input('remarks', 'Remarks (container, vehicle…)')],
                'values' => fn() => ['dispatch_date' => now()->toDateString()], 'confirm' => 'Create the dispatch gate pass?'],
        ];
    }
}
