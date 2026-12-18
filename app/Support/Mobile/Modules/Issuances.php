<?php

namespace App\Support\Mobile\Modules;

use App\Models\{Issuance, PurchaseOrder};
use App\Support\Mobile\{Module, Ui, WebBridge};
use Illuminate\Http\Request;

/** Issuances — yarn to the weaver against a weaving PO, greige at the mill to a processing PO. */
class Issuances extends Module
{
    public string $key = 'issuances';
    public string $title = 'Issuance';
    public string $icon = 'outbox';
    public string $group = 'Production';
    public int $order = 20;
    public ?string $perm = 'issuances.index';
    public ?string $indexRoute = 'issuances.index';
    public ?string $showRoute = 'issuances.show';
    public array $fileRoutes = ['issuances.print'];
    public array $targetRoutes = ['issuances.edit'];

    public function items(array $data, Request $r): iterable { return $data['issuances'] ?? []; }
    public function row($i): array
    {
        return ['id' => $i->id, 'title' => $i->issue_no, 'subtitle' => $i->isForCutting() ? ($i->job->customer->name ?? '') : ($i->purchaseOrder->vendor->name ?? ''),
            'meta' => (Issuance::TYPES[$i->issue_type]['label'] ?? $i->issue_type) . ' · ' . ($i->against_no ?? '') . ' · ' . Ui::qty($i->total_quantity, 3),
            'amount' => Ui::money($i->total_amount), 'date' => Ui::date($i->issue_date)];
    }
    public function filters(array $data, Request $r): array
    {
        return [Ui::select('type', 'Type', Ui::pairs(array_map(fn($t) => $t['label'], Issuance::TYPES)))];
    }
    public function createForms(): array
    {
        return [['form' => 'create', 'label' => 'Yarn for Weaving', 'ctx' => ['type' => 'yarn_weaving']],
            ['form' => 'create', 'label' => 'Greige for Processing', 'ctx' => ['type' => 'greige_processing']]];
    }

    public function detail(array $data, int $id): array
    {
        $i = $data['issuance'];
        $s = [Ui::fields(null, ['Type' => Issuance::TYPES[$i->issue_type]['label'] ?? $i->issue_type, 'Against' => $i->against_no,
            'Vendor' => $i->purchaseOrder->vendor->name ?? null, 'Customer' => $i->isForCutting() ? ($i->job->customer->name ?? null) : null,
            'From' => $i->sourceLocation->name ?? null, 'To' => $i->destinationLocation->name ?? null, 'Date' => Ui::date($i->issue_date),
            'Vehicle' => $i->vehicle_no, 'Driver' => trim(($i->driver_name ?? '') . ' ' . ($i->driver_contact ?? '')) ?: null, 'Bags' => $i->no_of_bags,
            'Gate pass' => $i->needsGatePass() ? ($i->gate_out_at ? 'Left the gate ' . $i->gate_out_at->format('d-M-Y H:i') . ' · ' . ($i->gateOutUser->name ?? '') . ($i->gate_remarks ? ' · ' . $i->gate_remarks : '') : 'Waiting at the gate') : null,
            'Prepared by' => $i->prepared_by_name, 'Received by' => $i->received_by_name, 'Created by' => $i->creator->name ?? null, 'Remarks' => $i->remarks])];
        if ($i->isForCutting()) {
            $s[] = Ui::table('Fabric issued', ['Job line', 'Fabric', 'Lot', 'Grade', ['label' => 'Yards', 'align' => 'right'], ['label' => 'Meters', 'align' => 'right']],
                $i->items->map(fn($it) => [trim(($it->jobItem->pattern_code ?? '') . ' ' . ($it->jobItem->design ?? '')), $it->product->name ?? '', $it->lot_no, $it->grade,
                    Ui::qty($it->quantity_yd ?? Issuance::toYards((float) $it->quantity), 2), Ui::qty($it->quantity, 3)])->all());
        } else {
            $s[] = Ui::table('Items', ['Product', 'Lot', ['label' => 'Qty', 'align' => 'right'], ['label' => 'Bags', 'align' => 'right'], ['label' => 'Rate', 'align' => 'right'], ['label' => 'Amount', 'align' => 'right']],
                $i->items->map(fn($it) => [$it->product->name ?? '', $it->lot_no, Ui::qty($it->quantity, 3) . ' ' . ($it->product->measurementUnit->shortcode ?? ''), Ui::qty($it->bags, 2),
                    Ui::qty($it->rate, 4), Ui::money($it->amount)])->all(), ['Total', '', Ui::qty($i->total_quantity, 3), '', '', Ui::money($i->total_amount)]);
        }
        if ($i->purchaseOrder) $s[] = Ui::links(null, [Ui::link('purchase_orders', $i->purchase_order_id, $i->purchaseOrder->order_no, 'Purchase order')]);
        return ['title' => $i->issue_no, 'subtitle' => Issuance::TYPES[$i->issue_type]['label'] ?? '', 'sections' => $s];
    }

