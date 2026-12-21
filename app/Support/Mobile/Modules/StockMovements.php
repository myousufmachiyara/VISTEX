<?php

namespace App\Support\Mobile\Modules;

use App\Models\StockMovement;
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** Stock movements / gate passes: request → in-charge approval → gate out → receive (mill lot #). */
class StockMovements extends Module
{
    public string $key = 'stock_movements';
    public string $title = 'Stock Movements';
    public string $icon = 'local_shipping';
    public string $group = 'Production';
    public int $order = 40;
    public ?string $perm = 'stock_movements.index';
    public ?string $indexRoute = 'stock_movements.index';
    public ?string $showRoute = 'stock_movements.show';
    public array $fileRoutes = ['stock_movements.gate_pass'];

    public function items(array $data, Request $r): iterable { return $data['movements'] ?? []; }
    public function row($m): array
    {
        return ['id' => $m->id, 'title' => $m->movement_no, 'subtitle' => ($m->fromLocation->name ?? '') . ' → ' . $m->destination_name,
            'meta' => (StockMovement::TYPES[$m->movement_type] ?? ($m->isSale() ? 'Sale delivery' : $m->movement_type)) . ' · ' . $m->items->map(fn($i) => ($i->product->name ?? '') . ' ' . Ui::qty($i->quantity, 3))->implode(', '),
            'status' => $m->status_label, 'date' => Ui::date($m->movement_date)];
    }
    public function filters(array $data, Request $r): array
    {
        return [Ui::select('status', 'Status', Ui::pairs(StockMovement::STATUS_LABELS)),
            Ui::select('type', 'Type', Ui::pairs(StockMovement::TYPES + [StockMovement::SALE => 'Sale delivery']))];
    }
    public function createForms(): array { return [['form' => 'create', 'label' => 'New stock movement']]; }

    public function detail(array $data, int $id): array
    {
        $m = $data['movement'];
        $s = [Ui::fields(null, ['Type' => StockMovement::TYPES[$m->movement_type] ?? ($m->isSale() ? 'Sale delivery' : $m->movement_type),
            'From' => ($m->fromLocation->name ?? '') . ($m->fromLocation?->vendor ? ' (' . $m->fromLocation->vendor->name . ')' : ''), 'To' => $m->destination_name,
            'Date' => Ui::date($m->movement_date), 'Processing PO' => $m->purchaseOrder->order_no ?? null, 'Mill lot #' => $m->lot_no,
            'Vehicle' => $m->vehicle_no, 'Driver' => trim(($m->driver_name ?? '') . ' ' . ($m->driver_contact ?? '')) ?: null,
            'Rejected' => $m->status === StockMovement::REJECTED ? $m->rejection_reason : null,
            'Note' => in_array($m->status, [StockMovement::PENDING, StockMovement::CANCELLED], true) ? $m->rejection_reason : null, 'Remarks' => $m->remarks,
            'Gate remarks' => $m->gate_remarks, 'Receiving remarks' => $m->receive_remarks])];
        $rows = [];
        foreach ($m->items as $n => $it) {
            $taken = $data['lots'][$it->product_id] ?? collect();
            $lot = $taken->isNotEmpty() ? $taken->map(fn($r) => ($r->lot_no ?? 'no lot') . ': ' . Ui::qty(-$r->quantity, 3))->implode(' · ') : ($it->source_lot_no ?? 'Any (oldest first)');
            $rows[] = [$n + 1, ($it->product->name ?? '') . ($it->source_status === 'reprocess' || $it->source_grade ? ' (' . $it->source_label . ')' : ''), $lot,
                Ui::qty($it->quantity, 3) . ' ' . ($it->product->measurementUnit->shortcode ?? ''), (float) $it->amount ? Ui::money($it->amount) : '—'];
        }
        $s[] = Ui::table('Items', ['#', 'Item', 'Lot (source)', ['label' => 'Qty', 'align' => 'right'], ['label' => 'Value', 'align' => 'right']], $rows);
        $s[] = Ui::fields('Progress', ['Requested' => trim(($m->creator->name ?? '') . ' · ' . $m->created_at?->format('d-M H:i')),
            'Approved' => $m->approved_at ? ($m->approver->name ?? '') . ' · ' . $m->approved_at->format('d-M H:i') : null,
            ($m->needsGateExit() ? 'Left through the gate' : 'Left the mill') => $m->dispatched_at ? ($m->dispatcher->name ?? '') . ' · ' . $m->dispatched_at->format('d-M H:i') : null,
            'Received' => $m->received_at ? ($m->receiver->name ?? '') . ' · ' . $m->received_at->format('d-M H:i') : null]);
        if (!empty($m->corrections)) {
            $line = fn($x) => ($x['from'] ?? '') . ' → ' . ($x['to'] ?? '') . ' · ' . collect($x['items'] ?? [])->map(fn($i) => $i['product'] . ($i['lot'] ? ' (' . $i['lot'] . ')' : '') . ' ' . Ui::qty($i['qty'], 3))->implode(', ');
            $s[] = Ui::text('Correction history', collect($m->corrections)->map(fn($c) => ucfirst($c['action'] ?? '') . ' ' . ($c['at'] ?? '') . ' by ' . ($c['by'] ?? '') . ' — ' . ($c['reason'] ?? '')
                . (!empty($c['before']) ? "\n  Before: " . $line($c['before']) : '') . (!empty($c['after']) ? "\n  After: " . $line($c['after']) : ''))->implode("\n\n"));
        }
        if ($m->purchaseOrder) $s[] = Ui::links(null, [Ui::link('purchase_orders', $m->purchase_order_id, $m->purchaseOrder->order_no, 'Processing PO')]);
        return ['title' => $m->movement_no, 'subtitle' => ($m->fromLocation->name ?? '') . ' → ' . $m->destination_name, 'status' => $m->status_label, 'sections' => $s];
    }

    public function actions(array $data, int $id): array
    {
        $m = $data['movement'];
        $u = auth()->user();
        $a = [];
        if ($m->canBeEditedBy($u)) $a[] = $this->formAct('Edit', 'edit', ['id' => $id]);
        if ($m->status === StockMovement::PENDING && $m->canBeApprovedBy($u)) {
            $a[] = $this->act('Approve', 'stock_movements.approve', ['id' => $id], ['style' => 'primary', 'confirm' => 'Approve ' . $m->movement_no . '?']);
            $a[] = $this->act('Reject', 'stock_movements.reject', ['id' => $id], ['style' => 'danger', 'prompt' => ['name' => 'reason', 'label' => 'Reason', 'required' => true]]);
        }
        if ($m->status === StockMovement::APPROVED) {
            if ($this->can('stock_movements.gate')) $a[] = $this->formAct('Gate out (verify & let out)', 'gate_out', ['id' => $id], ['style' => 'primary']);
            if ($m->canBeRevertedBy($u)) $a[] = $this->act('Revert approval', 'stock_movements.revert', ['id' => $id], ['style' => 'danger',
                'prompt' => ['name' => 'reason', 'label' => 'What was wrong? (back to Pending to correct it)', 'required' => true]]);
            if ($m->canBeApprovedBy($u)) $a[] = $this->act('Cancel gate pass', 'stock_movements.reject', ['id' => $id], ['style' => 'danger', 'prompt' => ['name' => 'reason', 'label' => 'Reason', 'required' => true]]);
        }
        if ($m->canBeFixedInTransitBy($u)) {
            $a[] = $this->formAct('Correct in transit', 'correct', ['id' => $id]);
            $a[] = $this->act('Cancel in transit', 'stock_movements.cancel_transit', ['id' => $id], ['style' => 'danger',
                'prompt' => ['name' => 'reason', 'label' => 'Why cancel? (stock goes back to the source)', 'required' => true]]);
        }
        if ($m->status === StockMovement::DISPATCHED && $m->canBeReceivedBy($u)) $a[] = $this->formAct('Receive', 'receive', ['id' => $id], ['style' => 'primary']);
        if (in_array($m->status, [StockMovement::APPROVED, StockMovement::DISPATCHED, StockMovement::RECEIVED], true)) {
            $a[] = ['label' => 'Gate pass', 'print' => 'stock_movements.gate_pass', 'params' => ['id' => $id]];
        }
        return $a;
    }

    public function forms(): array
    {
        return [
            'create' => [
                'title' => 'New stock movement', 'route' => 'stock_movements.store', 'source' => 'stock_movements.create',
                'source_query' => fn($ctx) => ['purchase_order_id' => $ctx['purchase_order_id'] ?? null],
                'fields' => function ($src, $ctx) {
                    $type = $ctx['movement_type'] ?? 'warehouse_to_warehouse';
                    $locs = collect($src['locations'] ?? []);
                    $own = $locs->whereNull('vendor_id'); $ven = $locs->whereNotNull('vendor_id');
                    [$from, $to] = match ($type) { 'warehouse_to_vendor' => [$own, $ven], 'vendor_to_warehouse' => [$ven, $own], default => [$own, $own] };
                    $lab = fn($l) => $l->name . ($l->vendor ? ' (' . $l->vendor->name . ')' : '');
                    $f = [Ui::req(Ui::select('movement_type', 'Type', Ui::pairs(StockMovement::TYPES), ['reload' => true])),
                        Ui::req(Ui::select('from_location_id', 'From', Ui::options($from, 'id', $lab))),
                        Ui::req(Ui::select('to_location_id', 'To', Ui::options($to, 'id', $lab))),
                        Ui::req(Ui::input('movement_date', 'Date', 'date'))];
                    if ($type === 'warehouse_to_vendor') {
                        $f[] = Ui::select('purchase_order_id', 'Processing PO (greige to the mill)', Ui::options($src['processingPos'] ?? [], 'id', fn($o) => $o->order_no . ' · ' . ($o->vendor->name ?? '')));
                    }
                    $f[] = ['type' => 'lines', 'name' => 'items', 'label' => 'Items', 'min' => 1, 'fields' => [
                        Ui::req(Ui::select('product_id', 'Product', Ui::options($src['products'] ?? [], 'id', fn($p) => $p->name . ' · ' . ($p->category->name ?? '')))),
                        Ui::input('source_lot_no', 'Lot #', 'text', ['help' => 'Blank = any lot, oldest first']),
                        Ui::req(Ui::input('quantity', 'Quantity', 'number'))]];
                    $f[] = Ui::input('remarks', 'Remarks', 'textarea');
                    $f[] = Ui::input('attachments', 'Attachments', 'file', ['multiple' => true]);
                    return $f;
                },
                'values' => fn($src, $ctx) => empty($ctx['_changed']) ? ['movement_type' => 'warehouse_to_warehouse', 'movement_date' => now()->toDateString(),
                    'purchase_order_id' => (string) ($src['preselectPo'] ?? '')] : [],
                'transform' => function ($in) {
                    foreach ($in['items'] ?? [] as $i => $l) if (($l['source_lot_no'] ?? '') === '') $in['items'][$i]['source_lot_no'] = null;
                    if (($in['purchase_order_id'] ?? '') === '') $in['purchase_order_id'] = null;
                    return $in;
                },
            ],
            'edit' => [
                'title' => fn($src) => 'Edit ' . $src['movement']->movement_no, 'route' => 'stock_movements.update', 'method' => 'PUT',
                'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0], 'source' => 'stock_movements.edit', 'source_params' => fn($ctx) => ['id' => $ctx['id'] ?? 0], 'perm' => 'stock_movements.create',
                'source_query' => fn($ctx) => ['purchase_order_id' => $ctx['purchase_order_id'] ?? null],
                'fields' => function ($src, $ctx) {
                    $type = $ctx['movement_type'] ?? ($src['movement']->movement_type ?? 'warehouse_to_warehouse');
                    $locs = collect($src['locations'] ?? []);
                    $own = $locs->whereNull('vendor_id'); $ven = $locs->whereNotNull('vendor_id');
                    [$from, $to] = match ($type) { 'warehouse_to_vendor' => [$own, $ven], 'vendor_to_warehouse' => [$ven, $own], default => [$own, $own] };
                    $lab = fn($l) => $l->name . ($l->vendor ? ' (' . $l->vendor->name . ')' : '');
                    $f = [Ui::req(Ui::select('movement_type', 'Type', Ui::pairs(StockMovement::TYPES), ['reload' => true])),
                        Ui::req(Ui::select('from_location_id', 'From', Ui::options($from, 'id', $lab))),
                        Ui::req(Ui::select('to_location_id', 'To', Ui::options($to, 'id', $lab))),
                        Ui::req(Ui::input('movement_date', 'Date', 'date'))];
                    if ($type === 'warehouse_to_vendor') {
                        $f[] = Ui::select('purchase_order_id', 'Processing PO (greige to the mill)', Ui::options($src['processingPos'] ?? [], 'id', fn($o) => $o->order_no . ' · ' . ($o->vendor->name ?? '')));
                    }
                    $f[] = ['type' => 'lines', 'name' => 'items', 'label' => 'Items', 'min' => 1, 'fields' => [
                        Ui::req(Ui::select('product_id', 'Product', Ui::options($src['products'] ?? [], 'id', fn($p) => $p->name . ' · ' . ($p->category->name ?? '')))),
                        Ui::input('source_lot_no', 'Lot #', 'text', ['help' => 'Blank = any lot, oldest first']),
                        Ui::req(Ui::input('quantity', 'Quantity', 'number'))]];
                    $f[] = Ui::input('remarks', 'Remarks', 'textarea');
                    $f[] = Ui::input('attachments', 'Attachments', 'file', ['multiple' => true]);
                    return $f;
                },
                'values' => function ($src, $ctx) {
                    $m = $src['movement'];
                    if (!empty($ctx['_changed'])) return [];
                    return ['movement_type' => $m->movement_type, 'from_location_id' => (string) $m->from_location_id, 'to_location_id' => (string) $m->to_location_id,
                        'movement_date' => Ui::ymd($m->movement_date), 'purchase_order_id' => (string) ($m->purchase_order_id ?? ''), 'remarks' => $m->remarks,
                        'items' => $m->items->map(fn($i) => ['product_id' => (string) $i->product_id, 'source_lot_no' => $i->source_lot_no ?? '', 'quantity' => (float) $i->quantity])->all()];
                },
                'transform' => function ($in) {
                    foreach ($in['items'] ?? [] as $i => $l) if (($l['source_lot_no'] ?? '') === '') $in['items'][$i]['source_lot_no'] = null;
                    if (($in['purchase_order_id'] ?? '') === '') $in['purchase_order_id'] = null;
                    return $in;
                },
            ],
            'correct' => [
                'title' => fn($src) => 'Correct ' . $src['movement']->movement_no, 'route' => 'stock_movements.correct',
                'notes' => 'Already left the gate. Fix what was typed wrong; its stock entries are re-posted as corrected and it stays In Transit.',
                'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0], 'source' => 'stock_movements.correct_form', 'source_params' => fn($ctx) => ['id' => $ctx['id'] ?? 0], 'perm' => 'stock_movements.index',
                'source_query' => fn($ctx) => ['purchase_order_id' => $ctx['purchase_order_id'] ?? null],
                'fields' => function ($src, $ctx) {
                    $type = $ctx['movement_type'] ?? ($src['movement']->movement_type ?? 'warehouse_to_warehouse');
                    $locs = collect($src['locations'] ?? []);
                    $own = $locs->whereNull('vendor_id'); $ven = $locs->whereNotNull('vendor_id');
                    [$from, $to] = match ($type) { 'warehouse_to_vendor' => [$own, $ven], 'vendor_to_warehouse' => [$ven, $own], default => [$own, $own] };
                    $lab = fn($l) => $l->name . ($l->vendor ? ' (' . $l->vendor->name . ')' : '');
                    $f = [Ui::req(Ui::input('correction_reason', 'Reason for correction', 'text', ['help' => 'e.g. wrong item selected'])), Ui::input('movement_type', '', 'hidden'),
                        Ui::req(Ui::select('from_location_id', 'From', Ui::options($from, 'id', $lab))),
                        Ui::req(Ui::select('to_location_id', 'To', Ui::options($to, 'id', $lab))),
                        Ui::req(Ui::input('movement_date', 'Date', 'date'))];
                    if ($type === 'warehouse_to_vendor') {
                        $f[] = Ui::select('purchase_order_id', 'Processing PO (greige to the mill)', Ui::options($src['processingPos'] ?? [], 'id', fn($o) => $o->order_no . ' · ' . ($o->vendor->name ?? '')));
                    }
                    $f[] = ['type' => 'lines', 'name' => 'items', 'label' => 'Items', 'min' => 1, 'fields' => [
                        Ui::req(Ui::select('product_id', 'Product', Ui::options($src['products'] ?? [], 'id', fn($p) => $p->name . ' · ' . ($p->category->name ?? '')))),
                        Ui::input('source_lot_no', 'Lot #', 'text', ['help' => 'Blank = any lot, oldest first']),
                        Ui::req(Ui::input('quantity', 'Quantity', 'number'))]];
                    $f[] = Ui::input('remarks', 'Remarks', 'textarea');
                    $f[] = Ui::input('attachments', 'Attachments', 'file', ['multiple' => true]);
                    return $f;
                },
                'values' => function ($src, $ctx) {
                    $m = $src['movement'];
                    if (!empty($ctx['_changed'])) return [];
                    return ['movement_type' => $m->movement_type, 'from_location_id' => (string) $m->from_location_id, 'to_location_id' => (string) $m->to_location_id,
                        'movement_date' => Ui::ymd($m->movement_date), 'purchase_order_id' => (string) ($m->purchase_order_id ?? ''), 'remarks' => $m->remarks,
                        'items' => $m->items->map(fn($i) => ['product_id' => (string) $i->product_id, 'source_lot_no' => $i->source_lot_no ?? '', 'quantity' => (float) $i->quantity])->all()];
                },
                'transform' => function ($in) {
                    foreach ($in['items'] ?? [] as $i => $l) if (($l['source_lot_no'] ?? '') === '') $in['items'][$i]['source_lot_no'] = null;
                    if (($in['purchase_order_id'] ?? '') === '') $in['purchase_order_id'] = null;
                    return $in;
                },
            ],
            'gate_out' => ['title' => 'Gate out', 'route' => 'stock_movements.gate_out', 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
                'notes' => 'Check the goods against the gate pass before letting them out.',
                'fields' => fn() => [Ui::input('vehicle_no', 'Vehicle no'), Ui::input('driver_name', 'Driver name'), Ui::input('driver_contact', 'Driver contact', 'phone'),
                    Ui::input('gate_remarks', 'Gate remarks', 'textarea'), Ui::input('gate_images', 'Photos', 'file', ['multiple' => true])],
                'values' => function ($src, $ctx) {
                    $m = StockMovement::find($ctx['id'] ?? 0);
                    return ['vehicle_no' => $m->vehicle_no ?? '', 'driver_name' => $m->driver_name ?? '', 'driver_contact' => $m->driver_contact ?? ''];
                }],
            'receive' => ['title' => 'Receive', 'route' => 'stock_movements.receive', 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
                'fields' => function ($src, $ctx) {
                    $m = StockMovement::find($ctx['id'] ?? 0);
                    $need = $m && $m->needsMillLot();
                    return [Ui::input('lot_no', 'Mill lot #', 'text', ['required' => $need, 'help' => $need ? 'Lot # given by the mill' : 'Optional']), Ui::input('remarks', 'Remarks', 'textarea')];
                }],
        ];
    }
}
