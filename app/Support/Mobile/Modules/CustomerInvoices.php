<?php

namespace App\Support\Mobile\Modules;

use App\Models\{CompanySetting, CustomerInvoice, Job};
use App\Services\{CustomerCreditService, CustomerInvoiceService};
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** Customer invoices (from deliveries, and commercial invoices from packing lists): receive payment, cancel, print, invoice settings. */
class CustomerInvoices extends Module
{
    public string $key = 'customer_invoices';
    public string $title = 'Customer Invoices';
    public string $icon = 'request_quote';
    public string $group = 'Sales';
    public int $order = 30;
    public ?string $perm = 'customer_invoices.index';
    public ?string $indexRoute = 'customer_invoices.index';
    public ?string $showRoute = 'customer_invoices.show';
    public array $fileRoutes = ['customer_invoices.print'];

    private function q($v): string { return rtrim(rtrim(number_format((float) $v, 3), '0'), '.'); }

    public function items(array $data, Request $r): iterable { return $data['invoices'] ?? []; }
    public function row($i): array
    {
        return ['id' => $i->id, 'title' => $i->invoice_no, 'subtitle' => $i->customer->name ?? '', 'meta' => ($i->isCommercial() ? 'Commercial · ' : '') . 'Balance ' . $i->currency . ' ' . Ui::money($i->status === 'Cancelled' ? 0 : $i->balance)
            . ($i->isOverdue() ? ' · overdue' : ''), 'status' => $i->status_label, 'amount' => $i->currency . ' ' . Ui::money($i->total), 'date' => Ui::date($i->invoice_date)];
    }
    public function filters(array $data, Request $r): array
    {
        return [Ui::select('customer_id', 'Customer', Ui::options($data['customers'] ?? [])), Ui::select('status', 'Status', Ui::pairs(CustomerInvoice::STATUSES))];
    }
    public function createForms(): array
    {
        return [['form' => 'create', 'label' => 'Invoice deliveries'], ['form' => 'settings', 'label' => 'Invoice settings']];
    }

    public function detail(array $data, int $id): array
    {
        $i = $data['invoice'];
        $cur = $i->currency;
        $f = ['Customer' => $i->customer->name ?? null, 'Date' => Ui::date($i->invoice_date), 'Due' => Ui::date($i->due_date) . ($i->isOverdue() ? ' (overdue)' : ''),
            'Currency' => $cur . ($cur !== 'PKR' ? ' @ ' . $i->exchange_rate . ' = PKR ' . Ui::money($i->total_pkr) : ''), 'Created by' => $i->creator->name ?? null];
        if ($i->isCommercial()) $f += ['Customer PO' => $i->customer_po_numbers, 'Consignee' => trim($i->consignee_name . ' ' . $i->consignee_address), 'Container' => $i->container_no,
            'Shipping' => $i->shipping_method, 'FI #' => $i->fi_number, 'From' => $i->shipped_from, 'To' => $i->destination, 'Payment terms' => $i->payment_terms, 'HS code' => $i->hs_code,
            'Collection' => $i->collection, 'Packages' => $i->total_packages];
        $f['Remarks'] = $i->remarks;
        $s = [Ui::fields(null, $f)];
        $s[] = Ui::table('Items', ['#', 'Item', 'Order · delivery', ['label' => 'Qty', 'align' => 'right'], ['label' => 'Rate', 'align' => 'right'], ['label' => 'Disc %', 'align' => 'right'],
            ['label' => 'Amount', 'align' => 'right'], ['label' => 'Tax', 'align' => 'right']],
            $i->items->map(fn($it, $n) => [$n + 1, ($it->product->name ?? '') . ($it->unit === 'm' ? ' (' . $this->q($it->delivered_qty) . ' pcs)' : ''), $it->description,
                $this->q($it->quantity) . ' ' . $it->unit, Ui::qty($it->rate, 4), $it->discount_pct ? $this->q($it->discount_pct) : '', Ui::money($it->amount), $it->tax_amount ? Ui::money($it->tax_amount) : ''])->values()->all());
        $s[] = Ui::fields('Totals', ['Subtotal' => Ui::money($i->subtotal), 'Sales tax' => $i->tax_amount > 0 ? Ui::money($i->tax_amount) : null, 'Total ' . $cur => Ui::money($i->total),
            'Received / credited' => Ui::money($i->paid_amount), 'Balance' => Ui::money($i->status === 'Cancelled' ? 0 : $i->balance)]);
        $links = [];
        foreach ($i->packingLists as $pk) $links[] = Ui::link('packing_lists', $pk->id, $pk->packing_no, 'Packing list');
        foreach ($i->allocations as $a) $links[] = Ui::link('customer_receipts', $a->customer_receipt_id, $a->receipt->receipt_no ?? '', 'Receipt · ' . $cur . ' ' . Ui::money($a->amount));
        foreach ($i->creditApplications as $c) $links[] = Ui::link('credit_notes', $c->customer_credit_note_id, $c->creditNote->credit_no ?? '', 'Credit note · ' . $cur . ' ' . Ui::money($c->amount));
        foreach ($i->creditNotes as $c) $links[] = Ui::link('credit_notes', $c->id, $c->credit_no, 'Credit note on this invoice');
        if (in_array($i->status, ['Unpaid', 'PartiallyPaid'], true)) {
            foreach (collect(app(CustomerCreditService::class)->available($i->customer_id))->where('currency', $cur) as $c) {
                $links[] = Ui::link($c['type'] === 'receipt' ? 'customer_receipts' : 'credit_notes', $c['id'], $c['no'], 'Credit on account · ' . $cur . ' ' . Ui::money($c['amount'] ?? 0) . ' — open it and use Apply');
            }
        }
        if ($links) $s[] = Ui::links('Payments & credit', $links);
        if ($w = Ui::whtTable('CustomerInvoice', $i->id)) $s[] = $w;
        return ['title' => $i->invoice_no, 'subtitle' => $i->customer->name ?? '', 'status' => $i->status_label, 'sections' => $s];
    }