    public function actions(array $data, int $id): array
    {
        $i = $data['issuance'];
        $a = [];
        if ($i->awaitsGate() && $this->can('stock_movements.gate')) $a[] = $this->formAct('Check & let out (gate)', 'gate_out', ['id' => $id], ['style' => 'primary']);
        $a[] = ['label' => $i->needsGatePass() ? 'Print gate pass' : 'Print', 'print' => 'issuances.print', 'params' => ['id' => $id]];
        if (!$i->isForCutting() && !$i->isWarehouseToMill()) $a[] = $this->formAct('Edit', 'edit', ['id' => $id]);
        $a[] = $this->act('Reverse & delete', 'issuances.destroy', ['id' => $id], ['style' => 'danger', 'confirm' => 'Reverse and delete ' . $i->issue_no . '? Stock and ledger entries will be undone.']);
        return $a;
    }

    // ── forms ──
    public function forms(): array
    {
        $base = fn(bool $edit) => [
            'fields' => fn($src, $ctx) => $this->fields($src, $ctx, $edit ? $src['issuance'] : null),
            'values' => fn($src, $ctx) => $this->values($src, $ctx, $edit ? $src['issuance'] : null),
            'transform' => fn($in) => $this->transform($in),
        ];
        return [
            'create' => $base(false) + ['title' => fn($src) => 'Issue ' . (Issuance::TYPES[$src['type']]['label'] ?? ''), 'route' => 'issuances.store', 'source' => 'issuances.create',
                'source_query' => fn($ctx) => ['type' => $ctx['type'] ?? null, 'purchase_order_id' => $ctx['purchase_order_id'] ?? null], 'notes' => fn($src) => Issuance::TYPES[$src['type']]['help'] ?? null],
            'gate_out' => ['title' => 'Gate out — yarn', 'route' => 'issuances.gate_out', 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0], 'perm' => 'stock_movements.gate',
                'notes' => 'Check the yarn and bags against the issuance before letting it out.',
                'fields' => fn() => [Ui::input('vehicle_no', 'Vehicle no'), Ui::input('driver_name', 'Driver name'), Ui::input('driver_contact', 'Driver contact', 'phone'), Ui::input('gate_remarks', 'Gate remarks', 'textarea')],
                'values' => function ($src, $ctx) { $i = Issuance::find($ctx['id'] ?? 0); return ['vehicle_no' => $i->vehicle_no ?? '', 'driver_name' => $i->driver_name ?? '', 'driver_contact' => $i->driver_contact ?? '']; },
                'confirm' => 'Let this yarn out through the gate?'],
            'edit' => $base(true) + ['title' => fn($src) => 'Edit ' . $src['issuance']->issue_no, 'route' => 'issuances.update', 'method' => 'PUT',
                'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0], 'source' => 'issuances.edit', 'source_params' => fn($ctx) => ['id' => $ctx['id'] ?? 0]],
        ];
    }

    private function poDetails(int $poId, ?int $sourceId, ?int $exclude): array
    {
        if (!$poId) return [];
        $res = WebBridge::call('issuances.po_details', ['poId' => $poId], array_filter(['source_location_id' => $sourceId, 'exclude' => $exclude]));
        return $res['response'] instanceof \Illuminate\Http\JsonResponse ? $res['response']->getData(true) : [];
    }

