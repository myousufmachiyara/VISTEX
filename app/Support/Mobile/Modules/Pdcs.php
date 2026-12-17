<?php

namespace App\Support\Mobile\Modules;

use App\Models\PdcCheque;
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** PDCs (payables to vendors / mills): cheques added → signed → issued → cleared / bounced. */
class Pdcs extends Module
{
    public string $key = 'pdcs';
    public string $title = 'PDCs';
    public string $icon = 'account_balance';
    public string $group = 'Finance';
    public int $order = 10;
    public ?string $perm = 'pdcs.index';
    public ?string $indexRoute = 'pdcs.index';
    public ?string $showRoute = 'pdcs.show';

    public function items(array $data, Request $r): iterable
    {
        $list = collect($data['pdcs'] ?? []);
        if ($r->filled('state')) $list = $list->filter(fn($p) => $r->state === 'pending' ? $p->pending_amount > 0.01 : $p->pending_amount <= 0.01);
        return $list;
    }
    public function indexQuery(Request $r): array { return []; }
    public function row($p): array
    {
        return ['id' => $p->id, 'title' => $p->pdc_no, 'subtitle' => $p->party->name ?? '', 'meta' => $p->cheques->count() . ' cheques' . ($p->pending_amount > 0.01 ? ' · ' . Ui::money($p->pending_amount) . ' without cheque' : ''),
            'status' => $p->overall_status, 'amount' => Ui::money($p->amount), 'date' => 'Due ' . Ui::date($p->due_date)];
    }
    public function filters(array $data, Request $r): array { return [Ui::select('state', 'Cheques', Ui::pairs(['pending' => 'Amount without cheques', 'done' => 'Fully covered']))]; }
    public function createForms(): array { return []; }

    public function detail(array $data, int $id): array
    {
        $p = $data['pdc'];
        $g = $data['receiving'];
        $s = [Ui::fields(null, ['Party' => $p->party->name ?? null, 'Amount' => Ui::money($p->amount), 'Due' => Ui::date($p->due_date), 'Without cheque' => Ui::money($p->pending_amount),
            'Reference' => $p->reference_type ? $p->reference_type . ' #' . $p->reference_id : null, 'By' => $p->creator->name ?? null, 'Remarks' => $p->remarks])];
        $s[] = Ui::table('Cheques', ['#', 'Cheque', 'Bank', ['label' => 'Amount', 'align' => 'right'], 'Date', 'Status'],
            $p->cheques->map(fn($c) => [$c->sequence_no, $c->cheque_no, $c->bankAccount->name ?? '', Ui::money($c->amount), Ui::date($c->cheque_date),
                $c->status . ($c->status === 'Cleared' ? ' ' . Ui::date($c->cleared_date) : '') . ($c->status === 'Bounced' ? ' — ' . $c->bounced_reason : '')])->all());
        if ($g) $s[] = Ui::links(null, [Ui::link('purchase_orders', $g->purchase_order_id, $g->purchaseOrder->order_no ?? 'PO', 'Purchase order'), Ui::link('purchase_receivings', $g->id, $g->receiving_no, 'GRN')]);
        return ['title' => $p->pdc_no, 'subtitle' => $p->party->name ?? '', 'status' => $p->overall_status, 'sections' => $s];
    }

    public function actions(array $data, int $id): array
    {
        $p = $data['pdc'];
        $a = [];
        if ($p->pending_amount > 0.01) $a[] = $this->formAct('Add cheque', 'add_cheque', ['id' => $id], ['style' => 'primary']);
        if ($p->cheques->contains('status', 'Created')) $a[] = $this->formAct('Mark cheque signed', 'signed', ['id' => $id]);
        if ($p->cheques->contains('status', 'Signed')) $a[] = $this->formAct('Mark cheque issued', 'issued', ['id' => $id]);
        if ($p->cheques->contains('status', 'Issued')) {
            $a[] = $this->formAct('Cheque cleared', 'cleared', ['id' => $id]);
            $a[] = $this->formAct('Cheque bounced', 'bounced', ['id' => $id], ['style' => 'danger']);
        }
        return $a;
    }

