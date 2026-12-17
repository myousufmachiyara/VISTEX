<?php

namespace App\Support\Mobile\Modules;

use App\Models\{CustomerInvoice, CustomerReceipt, Job};
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** Customer receipts: cash / bank / cheque / PDC, allocated to open invoices; clear or bounce cheques; apply on-account money. */
class CustomerReceipts extends Module
{
    public string $key = 'customer_receipts';
    public string $title = 'Customer Receipts';
    public string $icon = 'payments';
    public string $group = 'Sales';
    public int $order = 40;
    public ?string $perm = 'customer_receipts.index';
    public ?string $indexRoute = 'customer_receipts.index';
    public ?string $showRoute = 'customer_receipts.show';

    public function items(array $data, Request $r): iterable { return $data['receipts'] ?? []; }
    public function row($x): array
    {
        return ['id' => $x->id, 'title' => $x->receipt_no, 'subtitle' => $x->customer->name ?? '', 'meta' => ucfirst($x->method) . ' · ' . ($x->account->name ?? '') . ($x->reference ? ' · ' . $x->reference : '')
            . ($x->unallocated > 0.004 ? ' · on account ' . Ui::money($x->unallocated) : ''), 'status' => $x->status, 'amount' => $x->currency . ' ' . Ui::money($x->amount), 'date' => Ui::date($x->receipt_date)];
    }
    public function createForms(): array { return [['form' => 'create', 'label' => 'New receipt']]; }

    public function detail(array $data, int $id): array
    {
        $x = $data['receipt'];
        $s = [Ui::fields(null, ['Customer' => $x->customer->name ?? null, 'Date' => Ui::date($x->receipt_date), 'Method' => ucfirst($x->method), 'Into' => $x->account->name ?? null,
            'Reference' => $x->reference, 'Amount' => $x->currency . ' ' . Ui::money($x->amount) . ($x->currency !== 'PKR' ? ' @ ' . $x->exchange_rate . ' = PKR ' . Ui::money($x->amount_pkr) : ''),
            'Cheque date' => Ui::date($x->cheque_date), 'Cleared' => $x->method === 'pdc' ? Ui::date($x->cleared_at) : null, 'Bounced' => $x->status === 'Bounced' ? $x->bounce_reason : null,
            'On account' => $x->unallocated > 0 ? $x->currency . ' ' . Ui::money($x->unallocated) : null,
            'Exchange ' . ($x->exchange_difference > 0 ? 'gain' : 'loss') => abs($x->exchange_difference) > 0.004 ? 'PKR ' . Ui::money(abs($x->exchange_difference)) : null,
            'By' => $x->creator->name ?? null, 'Remarks' => $x->remarks])];
        if ($x->allocations->isNotEmpty()) $s[] = Ui::links('Applied to', $x->allocations->map(fn($a) => Ui::link('customer_invoices', $a->customer_invoice_id, $a->invoice->invoice_no ?? '',
            $x->currency . ' ' . Ui::money($a->amount) . ($a->applied_later ? ' · applied later' : '')))->all());
        return ['title' => $x->receipt_no, 'subtitle' => $x->customer->name ?? '', 'status' => $x->status, 'sections' => $s];
    }

    public function actions(array $data, int $id): array
    {
        $x = $data['receipt'];
        $a = [];
        if ($x->status === 'Pending') {
            $a[] = $this->formAct('Cheque cleared', 'clear', ['id' => $id], ['style' => 'primary']);
            $a[] = $this->act('Cheque bounced', 'customer_receipts.bounce', ['id' => $id], ['style' => 'danger', 'prompt' => ['name' => 'reason', 'label' => 'Bounce reason', 'required' => true]]);
        }
        if ($data['open']->isNotEmpty()) $a[] = $this->formAct('Apply on-account money', 'apply', ['id' => $id]);
        $a[] = $this->act('Delete', 'customer_receipts.destroy', ['id' => $id], ['style' => 'danger', 'confirm' => 'Delete this receipt? Its posting is reversed and invoices reopen.']);
        return $a;
    }

    private function openInvoices(int $customer, ?string $currency = null)
    {
        return CustomerInvoice::where('customer_id', $customer)->whereIn('status', ['Unpaid', 'PartiallyPaid'])->when($currency, fn($q) => $q->where('currency', $currency))
            ->orderBy('invoice_date')->orderBy('id')->get();
    }

