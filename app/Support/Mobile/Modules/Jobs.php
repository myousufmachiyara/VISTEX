<?php

namespace App\Support\Mobile\Modules;

use App\Models\{Job, StockMovement};
use App\Services\{DispatchService, ProductionService};
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** Customer orders (jobs): create / edit / approve / reject, dispatch from finished-goods stock, print. */
class Jobs extends Module
{
    public string $key = 'jobs';
    public string $title = 'Customer Orders';
    public string $icon = 'assignment';
    public string $group = 'Sales';
    public int $order = 10;
    public ?string $perm = 'jobs.index';
    public ?string $indexRoute = 'jobs.index';
    public ?string $showRoute = 'jobs.show';
    public array $fileRoutes = ['jobs.print'];
    public array $targetRoutes = ['jobs.edit', 'jobs.dispatch'];

    public function items(array $data, Request $r): iterable { return $data['jobs'] ?? []; }
    public function row($j): array
    {
        return ['id' => $j->id, 'title' => $j->job_no, 'subtitle' => $j->customer->name ?? '', 'meta' => 'PO ' . $j->customer_po_number . ' · ' . $j->items->count() . ' lines · ' . Ui::qty($j->items->sum('quantity'), 2) . ' m',
            'status' => $j->status, 'amount' => ($j->currency ?? 'PKR') . ' ' . Ui::money($j->total_amount), 'date' => Ui::date($j->order_date)];
    }
    public function filters(array $data, Request $r): array { return [Ui::select('status', 'Status', Ui::pairs(['Pending' => 'Pending', 'Approved' => 'Approved', 'Rejected' => 'Rejected', 'Closed' => 'Closed']))]; }
    public function createForms(): array { return [['form' => 'create', 'label' => 'New customer order']]; }

    public function detail(array $data, int $id): array
    {
        $j = $data['job'];
        $cur = $j->currency ?? 'PKR';
        $s = [Ui::fields(null, ['Customer' => $j->customer->name ?? null, 'Customer PO' => $j->customer_po_number, 'Reference' => $j->customer_reference,
            'Buyer' => $j->buyer_name, 'Consignee' => $j->consignee_name, 'Ship to' => $j->shipping_address, 'Order date' => Ui::date($j->order_date),
            'Expected' => Ui::date($j->expected_date), 'Currency' => $cur . ($cur !== 'PKR' ? ' @ ' . Ui::qty($j->exchange_rate, 4) : ''),
            'Payment' => ucfirst((string) $j->payment_term_type) . ($j->payment_term_days ? ' · ' . $j->payment_term_days . ' days' : '') . ($j->payment_term_note ? ' · ' . $j->payment_term_note : ''),
            'Dispatch tolerance' => $j->dispatch_tolerance_pct !== null ? Ui::qty($j->dispatch_tolerance_pct) . '%' : null,
            'Created by' => $j->creator->name ?? null, 'Approved by' => $j->approver ? $j->approver->name . ' · ' . $j->approved_at?->format('d-M-Y H:i') : null,
            'Rejected' => $j->status === 'Rejected' ? $j->rejection_reason : null, 'Remarks' => $j->remarks])];
        $rows = [];
        foreach ($j->items as $n => $i) {
            $sent = (float) \App\Models\StockMovementItem::where('job_item_id', $i->id)->whereHas('stockMovement', fn($q) => $q->where('status', 'Received'))
                ->sum(\Illuminate\Support\Facades\DB::raw('quantity - returned_qty'));
            $rows[] = [$n + 1, trim(implode(' · ', array_filter([$i->collection, $i->pattern_code, $i->sku ? 'SKU ' . $i->sku : null, $i->design, $i->color_scheme]))), $i->product->name ?? '—',
                Ui::qty($i->quantity, 2), $i->pieces !== null ? number_format($i->pieces) : '', ($p = ProductionService::packedFor($i->id)) ? number_format($p) : '',
                $sent ? number_format($sent) : '', Ui::qty($i->unit_price, 4), (float) $i->discount_pct ? Ui::qty($i->discount_pct) : '', Ui::money($i->amount)];
        }
        $s[] = Ui::table('Lines', ['#', 'Pattern', 'Packaging', ['label' => 'Qty (m)', 'align' => 'right'], ['label' => 'Pcs', 'align' => 'right'], ['label' => 'Packed', 'align' => 'right'],
            ['label' => 'Dispatched', 'align' => 'right'], ['label' => 'Rate', 'align' => 'right'], ['label' => 'Disc %', 'align' => 'right'], ['label' => 'Amount', 'align' => 'right']], $rows);
        $s[] = Ui::fields('Totals', ['Subtotal' => Ui::money($j->subtotal), 'Discount' => (float) $j->discount_amount ? '− ' . Ui::money($j->discount_amount) : null,
            'Tax' => (float) $j->tax_amount ? Ui::money($j->tax_amount) : null, 'Total' => $cur . ' ' . Ui::money($j->total_amount), 'In PKR' => $cur !== 'PKR' ? 'Rs ' . Ui::money($j->total_pkr, 0) : null]);
        if ($j->terms->isNotEmpty()) $s[] = Ui::text('Terms & conditions', $j->terms->map(fn($t) => '• ' . $t->title . ($t->description ? ': ' . $t->description : ''))->implode("\n"));
        $d = StockMovement::where('job_id', $j->id)->orderBy('id')->get();
        if ($d->isNotEmpty()) $s[] = Ui::links('Dispatches', $d->map(fn($m) => Ui::link('stock_movements', $m->id, $m->movement_no, Ui::date($m->movement_date) . ' · ' . $m->status))->all());
        return ['title' => $j->job_no, 'subtitle' => $j->customer->name ?? '', 'status' => $j->status, 'sections' => $s];
    }

