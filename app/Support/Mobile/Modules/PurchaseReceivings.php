<?php

namespace App\Support\Mobile\Modules;

use App\Models\PurchaseReceiving;
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** GRN — receivings logged against a gate challan: approve / reject / revert, edit, QC, purchase returns, print. */
class PurchaseReceivings extends Module
{
    public string $key = 'purchase_receivings';
    public string $title = 'Receivings (GRN)';
    public string $icon = 'inventory';
    public string $group = 'Purchase';
    public int $order = 30;
    public ?string $perm = 'purchase_receivings.index';
    public ?string $indexRoute = 'purchase_receivings.index';
    public ?string $showRoute = 'purchase_receivings.show';
    public array $fileRoutes = ['purchase_receivings.print'];
    public array $targetRoutes = ['purchase_receivings.edit'];

    private const STATUSES = ['PendingApproval' => 'Pending Approval', 'Approved' => 'Approved', 'Rejected' => 'Rejected'];

    public function items(array $data, Request $r): iterable { return $data['receivings'] ?? []; }
    public function row($g): array
    {
        return ['id' => $g->id, 'title' => $g->receiving_no, 'subtitle' => $g->purchaseOrder->vendor->name ?? '',
            'meta' => ($g->purchaseOrder->order_no ?? '') . ' · ' . ($g->challan->challan_no ?? ''), 'status' => self::STATUSES[$g->status] ?? $g->status,
            'amount' => Ui::money($g->amount), 'date' => Ui::date($g->receiving_date)];
    }
    public function filters(array $data, Request $r): array { return [Ui::select('status', 'Status', Ui::pairs(self::STATUSES))]; }
    public function createForms(): array { return []; }

    public function detail(array $data, int $id): array
    {
        $g = $data['receiving'];
        $po = $g->purchaseOrder;
        $s = [Ui::fields(null, ['PO' => $po->order_no ?? null, 'Challan' => $g->challan->challan_no ?? null, 'Vendor' => $po->vendor->name ?? null,
            'Category' => $po->category->name ?? null, 'Date' => Ui::date($g->receiving_date), 'Approved by' => $g->approver->name ?? null,
            'Rejected' => $g->status === 'Rejected' ? $g->rejection_reason : null, 'Remarks' => $g->remarks])];
        $rows = [];
        foreach ($g->items as $i) {
            $ret = $i->quantity_rejected > 0 ? ($i->quantity_pending_return > 0 ? Ui::qty($i->quantity_pending_return, 3) . ' pending return' : 'Returned') : '—';
            $rows[] = [($i->product->name ?? '') . ($i->grade_label ? ' (' . $i->grade_label . ')' : ''), Ui::qty($i->quantity_received, 3), Ui::qty($i->quantity_rejected, 3),
                Ui::qty($i->quantity_accepted, 3), Ui::money($i->amount), $ret];
        }
        $s[] = Ui::table('Items', ['Product', ['label' => 'Received', 'align' => 'right'], ['label' => 'Rejected', 'align' => 'right'], ['label' => 'Accepted', 'align' => 'right'],
            ['label' => 'Amount', 'align' => 'right'], 'Return'], $rows, ['Total', '', '', '', Ui::money($g->amount), '']);
        if (($po->type ?? null) === 'processing') {
            $used = collect($g->greige_consumed_meta ?? [])->map(fn($x) => 'lot ' . ($x['lot_no'] ?? '—') . ': ' . Ui::qty($x['quantity'], 3) . ' m')->implode(' · ');
            $s[] = Ui::fields('Cost', [($po->isReprocess() ? 'Fabric value' : 'Greige used') => Ui::money($g->greige_cost_amount), 'Processing charge' => Ui::money($g->processing_charge_amount),
                'Final delivery' => $g->is_final_receiving ? 'Yes' : null, 'Greige used at the mill' => $used ?: 'none',
                'QC' => $g->qc_status ? ($g->qcInspection ? $g->qcInspection->qc_no . ' — ' . $g->qcInspection->status : 'Pending') : null]);
            if ($g->qcInspection) $s[] = Ui::links(null, [Ui::link('qc_inspections', $g->qcInspection->id, $g->qcInspection->qc_no, 'QC inspection')]);
        }
        $links = [];
        if ($po) $links[] = Ui::link('purchase_orders', $po->id, $po->order_no, 'Purchase order');
        if ($links) $s[] = Ui::links('Related', $links);
        return ['title' => $g->receiving_no, 'subtitle' => $po->vendor->name ?? '', 'status' => self::STATUSES[$g->status] ?? $g->status, 'sections' => $s];
    }