    private function lotOptions(array $lots): array
    {
        $o = [['value' => '', 'label' => 'Any lot (oldest first)']];
        foreach ($lots as $lot => $q) $o[] = ['value' => (string) $lot, 'label' => $lot . ' — ' . Ui::qty($q, 3)];
        return $o;
    }

    private function fields(array $src, array $ctx, ?Issuance $iss): array
    {
        $type = $iss ? $iss->issue_type : ($src['type'] ?? null);
        $poId = (int) ($ctx['purchase_order_id'] ?? ($iss?->purchase_order_id ?? 0));
        $f = [Ui::input('issue_type', '', 'hidden')];
        if ($iss) {
            $f[] = Ui::input('_po', 'Against', 'info', ['value' => ($iss->purchaseOrder->order_no ?? '') . ' · ' . ($iss->purchaseOrder->vendor->name ?? '')]);
            $f[] = Ui::input('purchase_order_id', '', 'hidden');
        } else {
            $f[] = Ui::req(Ui::select('purchase_order_id', Issuance::TYPES[$type]['against'] ?? 'PO',
                Ui::options($src['orders'] ?? [], 'id', fn($o) => $o->order_no . ' · ' . ($o->vendor->name ?? '')), ['reload' => true]));
        }
        if ($type === 'greige_processing') {
            $d = $this->poDetails($poId, (int) ($ctx['source_location_id'] ?? ($iss?->source_location_id ?? 0)) ?: null, $iss?->id);
            $f[] = Ui::req(Ui::select('source_location_id', 'Issue from (mill location)', array_map(fn($s) => ['value' => (string) $s['id'],
                'label' => $s['name'] . ($s['can_issue'] ? '' : ' (not your location)')], $d['sources'] ?? []), ['reload' => true, 'help' => $poId ? null : 'Select the PO first']));
            if ($d) $f[] = Ui::input('_mill', 'PO', 'info', ['value' => Ui::qty($d['po_total'], 3) . ' ordered · ' . Ui::qty($d['issued'], 3) . ' already issued']);
        } else {
            $f[] = Ui::req(Ui::select('source_location_id', 'Issue from (warehouse)', Ui::options($src['warehouses'] ?? []), ['reload' => true]));
        }
        $f[] = Ui::req(Ui::input('issue_date', 'Issue date', 'date'));

        if ($type === 'greige_processing') {
            $f[] = ['type' => 'lines', 'name' => 'items', 'label' => 'Greige to issue', 'title_field' => '_name', 'help' => 'Enter the meters for each greige you issue; leave others blank.', 'fields' => [
                Ui::input('product_id', '', 'hidden'), Ui::input('_avail', 'At the mill', 'info'),
                Ui::select('lot_no', 'Lot', [], ['options_from' => '_lots']),
                Ui::select('purchase_order_item_id', 'PO line', [], ['options_from' => '_po_items']),
                Ui::input('quantity', 'Quantity (m)', 'number'), Ui::input('bags', 'Bags', 'number')]];
        } else {
            $f[] = ['type' => 'lines', 'name' => 'items', 'label' => 'Yarn to issue', 'add' => false, 'title_field' => '_name', 'fields' => [
                Ui::input('product_id', '', 'hidden'), Ui::input('_req', 'Required / issued', 'info'), Ui::input('_avail', 'Remaining / in warehouse', 'info'),
                Ui::select('lot_no', 'Lot', [], ['options_from' => '_lots']),
                Ui::input('quantity', 'Issue qty', 'number'), Ui::input('bags', 'Bags', 'number')]];
        }
        $f[] = Ui::input('vehicle_no', 'Vehicle no');
        $f[] = Ui::input('driver_name', 'Driver name');
        $f[] = Ui::input('driver_contact', 'Driver contact', 'phone');
        $f[] = Ui::input('prepared_by_name', 'Prepared by');
        $f[] = Ui::input('received_by_name', 'Received by (mill representative)');
        $f[] = Ui::input('remarks', 'Remarks', 'textarea');
        $f[] = Ui::input('attachments', 'Attachments', 'file', ['multiple' => true]);
        return $f;
    }