    public function actions(array $data, int $id): array
    {
        $j = $data['job'];
        $a = [];
        if ($j->status === 'Pending' && $j->canBeApprovedBy(auth()->user())) {
            $a[] = $this->act('Approve', 'jobs.approve', ['id' => $id], ['style' => 'primary', 'confirm' => 'Approve ' . $j->job_no . '?']);
            $a[] = $this->act('Reject', 'jobs.reject', ['id' => $id], ['style' => 'danger', 'prompt' => ['name' => 'reason', 'label' => 'Reason for rejection', 'required' => true]]);
        }
        if ($j->isEditable()) $a[] = $this->formAct('Edit', 'edit', ['id' => $id]);
        if ($j->status === 'Approved') {
            $a[] = $this->formAct('Dispatch', 'dispatch', ['id' => $id], ['style' => 'primary']);
            $a[] = $this->formAct('Dispatch tolerance', 'tolerance', ['id' => $id]);
        }
        $a[] = ['label' => 'Print', 'print' => 'jobs.print', 'params' => ['id' => $id]];
        if ($j->status === 'Pending') $a[] = $this->act('Delete', 'jobs.destroy', ['id' => $id], ['style' => 'danger', 'confirm' => 'Delete ' . $j->job_no . '?']);
        return $a;
    }

