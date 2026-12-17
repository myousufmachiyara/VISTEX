<?php

namespace App\Support\Mobile\Modules;

use App\Models\{QcInspection, QcInspectionItem};
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** QC of processed fabric received from the mills: measure, grade A/B/C, reprocess, shortage — save / close / reopen. */
class QcInspections extends Module
{
    public string $key = 'qc_inspections';
    public string $title = 'QC Inspections';
    public string $icon = 'fact_check';
    public string $group = 'Purchase';
    public int $order = 40;
    public ?string $perm = 'qc_inspections.index';
    public ?string $indexRoute = 'qc_inspections.index';
    public ?string $showRoute = 'qc_inspections.show';
    public array $fileRoutes = ['qc_inspections.print'];

    private function fmt($v): string { return $v === null ? '' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.'); }

    /** Awaiting QC (GRNs) come first, as negative ids that open the GRN; then the inspections. */
    public function items(array $data, Request $r): iterable
    {
        $out = [];
        if (!$r->filled('status')) foreach ($data['awaiting'] ?? [] as $g) $out[] = ['awaiting' => $g];
        foreach ($data['inspections'] ?? [] as $q) $out[] = ['qc' => $q];
        return $out;
    }
    public function row($x): array
    {
        if (isset($x['awaiting'])) {
            $g = $x['awaiting'];
            return ['id' => $g->id, 'module' => 'purchase_receivings', 'title' => $g->receiving_no . ' — awaiting QC', 'subtitle' => $g->purchaseOrder->vendor->name ?? '',
                'meta' => ($g->purchaseOrder->order_no ?? '') . ' · ' . $this->fmt($g->items->sum(fn($i) => (float) $i->qty_a + (float) $i->qty_b + (float) $i->qty_c)) . ' m',
                'status' => 'Awaiting QC', 'date' => Ui::date($g->receiving_date)];
        }
        $q = $x['qc'];
        return ['id' => $q->id, 'title' => $q->qc_no, 'subtitle' => $q->vendor->name ?? '', 'meta' => ($q->purchaseOrder->order_no ?? '') . ' · ' . ($q->receiving->receiving_no ?? ''),
            'status' => $q->status, 'date' => Ui::date($q->inspection_date)];
    }
    public function filters(array $data, Request $r): array { return [Ui::select('status', 'Status', Ui::pairs(['Open' => 'Open', 'Closed' => 'Closed']))]; }
    public function createForms(): array { return []; }

    public function detail(array $data, int $id): array
    {
        $qc = $data['qc'];
        $po = $qc->purchaseOrder;
        $s = [Ui::fields(null, ['Processing PO' => $po->order_no ?? null, 'Mill' => $po->vendor->name ?? null, 'GRN' => $qc->receiving->receiving_no ?? null,
            'Challan' => $qc->receiving->challan->challan_no ?? null, 'Stock at' => $qc->location->name ?? null, 'Inspection date' => Ui::date($qc->inspection_date), 'Remarks' => $qc->remarks])];
        foreach ($qc->items as $l) {
            $s[] = Ui::fields(($l->product->name ?? '') . ' · Lot ' . $l->lot_no, ['Received (kanta)' => $this->fmt($l->received_total) . ' m', 'Cost' => Ui::money($l->rate) . '/m',
                'Rolls' => $l->rolls, 'Measured' => $this->fmt($l->measured_meters), 'Width (inch)' => $this->fmt($l->width_inch), 'Gross kg' => $this->fmt($l->gross_kg),
                'GSM' => $this->fmt($l->expected_gsm), 'Status' => $l->status ? $l->status . ' — ' . $l->status_remarks : null,
                'A / B / C' => $this->fmt($l->final_a) . ' / ' . $this->fmt($l->final_b) . ' / ' . $this->fmt($l->final_c),
                'Reprocess' => $this->fmt($l->reprocess_qty), 'Shortage' => $this->fmt($l->shortage_qty), 'Defects' => $l->defect_labels, 'Defect remarks' => $l->defect_notes]);
        }
        if (!$qc->isOpen()) {
            $s[] = Ui::fields('Closed', ['Closed by' => ($qc->closer->name ?? '') . ' · ' . $qc->closed_at?->format('d-M-Y H:i'), 'Shortage charged to mill' => Ui::money($qc->shortage_amount),
                'Quality claim' => $qc->claim_amount > 0 ? Ui::money($qc->claim_amount) : null, 'PDC reduced by' => $qc->pdc_reduced_by > 0 ? Ui::money($qc->pdc_reduced_by) : null,
                'On hold for reprocessing' => $qc->items->sum('reprocess_qty') > 0 ? $this->fmt($qc->items->sum('reprocess_qty')) . ' m' : null]);
        }
        if ($qc->statusLogs->isNotEmpty()) {
            $s[] = Ui::table('Status log', ['When', 'Item', 'From', 'To', 'Remarks', 'By'], $qc->statusLogs->map(fn($g) => [$g->created_at->format('d-M-Y H:i'),
                $g->item->product->name ?? '', $g->from_status ?: '—', $g->to_status, $g->remarks, $g->user->name ?? ''])->all());
        }
        $s[] = Ui::links(null, [Ui::link('purchase_receivings', $qc->purchase_receiving_id, $qc->receiving->receiving_no ?? 'GRN', 'Receiving')]);
        return ['title' => 'QC ' . $qc->qc_no, 'subtitle' => $po->vendor->name ?? '', 'status' => $qc->status, 'sections' => $s];
    }

    public function actions(array $data, int $id): array
    {
        $qc = $data['qc'];
        $a = [];
        if ($qc->isOpen() && $this->can('qc_inspections.create')) {
            $a[] = $this->formAct('Inspect / save', 'inspect', ['id' => $id], ['style' => 'primary']);
        }
        if (!$qc->isOpen() && $this->can('qc_inspections.edit')) {
            $a[] = $this->act('Reopen', 'qc_inspections.reopen', ['id' => $id], ['style' => 'danger', 'prompt' => ['name' => 'reason', 'label' => 'Why reopen?', 'required' => true]]);
        }
        $a[] = ['label' => 'Print', 'print' => 'qc_inspections.print', 'params' => ['id' => $id]];
        return $a;
    }

    public function forms(): array
    {
        return ['inspect' => [
            'title' => fn($src) => 'QC ' . $src['qc']->qc_no, 'route' => 'qc_inspections.update', 'method' => 'PUT',
            'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0], 'source' => 'qc_inspections.show', 'source_params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
            'perm' => 'qc_inspections.create',
            'fields' => fn($src) => [
                ['type' => 'lines', 'name' => 'items', 'label' => 'Lines', 'add' => false, 'remove' => false, 'title_field' => '_name', 'fields' => [
                    Ui::input('id', '', 'hidden'), Ui::input('_received', 'Received (kanta)', 'info'),
                    Ui::req(Ui::input('rolls', 'Rolls', 'number')), Ui::req(Ui::input('measured_meters', 'Measured meters', 'number')),
                    Ui::req(Ui::input('width_inch', 'Width (inch)', 'number')), Ui::input('gross_kg', 'Gross kg', 'number'), Ui::input('expected_gsm', 'GSM', 'number'),
                    Ui::req(Ui::select('status', 'Status', Ui::pairs(array_combine(array_keys(QcInspectionItem::STATUSES), array_keys(QcInspectionItem::STATUSES))))),
                    Ui::req(Ui::input('status_remarks', 'Status remarks')),
                    Ui::input('final_a', 'A quality (m)', 'number'), Ui::input('final_b', 'B quality (m)', 'number'), Ui::input('final_c', 'C quality (m)', 'number'),
                    Ui::input('reprocess_qty', 'Send for reprocess (m)', 'number'), Ui::input('shortage_qty', 'Shortage (m)', 'number'),
                    Ui::input('defects', 'Defects', 'multiselect', ['options' => Ui::pairs(QcInspectionItem::DEFECTS)]),
                    Ui::input('defect_notes', 'Defect remarks'),
                ]],
                Ui::req(Ui::input('inspection_date', 'Inspection date', 'date')),
                Ui::input('remarks', 'Remarks'),
            ],
            'values' => fn($src) => ['inspection_date' => Ui::ymd($src['qc']->inspection_date), 'remarks' => $src['qc']->remarks,
                'items' => $src['qc']->items->map(fn($l) => ['id' => $l->id, '_name' => ($l->product->name ?? '') . ' · Lot ' . $l->lot_no,
                    '_received' => $this->fmt($l->received_total) . ' m · cost ' . Ui::money($l->rate) . '/m', 'rolls' => $l->rolls,
                    'measured_meters' => $this->fmt($l->measured_meters ?? $l->received_total), 'width_inch' => $this->fmt($l->width_inch), 'gross_kg' => $this->fmt($l->gross_kg),
                    'expected_gsm' => $this->fmt($l->expected_gsm), 'status' => $l->status, 'status_remarks' => $l->status_remarks, 'final_a' => $this->fmt($l->final_a),
                    'final_b' => $this->fmt($l->final_b), 'final_c' => $this->fmt($l->final_c), 'reprocess_qty' => $this->fmt($l->reprocess_qty),
                    'shortage_qty' => $this->fmt($l->shortage_qty), 'defects' => array_values((array) ($l->defects ?? [])), 'defect_notes' => $l->defect_notes])->all()],
            'buttons' => [['label' => 'Save', 'values' => ['action' => 'save']], ['label' => 'Save & close QC', 'values' => ['action' => 'close'], 'primary' => true]],
            // web keys lines by QC item id
            'transform' => function ($in) {
                $items = [];
                foreach ($in['items'] ?? [] as $l) { $id = $l['id']; unset($l['id']); $items[$id] = array_map(fn($v) => $v === '' ? null : $v, $l); }
                $in['items'] = $items;
                return $in;
            },
        ]];
    }
}