    private function values(array $src, array $ctx, ?Issuance $iss): array
    {
        $type = $iss ? $iss->issue_type : ($src['type'] ?? null);
        $changed = $ctx['_changed'] ?? '';
        $v = [];
        if ($changed === '') {
            $v = ['issue_type' => $type, 'issue_date' => Ui::ymd($iss?->issue_date) ?? now()->toDateString(), 'prepared_by_name' => $iss->prepared_by_name ?? auth()->user()->name];
            if ($iss) {
                foreach (['purchase_order_id', 'source_location_id', 'vehicle_no', 'driver_name', 'driver_contact', 'received_by_name', 'remarks'] as $k) $v[$k] = (string) ($iss->$k ?? '');
            } elseif ($type !== 'greige_processing') {
                $v['source_location_id'] = (string) (collect($src['warehouses'] ?? [])->first()->id ?? '');
            }
            if (!empty($src['preselectPo']) && !$iss) $v['purchase_order_id'] = (string) $src['preselectPo'];
        }
        $poId = (int) ($ctx['purchase_order_id'] ?? ($v['purchase_order_id'] ?? ($iss?->purchase_order_id ?? 0)));
        if (!$poId || !($changed === '' || in_array($changed, ['purchase_order_id', 'source_location_id'], true))) return $v;

        $source = (int) ($ctx['source_location_id'] ?? ($v['source_location_id'] ?? 0)) ?: null;
        $d = $this->poDetails($poId, $source, $iss?->id);
        $existing = $iss ? $iss->items : collect();
        if (($d['type'] ?? '') === 'weaving') {
            $v['items'] = array_map(function ($l) use ($existing) {
                $pre = $existing->firstWhere('product_id', $l['product_id']);
                return ['product_id' => $l['product_id'], '_name' => $l['product_name'] . ' (' . $l['role'] . ')',
                    '_req' => Ui::qty($l['required'], 3) . ' / ' . Ui::qty($l['issued'], 3), '_avail' => Ui::qty($l['remaining'], 3) . ' / ' . Ui::qty($l['available'], 3),
                    '_lots' => $this->lotOptions((array) $l['lots']), 'lot_no' => (string) ($pre->lot_no ?? ''), 'quantity' => $pre ? (float) $pre->quantity : '', 'bags' => $pre->bags ?? ''];
            }, $d['lines'] ?? []);
        } elseif (($d['type'] ?? '') === 'processing') {
            if (!isset($ctx['source_location_id']) && !$iss) $v['source_location_id'] = (string) ($d['source_id'] ?? '');
            $poItems = array_merge([['value' => '', 'label' => '—']], array_map(fn($p) => ['value' => (string) $p['id'], 'label' => $p['label'] . ' · ' . Ui::qty($p['quantity'], 3)], $d['po_items'] ?? []));
            $v['items'] = array_map(function ($st) use ($existing, $poItems) {
                $pre = $existing->firstWhere('product_id', $st['product_id']);
                return ['product_id' => $st['product_id'], '_name' => $st['product_name'], '_avail' => Ui::qty($st['available'], 3) . ' m',
                    '_lots' => $this->lotOptions((array) $st['lots']), '_po_items' => $poItems, 'lot_no' => (string) ($pre->lot_no ?? ''),
                    'purchase_order_item_id' => (string) ($pre->purchase_order_item_id ?? ''), 'quantity' => $pre ? (float) $pre->quantity : '', 'bags' => $pre->bags ?? ''];
            }, $d['stock'] ?? []);
        }
        return $v;
    }

    private function transform(array $in): array
    {
        $in['items'] = array_values(array_filter(array_map(fn($l) => array_map(fn($x) => $x === '' ? null : $x, $l), $in['items'] ?? []),
            fn($l) => (float) ($l['quantity'] ?? 0) > 0));
        foreach (['vehicle_no', 'driver_name', 'driver_contact'] as $k) if (($in[$k] ?? null) === '') $in[$k] = null;
        return $in;
    }
}