    // ── forms ──
    public function forms(): array
    {
        $fields = fn($src) => [
            Ui::req(Ui::select('customer_id', 'Customer', Ui::options($src['customers'] ?? []))),
            Ui::req(Ui::input('customer_po_number', 'Customer PO #')), Ui::input('customer_reference', 'Customer reference'),
            Ui::input('buyer_name', 'Buyer'), Ui::input('consignee_name', 'Consignee'), Ui::input('shipping_address', 'Shipping address', 'textarea'),
            Ui::req(Ui::input('order_date', 'Order date', 'date')), Ui::input('expected_date', 'Expected date', 'date'),
            Ui::req(Ui::select('currency', 'Currency', Ui::pairs(array_combine(Job::CURRENCIES, Job::CURRENCIES)))),
            Ui::input('exchange_rate', 'Exchange rate to PKR', 'number', ['show_if' => ['field' => 'currency', 'not_in' => ['PKR']], 'required' => true]),
            Ui::input('dispatch_tolerance_pct', 'Dispatch tolerance %', 'number'),
            Ui::req(Ui::select('payment_term_type', 'Payment term', Ui::pairs(['cash' => 'Cash', 'credit' => 'Credit', 'pdc' => 'PDC', 'other' => 'Other']))),
            Ui::input('payment_term_days', 'Days', 'number', ['show_if' => ['field' => 'payment_term_type', 'in' => ['credit', 'pdc']], 'required' => true]),
            Ui::input('payment_term_note', 'Payment note', 'text', ['show_if' => ['field' => 'payment_term_type', 'in' => ['other']], 'required' => true]),
            ['type' => 'lines', 'name' => 'items', 'label' => 'Order lines', 'min' => 1, 'title_field' => 'pattern_code', 'fields' => [
                Ui::input('collection', 'Collection'), Ui::input('pattern_code', 'Pattern #'), Ui::input('sku', 'SKU'), Ui::input('design', 'Design'), Ui::input('color_scheme', 'Colour scheme'),
                Ui::select('product_id', 'Packaging (SKU)', Ui::options($src['packagings'] ?? [], 'id', fn($p) => $p->name . ($p->sku ? ' (' . $p->sku . ')' : ''))),
                Ui::req(Ui::input('quantity', 'Qty (m)', 'number')), Ui::req(Ui::input('unit_price', 'Rate', 'number')),
                Ui::input('discount_pct', 'Discount %', 'number'), Ui::select('tax_id', 'Tax', Ui::options($src['taxes'] ?? []))]],
            Ui::input('remarks', 'Remarks', 'textarea'),
            Ui::input('term_ids', 'Terms & conditions', 'multiselect', ['options' => Ui::options($src['terms'] ?? [], 'id', 'title')]),
            Ui::input('attachments', 'Attachments', 'file', ['multiple' => true]),
        ];
        $clean = function ($in) {
            foreach ($in['items'] ?? [] as $i => $l) foreach ($l as $k => $v) if ($v === '') $in['items'][$i][$k] = null;
            foreach (['expected_date', 'exchange_rate', 'dispatch_tolerance_pct'] as $k) if (($in[$k] ?? null) === '') $in[$k] = null;
            return $in;
        };
        $preview = function ($v) {
            $sub = 0; $disc = 0; $tax = 0;
            foreach ($v['items'] ?? [] as $l) {
                $gross = (float) ($l['quantity'] ?? 0) * (float) ($l['unit_price'] ?? 0);
                $d = $gross * (float) ($l['discount_pct'] ?? 0) / 100;
                $rate = !empty($l['tax_id']) ? (float) \App\Models\TaxMaster::whereKey($l['tax_id'])->value('rate') : 0;
                $sub += $gross; $disc += $d; $tax += ($gross - $d) * $rate / 100;
            }
            return ['title' => 'Order totals', 'sections' => [Ui::fields(null, ['Subtotal' => Ui::money($sub), 'Discount' => Ui::money($disc), 'Tax' => Ui::money($tax),
                'Total' => ($v['currency'] ?? 'PKR') . ' ' . Ui::money($sub - $disc + $tax)])]];
        };
        return [
            'create' => ['title' => 'New customer order', 'route' => 'jobs.store', 'source' => 'jobs.create', 'fields' => $fields, 'transform' => $clean, 'preview' => $preview,
                'values' => fn($src) => ['order_date' => now()->toDateString(), 'currency' => 'PKR', 'payment_term_type' => 'cash',
                    'term_ids' => array_map('strval', $src['selectedIds'] ?? [])]],
            'edit' => ['title' => fn($src) => 'Edit ' . $src['job']->job_no, 'route' => 'jobs.update', 'method' => 'PUT', 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
                'source' => 'jobs.edit', 'source_params' => fn($ctx) => ['id' => $ctx['id'] ?? 0], 'fields' => $fields, 'transform' => $clean, 'preview' => $preview,
                'values' => function ($src) {
                    $j = $src['job'];
                    $v = [];
                    foreach (['customer_id', 'customer_po_number', 'customer_reference', 'buyer_name', 'consignee_name', 'shipping_address', 'currency', 'exchange_rate',
                                 'dispatch_tolerance_pct', 'payment_term_type', 'payment_term_days', 'payment_term_note', 'remarks'] as $k) $v[$k] = $j->$k === null ? '' : (string) $j->$k;
                    $v['order_date'] = Ui::ymd($j->order_date); $v['expected_date'] = Ui::ymd($j->expected_date);
                    $v['term_ids'] = array_map('strval', $src['selectedIds'] ?? []);
                    $v['items'] = $j->items->map(fn($i) => ['collection' => $i->collection, 'pattern_code' => $i->pattern_code, 'sku' => $i->sku, 'design' => $i->design, 'color_scheme' => $i->color_scheme,
                        'product_id' => (string) ($i->product_id ?? ''), 'quantity' => (float) $i->quantity, 'unit_price' => (float) $i->unit_price,
                        'discount_pct' => (float) $i->discount_pct ?: '', 'tax_id' => (string) ($i->tax_id ?? '')])->all();
                    return $v;
                }],
            'tolerance' => ['title' => 'Dispatch tolerance', 'route' => 'jobs.tolerance', 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
                'notes' => 'Over-shipment allowed on this order.',
                'fields' => fn() => [Ui::req(Ui::input('dispatch_tolerance_pct', 'Tolerance %', 'number'))],
                'values' => fn($src, $ctx) => ['dispatch_tolerance_pct' => (string) (float) Job::find($ctx['id'] ?? 0)?->dispatch_tolerance_pct]],
            'dispatch' => [
                'title' => fn($src) => 'Dispatch ' . $src['job']->job_no, 'route' => 'jobs.dispatch.store', 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
                'source' => 'jobs.dispatch', 'source_params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
                'notes' => 'Packed pieces leave on a gate pass after the warehouse in-charge approves it.',
                'fields' => fn($src, $ctx) => [
                    Ui::req(Ui::select('location_id', 'From warehouse', Ui::options($src['warehouses'] ?? []), ['reload' => true])),
                    Ui::req(Ui::input('dispatch_date', 'Dispatch date', 'date')),
                    ['type' => 'lines', 'name' => 'lines', 'label' => 'Packed stock in this warehouse', 'add' => false, 'title_field' => '_name', 'fields' => [
                        Ui::input('job_item_id', '', 'hidden'), Ui::input('product_id', '', 'hidden'), Ui::input('lot_no', '', 'hidden'), Ui::input('grade', '', 'hidden'),
                        Ui::input('location_id', '', 'hidden'), Ui::input('_info', 'Ordered / packed / sent', 'info'), Ui::input('_free', 'Free stock', 'info'),
                        Ui::input('pieces', 'Pieces to send', 'number')]],
                    Ui::input('remarks', 'Remarks'),
                ],
                'values' => function ($src, $ctx) {
                    $v = ['dispatch_date' => now()->toDateString()];
                    $loc = (int) ($ctx['location_id'] ?? 0);
                    if (!$loc) return $v;
                    $v['lines'] = [];
                    foreach ($src['lines'] ?? [] as $l) {
                        foreach ($l['stock'] as $st) {
                            if ($st['location_id'] !== $loc) continue;
                            $i = $l['item'];
                            $v['lines'][] = ['job_item_id' => $i->id, 'product_id' => $st['product_id'], 'lot_no' => $st['lot_no'], 'grade' => $st['grade'], 'location_id' => $loc,
                                '_name' => trim($i->pattern_code . ' ' . $i->design) . ' · ' . $st['product'] . ' · lot ' . ($st['lot_no'] ?? '—') . ' ' . ($st['grade'] ?? ''),
                                '_info' => ($l['ordered'] !== null ? number_format($l['ordered']) : '—') . ' / ' . number_format($l['packed']) . ' / ' . number_format($l['dispatched']) . ($l['on_gate_pass'] ? ' (+' . number_format($l['on_gate_pass']) . ' on gate pass)' : ''),
                                '_free' => Ui::qty($st['free'], 0) . ' pcs', 'pieces' => ''];
                        }
                    }
                    return $v;
                },
                'transform' => function ($in) {
                    $in['lines'] = array_values(array_filter($in['lines'] ?? [], fn($l) => (float) ($l['pieces'] ?? 0) > 0));
                    return $in;
                },
            ],
        ];
    }
}