    public function actions(array $data, int $id): array
    {
        $i = $data['invoice'];
        $a = [];
        if (in_array($i->status, ['Unpaid', 'PartiallyPaid'], true)) $a[] = $this->formAct('Receive payment', 'create', ['customer_id' => $i->customer_id, 'invoice_id' => $id], ['module' => 'customer_receipts', 'style' => 'primary']);
        $a[] = ['label' => 'Print', 'print' => 'customer_invoices.print', 'params' => ['id' => $id]];
        if ($i->status !== 'Cancelled' && \App\Http\Controllers\WhtNoteController::canManage()) $a[] = $this->formAct('Deduct WHT (by customer)', 'wht', ['id' => $id]);
        if ($i->status === 'Unpaid') $a[] = $this->act('Cancel invoice', 'customer_invoices.cancel', ['id' => $id], ['style' => 'danger', 'confirm' => 'Cancel this invoice? Its posting is reversed and its deliveries can be invoiced again.']);
        return $a;
    }

    public function forms(): array
    {
        return [
            'wht' => Ui::whtForm('CustomerInvoice', 'customer_invoices.show', 'invoice', fn($i) => (float) $i->total,
                'WHT deducted by the customer: Dr WHT Receivable, Cr the customer; a credit note settles that part of the invoice.'),
            'create' => [
                'title' => 'Invoice deliveries', 'route' => 'customer_invoices.store', 'source' => 'customer_invoices.create',
                'source_query' => fn($ctx) => ['customer_id' => $ctx['customer_id'] ?? null],
                'fields' => function ($src, $ctx) {
                    $f = [Ui::req(Ui::select('customer_id', 'Customer', Ui::options($src['customers'] ?? []), ['reload' => true]))];
                    if (empty($ctx['customer_id'])) return $f;
                    return array_merge($f, [Ui::req(Ui::input('invoice_date', 'Invoice date', 'date')), Ui::input('due_date', 'Due date', 'date', ['help' => 'Blank = from payment terms']),
                        Ui::input('exchange_rate', 'Exchange rate (foreign currency)', 'number'),
                        ['type' => 'lines', 'name' => 'lines', 'label' => 'Delivered, not invoiced', 'add' => false, 'title_field' => '_name', 'fields' => [
                            Ui::input('stock_movement_item_id', '', 'hidden'), Ui::input('_info', 'Order · rate', 'info'), Ui::input('pick', 'Invoice this', 'checkbox'),
                            Ui::input('quantity', 'Quantity', 'number')]],
                        Ui::input('remarks', 'Remarks', 'textarea')]);
                },
                'values' => function ($src, $ctx) {
                    $v = empty($ctx['_changed']) ? ['invoice_date' => now()->toDateString(), 'customer_id' => (string) ($src['preset'] ?? '')] : [];
                    $cust = $ctx['customer_id'] ?? ($v['customer_id'] ?? null);
                    if ($cust && (($ctx['_changed'] ?? '') === 'customer_id' || empty($ctx['_changed']))) {
                        $v['lines'] = array_map(fn($l) => ['stock_movement_item_id' => $l['stock_movement_item_id'], '_name' => $l['product'] . ' · ' . $l['delivery_no'] . ' · ' . $l['delivery_date'],
                            '_info' => $l['order'] . ' · ' . $l['currency'] . ' ' . Ui::qty($l['rate'], 4) . '/' . $l['unit'] . ' · ' . $this->q($l['left']) . ' left',
                            'pick' => '1', 'quantity' => $l['left']], app(CustomerInvoiceService::class)->uninvoiced((int) $cust));
                    }
                    return $v;
                },
                'transform' => function ($in) {
                    foreach ($in['lines'] ?? [] as $k => $l) if (($l['pick'] ?? '0') !== '1') $in['lines'][$k]['pick'] = null;
                    foreach (['due_date', 'exchange_rate'] as $k) if (($in[$k] ?? null) === '') $in[$k] = null;
                    return $in;
                },
            ],
            'settings' => [
                'title' => 'Invoice settings', 'route' => 'customer_invoices.settings.save', 'method' => 'PUT', 'source' => 'customer_invoices.settings',
                'notes' => 'Printed on commercial invoices.',
                'fields' => function () {
                    $f = [];
                    foreach (CompanySetting::FIELDS as $group => $keys) {
                        $f[] = ['type' => 'heading', 'name' => '_h_' . md5($group), 'label' => $group];
                        foreach ($keys as $k => $l) $f[] = Ui::input($k, $l, str_contains($k, 'address') ? 'textarea' : 'text');
                    }
                    return $f;
                },
                'values' => fn($src) => $src['values'] ?? [],
            ],
        ];
    }
}