    public function forms(): array
    {
        $allocRows = fn($invs, $preset = null) => $invs->map(fn($i) => ['customer_invoice_id' => $i->id, '_name' => $i->invoice_no . ' · ' . $i->invoice_date->format('d-M-Y'),
            '_info' => $i->currency . ' ' . Ui::money($i->total) . ' · balance ' . Ui::money($i->balance) . ($i->due_date ? ' · due ' . $i->due_date->format('d-M-Y') : '') . ($i->isOverdue() ? ' (overdue)' : ''),
            'amount' => $preset && (int) $preset === $i->id ? $i->balance : ''])->values()->all();
        return [
            'create' => [
                'title' => 'New receipt', 'route' => 'customer_receipts.store', 'source' => 'customer_receipts.create',
                'source_query' => fn($ctx) => ['customer_id' => $ctx['customer_id'] ?? null, 'invoice_id' => $ctx['invoice_id'] ?? null],
                'fields' => function ($src, $ctx) {
                    return [Ui::req(Ui::select('customer_id', 'Customer', Ui::options($src['customers'] ?? []), ['reload' => true])),
                        Ui::req(Ui::input('receipt_date', 'Date', 'date')),
                        Ui::req(Ui::select('method', 'Method', Ui::pairs(['cash' => 'Cash', 'bank' => 'Bank transfer', 'cheque' => 'Cheque', 'pdc' => 'Post-dated cheque']))),
                        Ui::input('cheque_date', 'Cheque date', 'date', ['show_if' => ['field' => 'method', 'in' => ['pdc']], 'required' => true]),
                        Ui::req(Ui::select('account_id', 'Received into', Ui::options($src['accounts'] ?? [], 'id', fn($a) => $a->name . ' (' . $a->account_type . ')'))),
                        Ui::input('reference', 'Reference / cheque #'),
                        Ui::req(Ui::select('currency', 'Currency', Ui::pairs(array_combine(Job::CURRENCIES, Job::CURRENCIES)), ['reload' => true])),
                        Ui::input('exchange_rate', 'Rate to PKR', 'number', ['show_if' => ['field' => 'currency', 'not_in' => ['PKR']]]),
                        Ui::req(Ui::input('amount', 'Amount', 'number')),
                        ['type' => 'lines', 'name' => 'allocations', 'label' => 'Apply to open invoices', 'add' => false, 'title_field' => '_name', 'help' => 'Leave blank to keep the money on account.', 'fields' => [
                            Ui::input('customer_invoice_id', '', 'hidden'), Ui::input('_info', 'Invoice', 'info'), Ui::input('amount', 'Apply', 'number')]],
                        Ui::input('remarks', 'Remarks', 'textarea')];
                },
                'values' => function ($src, $ctx) {
                    $first = empty($ctx['_changed']);
                    $preset = $src['preset'] ?? [];
                    $v = $first ? ['receipt_date' => now()->toDateString(), 'method' => 'cash', 'currency' => 'PKR', 'customer_id' => (string) ($preset['customer_id'] ?? '')] : [];
                    $cust = (int) ($ctx['customer_id'] ?? ($v['customer_id'] ?? 0));
                    if ($first && !empty($preset['invoice_id']) && ($inv = CustomerInvoice::find($preset['invoice_id']))) { $v['currency'] = $inv->currency; $v['amount'] = $inv->balance; $v['exchange_rate'] = $inv->exchange_rate; }
                    $cur = $ctx['currency'] ?? ($v['currency'] ?? 'PKR');
                    if ($cust && ($first || in_array($ctx['_changed'], ['customer_id', 'currency'], true))) {
                        $invs = $this->openInvoices($cust, $cur);
                        $v['allocations'] = $invs->map(fn($i) => ['customer_invoice_id' => $i->id, '_name' => $i->invoice_no . ' · ' . $i->invoice_date->format('d-M-Y'),
                            '_info' => $i->currency . ' ' . Ui::money($i->total) . ' · balance ' . Ui::money($i->balance) . ($i->isOverdue() ? ' (overdue)' : ''),
                            'amount' => !empty($preset['invoice_id']) && (int) $preset['invoice_id'] === $i->id ? $i->balance : ''])->values()->all();
                    }
                    return $v;
                },
                'transform' => function ($in) {
                    $in['allocations'] = array_values(array_filter($in['allocations'] ?? [], fn($a) => (float) ($a['amount'] ?? 0) > 0));
                    foreach (['cheque_date', 'exchange_rate'] as $k) if (($in[$k] ?? null) === '') $in[$k] = null;
                    return $in;
                },
            ],
            'clear' => ['title' => 'Cheque cleared', 'route' => 'customer_receipts.clear', 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
                'fields' => fn() => [Ui::req(Ui::input('cleared_at', 'Cleared on', 'date'))], 'values' => fn() => ['cleared_at' => now()->toDateString()]],
            'apply' => ['title' => 'Apply on-account money', 'route' => 'customer_receipts.apply', 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
                'source' => 'customer_receipts.show', 'source_params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
                'notes' => fn($src) => 'On account: ' . $src['receipt']->currency . ' ' . Ui::money($src['receipt']->unallocated),
                'fields' => fn() => [['type' => 'lines', 'name' => 'rows', 'label' => 'Open invoices', 'add' => false, 'title_field' => '_name', 'fields' => [
                    Ui::input('customer_invoice_id', '', 'hidden'), Ui::input('_info', 'Invoice', 'info'), Ui::input('amount', 'Apply', 'number')]]],
                'values' => fn($src) => ['rows' => $allocRows($src['open'])],
                'transform' => function ($in) { $in['rows'] = array_values(array_filter($in['rows'] ?? [], fn($a) => (float) ($a['amount'] ?? 0) > 0)); return $in; }],
        ];
    }
}
