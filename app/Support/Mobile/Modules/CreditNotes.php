<?php

namespace App\Support\Mobile\Modules;

use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** Customer credit notes (from returns of invoiced goods): see and apply unapplied credit to open invoices. */
class CreditNotes extends Module
{
    public string $key = 'credit_notes';
    public string $title = 'Credit Notes';
    public string $icon = 'receipt_long';
    public string $group = 'Sales';
    public int $order = 55;
    public ?string $perm = 'customer_returns.index';
    public ?string $indexRoute = 'customer_returns.index';
    public ?string $showRoute = 'customer_returns.credit_note';

    public function items(array $data, Request $r): iterable { return $data['notes'] ?? []; }
    public function row($n): array
    {
        return ['id' => $n->id, 'title' => $n->credit_no, 'subtitle' => $n->customer->name ?? '', 'meta' => 'On ' . ($n->invoice->invoice_no ?? '—') . ($n->unapplied > 0.004 ? ' · unapplied ' . Ui::money($n->unapplied) : ''),
            'amount' => $n->currency . ' ' . Ui::money($n->total), 'date' => Ui::date($n->credit_date), 'status' => $n->unapplied > 0.004 ? 'Open' : 'Applied'];
    }
    public function createForms(): array { return []; }

    public function detail(array $data, int $id): array
    {
        $n = $data['note'];
        $s = [Ui::fields(null, ['Customer' => $n->customer->name ?? null, 'Date' => Ui::date($n->credit_date), 'Reason' => $n->reason, 'Subtotal' => Ui::money($n->subtotal),
            'Sales tax' => $n->tax_amount > 0 ? Ui::money($n->tax_amount) : null, 'Total credit' => $n->currency . ' ' . Ui::money($n->total) . ($n->currency !== 'PKR' ? ' = PKR ' . Ui::money($n->total_pkr) : ''),
            'Unapplied' => Ui::money($n->unapplied)])];
        $links = [];
        if ($n->invoice) $links[] = Ui::link('customer_invoices', $n->customer_invoice_id, $n->invoice->invoice_no, 'Against invoice');
        if ($n->return) $links[] = Ui::link('customer_returns', $n->customer_return_id, $n->return->return_no, 'Return');
        foreach ($n->applications as $a) $links[] = Ui::link('customer_invoices', $a->customer_invoice_id, $a->invoice->invoice_no ?? '', 'Applied · ' . $n->currency . ' ' . Ui::money($a->amount));
        if ($links) $s[] = Ui::links('Related', $links);
        return ['title' => $n->credit_no, 'subtitle' => $n->customer->name ?? '', 'status' => $n->unapplied > 0.004 ? 'Open' : 'Applied', 'sections' => $s];
    }
    public function actions(array $data, int $id): array { return $data['open']->isNotEmpty() ? [$this->formAct('Apply to invoices', 'apply', ['id' => $id], ['style' => 'primary'])] : []; }

    public function forms(): array
    {
        return ['apply' => ['title' => 'Apply credit', 'route' => 'customer_returns.credit_note.apply', 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
            'source' => 'customer_returns.credit_note', 'source_params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
            'notes' => fn($src) => 'Unapplied: ' . $src['note']->currency . ' ' . Ui::money($src['note']->unapplied),
            'fields' => fn() => [['type' => 'lines', 'name' => 'rows', 'label' => 'Open invoices', 'add' => false, 'title_field' => '_name', 'fields' => [
                Ui::input('customer_invoice_id', '', 'hidden'), Ui::input('_info', 'Invoice', 'info'), Ui::input('amount', 'Apply', 'number')]]],
            'values' => fn($src) => ['rows' => $src['open']->map(fn($i) => ['customer_invoice_id' => $i->id, '_name' => $i->invoice_no, '_info' => 'Balance ' . $i->currency . ' ' . Ui::money($i->balance), 'amount' => ''])->values()->all()],
            'transform' => function ($in) { $in['rows'] = array_values(array_filter($in['rows'] ?? [], fn($a) => (float) ($a['amount'] ?? 0) > 0)); return $in; }]];
    }
}