    public function actions(array $data, int $id): array
    {
        $g = $data['receiving'];
        $manage = $g->canBeApprovedBy(auth()->user());
        $isPurchase = ($g->purchaseOrder->type ?? null) === 'purchase';
        $a = [];
        if ($g->status === 'PendingApproval' && $manage) {
            $a[] = $this->act('Approve', 'purchase_receivings.approve', ['id' => $id], ['style' => 'primary', 'confirm' => 'Approve ' . $g->receiving_no . '? Stock, vendor ledger and PDC will be posted.']);
            $a[] = $this->act('Reject', 'purchase_receivings.reject', ['id' => $id], ['style' => 'danger', 'prompt' => ['name' => 'reason', 'label' => 'Reason for rejection', 'required' => true]]);
            if ($isPurchase) $a[] = $this->formAct('Edit GRN', 'edit', ['id' => $id]);
        }
        if ($isPurchase && $manage && $g->status === 'Approved') {
            $a[] = $this->act('Revert approval', 'purchase_receivings.unapprove', ['id' => $id], ['style' => 'danger', 'prompt' => ['name' => 'reason', 'label' => 'Why revert?', 'required' => true]]);
        }
        if ($g->status === 'Approved' && $g->items->contains(fn($i) => $i->quantity_pending_return > 0)) {
            $a[] = $this->formAct('Return rejected goods', 'create', ['receiving_id' => $id], ['module' => 'purchase_returns']);
        }
        if (($g->purchaseOrder->type ?? null) === 'processing' && $g->qc_status && !$g->qcInspection && $this->can('qc_inspections.create')) {
            $a[] = $this->act('Start QC', 'qc_inspections.start', ['receivingId' => $id]);
        }
        if ($g->challan_id) $a[] = ['label' => 'Print GRN', 'print' => 'purchase_receivings.print', 'params' => ['id' => $id]];
        return $a;
    }

    public function forms(): array
    {
        return ['edit' => [
            'title' => fn($src) => 'Edit ' . $src['receiving']->receiving_no, 'route' => 'purchase_receivings.update', 'method' => 'PUT',
            'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0], 'source' => 'purchase_receivings.edit', 'source_params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
            'fields' => fn($src, $ctx) => [
                Ui::req(Ui::input('receiving_date', 'Receiving date', 'date')),
                ['type' => 'lines', 'name' => 'items', 'label' => 'Items', 'add' => false, 'remove' => false, 'title_field' => '_name', 'fields' => [
                    Ui::input('id', '', 'hidden'),
                    Ui::req(Ui::input('quantity_received', 'Received', 'number')), Ui::input('quantity_rejected', 'Rejected', 'number')]],
                Ui::input('remarks', 'Remarks', 'textarea'),
            ],
            'values' => fn($src) => ['receiving_date' => Ui::ymd($src['receiving']->receiving_date), 'remarks' => $src['receiving']->remarks,
                'items' => $src['receiving']->items->map(fn($i) => ['id' => $i->id, '_name' => $i->product->name ?? '',
                    'quantity_received' => (float) $i->quantity_received, 'quantity_rejected' => (float) $i->quantity_rejected])->all()],
            // the web form keys lines by GRN item id: items[{id}][quantity_received]
            'transform' => function ($in) {
                $items = [];
                foreach ($in['items'] ?? [] as $l) $items[$l['id']] = ['quantity_received' => $l['quantity_received'], 'quantity_rejected' => $l['quantity_rejected'] ?? 0];
                $in['items'] = $items;
                return $in;
            },
        ]];
    }
}
