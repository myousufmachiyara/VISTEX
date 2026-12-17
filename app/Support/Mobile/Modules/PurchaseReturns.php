<?php

namespace App\Support\Mobile\Modules;

use App\Models\{PurchaseReceiving, PurchaseReturn};
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** Purchase returns — rejected goods sent back to the supplier against a GRN. */
class PurchaseReturns extends Module
{
    public string $key = 'purchase_returns';
    public string $title = 'Purchase Returns';
    public string $icon = 'undo';
    public string $group = 'Purchase';
    public int $order = 60;
    public ?string $perm = 'purchase_returns.index';
    public ?string $indexRoute = 'purchase_returns.index';

    public function detailWithoutRoute(): bool { return true; }
    public function items(array $data, Request $r): iterable { return $data['returns'] ?? []; }
    public function row($x): array
    {
        $g = $x->purchaseReceiving;
        return ['id' => $x->id, 'title' => $x->return_no, 'subtitle' => $g->purchaseOrder->vendor->name ?? '',
            'meta' => ($g->receiving_no ?? '') . ' · ' . $x->items->map(fn($i) => ($i->purchaseReceivingItem->product->name ?? '') . ' ' . Ui::qty($i->quantity_returned, 3))->implode(', '),
            'date' => Ui::date($x->return_date)];
    }
    public function createForms(): array { return []; }

    public function detail(array $data, int $id): array
    {
        $x = PurchaseReturn::with('purchaseReceiving.purchaseOrder.vendor', 'items.purchaseReceivingItem.product')->findOrFail($id);
        $g = $x->purchaseReceiving;
        $s = [Ui::fields(null, ['GRN' => $g->receiving_no ?? null, 'Vendor' => $g->purchaseOrder->vendor->name ?? null, 'Date' => Ui::date($x->return_date), 'Remarks' => $x->remarks,
            'Proof images' => count($x->proof_images ?? []) ?: null])];
        $s[] = Ui::table('Returned', ['Product', ['label' => 'Qty', 'align' => 'right']], $x->items->map(fn($i) => [$i->purchaseReceivingItem->product->name ?? '', Ui::qty($i->quantity_returned, 3)])->all());
        if ($g) $s[] = Ui::links(null, [Ui::link('purchase_receivings', $g->id, $g->receiving_no, 'Receiving')]);
        return ['title' => $x->return_no, 'subtitle' => $g->purchaseOrder->vendor->name ?? '', 'sections' => $s];
    }
    public function actions(array $data, int $id): array { return [$this->formAct('Edit', 'edit', ['id' => $id])]; }

    public function forms(): array
    {
        return [
            'create' => [
                'title' => 'Return rejected goods', 'route' => 'purchase_returns.store', 'source' => 'purchase_returns.create',
                'source_params' => fn($ctx) => ['receivingId' => $ctx['receiving_id'] ?? 0],
                'fields' => fn($src) => [
                    Ui::input('_grn', 'Receiving', 'info', ['value' => $src['receiving']->receiving_no . ' · ' . ($src['receiving']->purchaseOrder->vendor->name ?? '')]),
                    Ui::input('purchase_receiving_id', '', 'hidden'),
                    Ui::req(Ui::input('return_date', 'Return date', 'date')),
                    ['type' => 'lines', 'name' => 'items', 'label' => 'Items to return', 'add' => false, 'title_field' => '_name', 'fields' => [
                        Ui::input('purchase_receiving_item_id', '', 'hidden'), Ui::input('_pending', 'Pending return', 'info'),
                        Ui::req(Ui::input('quantity_returned', 'Quantity returned', 'number'))]],
                    Ui::input('remarks', 'Remarks', 'textarea'),
                    Ui::input('proof_images', 'Proof images', 'file', ['multiple' => true]),
                ],
                'values' => fn($src) => ['purchase_receiving_id' => $src['receiving']->id, 'return_date' => now()->toDateString(),
                    'items' => $src['pendingItems']->map(fn($i) => ['purchase_receiving_item_id' => $i->id, '_name' => $i->product->name ?? '',
                        '_pending' => Ui::qty($i->quantity_pending_return, 3), 'quantity_returned' => (float) $i->quantity_pending_return])->all()],
            ],
            'edit' => [
                'title' => 'Edit return', 'route' => 'purchase_returns.update', 'method' => 'PUT', 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
                'fields' => fn() => [Ui::input('remarks', 'Remarks', 'textarea'), Ui::input('proof_images', 'Add proof images', 'file', ['multiple' => true])],
                'values' => fn($src, $ctx) => ['remarks' => PurchaseReturn::find($ctx['id'] ?? 0)?->remarks],
            ],
        ];
    }
}
