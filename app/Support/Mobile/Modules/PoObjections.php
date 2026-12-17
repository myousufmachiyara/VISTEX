<?php

namespace App\Support\Mobile\Modules;

use App\Models\PurchaseOrderObjection;
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** PO objections raised at the gate / inspection, and their resolution. */
class PoObjections extends Module
{
    public string $key = 'po_objections';
    public string $title = 'PO Objections';
    public string $icon = 'report';
    public string $group = 'Purchase';
    public int $order = 15;
    public ?string $perm = 'purchase_orders.index';
    public ?string $indexRoute = 'purchase_order_objections.index';

    public function detailWithoutRoute(): bool { return true; }
    public function items(array $data, Request $r): iterable { return $data['objections'] ?? []; }
    public function row($o): array
    {
        return ['id' => $o->id, 'title' => $o->purchaseOrder->order_no ?? ('#' . $o->id), 'subtitle' => $o->purchaseOrder->vendor->name ?? '',
            'meta' => \Illuminate\Support\Str::limit((string) $o->remarks, 80), 'status' => $o->status, 'date' => Ui::date($o->created_at)];
    }
    public function filters(array $data, Request $r): array { return [Ui::select('status', 'Status', Ui::pairs(['Open' => 'Open', 'Resolved' => 'Resolved']))]; }

    public function detail(array $data, int $id): array
    {
        $o = PurchaseOrderObjection::with('purchaseOrder.vendor', 'raisedBy', 'resolvedBy')->findOrFail($id);
        $s = [Ui::fields(null, ['PO' => $o->purchaseOrder->order_no ?? null, 'Vendor' => $o->purchaseOrder->vendor->name ?? null, 'Raised by' => $o->raisedBy->name ?? null,
            'Raised on' => Ui::date($o->created_at), 'Resolved by' => $o->resolvedBy->name ?? null, 'Resolved on' => Ui::date($o->resolved_at)]), Ui::text('Remarks', $o->remarks)];
        if ($o->purchaseOrder) $s[] = Ui::links(null, [Ui::link('purchase_orders', $o->purchase_order_id, $o->purchaseOrder->order_no, 'Purchase order')]);
        return ['title' => 'Objection · ' . ($o->purchaseOrder->order_no ?? ''), 'status' => $o->status, 'sections' => $s];
    }

    public function actions(array $data, int $id): array
    {
        $o = PurchaseOrderObjection::find($id);
        return $o && $o->status === 'Open' ? [$this->act('Mark resolved', 'purchase_order_objections.resolve', ['id' => $id],
            ['style' => 'primary', 'prompt' => ['name' => 'resolution_notes', 'label' => 'Resolution notes (optional)', 'required' => false]])] : [];
    }
}