    private function chequeSelect(string $status): callable
    {
        return fn($src) => Ui::req(Ui::select('cheque_id', 'Cheque', $src['pdc']->cheques->where('status', $status)->map(fn($c) => ['value' => (string) $c->id,
            'label' => '#' . $c->sequence_no . ' · ' . $c->cheque_no . ' · ' . ($c->bankAccount->name ?? '') . ' · ' . Ui::money($c->amount)])->values()->all()));
    }

    public function forms(): array
    {
        $base = fn(string $route, string $perm) => ['route' => $route, 'perm' => $perm, 'source' => 'pdcs.show', 'source_params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
            'params' => fn($ctx, $in = []) => ['id' => $in['cheque_id'] ?? 0]];
        return [
            'add_cheque' => ['title' => 'Add cheque', 'route' => 'pdcs.add_cheque', 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0], 'source' => 'pdcs.show', 'source_params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
                'notes' => fn($src) => 'Without cheque: ' . Ui::money($src['pdc']->pending_amount),
                'fields' => fn($src) => [Ui::req(Ui::input('amount', 'Amount', 'number')), Ui::req(Ui::select('bank_account_id', 'Bank account', Ui::options($src['bankAccounts'] ?? []))),
                    Ui::req(Ui::input('cheque_no', 'Cheque #')), Ui::req(Ui::input('unsigned_cheque_image', 'Photo of the (unsigned) cheque', 'file'))],
                'values' => fn($src) => ['amount' => $src['pdc']->pending_amount]],
            'signed' => $base('pdcs.mark_signed', 'pdcs.edit') + ['title' => 'Cheque signed',
                'fields' => fn($src) => [($this->chequeSelect('Created'))($src), Ui::req(Ui::input('signed_cheque_image', 'Photo of the signed cheque', 'file'))]],
            'issued' => $base('pdcs.mark_issued', 'pdcs.edit') + ['title' => 'Cheque issued',
                'fields' => fn($src) => [($this->chequeSelect('Signed'))($src),
                    Ui::req(Ui::select('issue_method', 'How', Ui::pairs(['handed_to_vendor' => 'Handed to the vendor', 'bank_deposit' => 'Deposited in their bank']))),
                    Ui::input('receiver_name', 'Receiver name', 'text', ['show_if' => ['field' => 'issue_method', 'in' => ['handed_to_vendor']], 'required' => true]),
                    Ui::input('receiver_contact', 'Receiver contact', 'phone', ['show_if' => ['field' => 'issue_method', 'in' => ['handed_to_vendor']]]),
                    Ui::input('receiver_cnic', 'Receiver CNIC', 'text', ['show_if' => ['field' => 'issue_method', 'in' => ['handed_to_vendor']]]),
                    Ui::input('receipt_signed_image', 'Signed receipt photo', 'file', ['show_if' => ['field' => 'issue_method', 'in' => ['handed_to_vendor']]]),
                    Ui::input('bank_slip_image', 'Bank slip photo', 'file', ['show_if' => ['field' => 'issue_method', 'in' => ['bank_deposit']]]),
                    Ui::input('issued_date', 'Issued on', 'date')],
                'values' => fn() => ['issue_method' => 'handed_to_vendor', 'issued_date' => now()->toDateString()]],
            'cleared' => $base('pdcs.mark_cleared', 'pdcs.edit') + ['title' => 'Cheque cleared',
                'fields' => fn($src) => [($this->chequeSelect('Issued'))($src), Ui::input('cleared_date', 'Cleared on', 'date')], 'values' => fn() => ['cleared_date' => now()->toDateString()]],
            'bounced' => $base('pdcs.mark_bounced', 'pdcs.edit') + ['title' => 'Cheque bounced',
                'fields' => fn($src) => [($this->chequeSelect('Issued'))($src), Ui::req(Ui::input('reason', 'Reason', 'textarea'))]],
        ];
    }
}
