<?php

namespace App\Support\Mobile\Modules;

use App\Models\Voucher;
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** Vouchers by type (receipt / payment / journal / contra; system = posted by other modules, read-only). */
class Vouchers extends Module
{
    public string $key = 'vouchers';
    public string $title = 'Vouchers';
    public string $icon = 'menu_book';
    public string $group = 'Finance';
    public int $order = 30;
    public ?string $perm = 'vouchers.index';
    public ?string $indexRoute = 'vouchers.index';
    public ?string $showRoute = 'vouchers.show';

    public const TYPES = ['receipt' => 'Receipt Vouchers', 'payment' => 'Payment Vouchers', 'journal' => 'Journal Vouchers', 'contra' => 'Contra Vouchers', 'system' => 'System Vouchers'];

    private function type(Request $r): string { return array_key_exists($r->query('type'), self::TYPES) ? $r->query('type') : 'receipt'; }
    public function indexParams(Request $r): array { return ['type' => $this->type($r)]; }
    public function indexQuery(Request $r): array { return []; }
    public function items(array $data, Request $r): iterable { return $data['vouchers'] ?? []; }
    public function row($v): array
    {
        $dr = $v->entries->sum('debit');
        return ['id' => $v->id, 'title' => $v->voucher_no, 'subtitle' => \Illuminate\Support\Str::limit((string) $v->narration, 70),
            'meta' => $v->entries->map(fn($e) => $e->account->name ?? '')->unique()->take(3)->implode(' · ') . ($v->reference_type ? ' · ' . $v->reference_type : ''),
            'amount' => Ui::money($dr), 'date' => Ui::date($v->voucher_date)];
    }
    public function filters(array $data, Request $r): array { return [Ui::select('type', 'Type', Ui::pairs(self::TYPES), ['value' => $this->type($r)])]; }
    public function createForms(): array
    {
        return array_map(fn($t) => ['form' => 'create', 'label' => 'New ' . strtolower(rtrim(self::TYPES[$t], 's')), 'ctx' => ['type' => $t]], ['receipt', 'payment', 'journal', 'contra']);
    }

    public function showParams(int $id): array { return ['type' => Voucher::whereKey($id)->value('type') ?? 'journal', 'id' => $id]; }
    public function detail(array $data, int $id): array
    {
        $v = Voucher::with('entries.account', 'entries.party', 'creator')->findOrFail($id);
        $s = [Ui::fields(null, ['Type' => self::TYPES[$v->type] ?? $v->type, 'Date' => Ui::date($v->voucher_date), 'Narration' => $v->narration,
            'Posted by' => $v->reference_type ? $v->reference_type . ' #' . $v->reference_id : null])];
        $s[] = Ui::table('Entries', ['Account', 'Party', 'Ref no.', 'Remarks', ['label' => 'Debit', 'align' => 'right'], ['label' => 'Credit', 'align' => 'right']],
            $v->entries->map(fn($e) => [$e->account->name ?? '—', $e->party->name ?? '', $e->ref_no ?? '', $e->narration ?? '', (float) $e->debit ? Ui::money($e->debit) : '', (float) $e->credit ? Ui::money($e->credit) : ''])->all(),
            ['Total', '', '', '', Ui::money($v->entries->sum('debit')), Ui::money($v->entries->sum('credit'))]);
        $s[] = Ui::fields('Created', ['By' => ($v->creator->name ?? 'System') . ' · ' . $v->created_at?->format('d-M-Y H:i')]);
        if ($h = Ui::history($v)) $s[] = $h;
        return ['title' => $v->voucher_no, 'subtitle' => self::TYPES[$v->type] ?? $v->type, 'sections' => $s];
    }
    public function actions(array $data, int $id): array
    {
        $v = Voucher::find($id);
        if (!$v || $v->reference_type) return [];
        $a = [];
        if (auth()->user()?->can('vouchers.edit')) $a[] = $this->formAct('Edit', 'edit', ['id' => $id, 'type' => $v->type]);
        $a[] = $this->act('Delete', 'vouchers.destroy', ['type' => $v->type, 'id' => $id], ['style' => 'danger', 'confirm' => 'Delete ' . $v->voucher_no . '?']);
        return $a;
    }

    public function forms(): array
    {
        return ['create' => [
            'title' => fn($src, $ctx) => 'New ' . strtolower(rtrim(self::TYPES[$ctx['type'] ?? 'journal'] ?? 'voucher', 's')), 'route' => 'vouchers.store',
            'params' => fn($ctx) => ['type' => $ctx['type'] ?? 'journal'], 'source' => 'vouchers.create', 'source_params' => fn($ctx) => ['type' => $ctx['type'] ?? 'journal'],
            'notes' => 'Debits must equal credits. A customer or vendor can be tagged on a line for their statement.',
            'fields' => fn($src) => [Ui::req(Ui::input('voucher_date', 'Date', 'date')), Ui::input('narration', 'Narration', 'textarea'),
                ['type' => 'lines', 'name' => 'lines', 'label' => 'Lines', 'min' => 2, 'fields' => [
                    Ui::req(Ui::select('account_id', 'Account', Ui::options($src['accounts'] ?? [], 'id', fn($a) => $a->account_code . ' · ' . $a->name))),
                    Ui::input('debit', 'Debit', 'number'), Ui::input('credit', 'Credit', 'number'),
                    Ui::select('party_type', 'Party type', Ui::pairs(['' => '—', 'customer' => 'Customer', 'vendor' => 'Vendor'])),
                    Ui::select('party_id', 'Customer', Ui::options($src['customers'] ?? []), ['show_if' => ['field' => 'party_type', 'in' => ['customer']]]),
                    Ui::select('vendor_party_id', 'Vendor', Ui::options($src['vendors'] ?? []), ['show_if' => ['field' => 'party_type', 'in' => ['vendor']]]),
                    Ui::input('ref_no', 'Ref no.', 'text', ['help' => 'Cheque / bill no.']), Ui::input('narration', 'Remarks')]]],
            'values' => fn() => ['voucher_date' => now()->toDateString(), 'lines' => [['debit' => '', 'credit' => ''], ['debit' => '', 'credit' => '']]],
            'preview' => function ($v) {
                $dr = collect($v['lines'] ?? [])->sum(fn($l) => (float) ($l['debit'] ?? 0)); $cr = collect($v['lines'] ?? [])->sum(fn($l) => (float) ($l['credit'] ?? 0));
                return ['title' => 'Balance check', 'sections' => [Ui::fields(null, ['Debit' => Ui::money($dr), 'Credit' => Ui::money($cr), 'Difference' => Ui::money($dr - $cr)])]];
            },
            'transform' => function ($in) {
                foreach ($in['lines'] ?? [] as $i => $l) {
                    $t = $l['party_type'] ?? '';
                    $in['lines'][$i]['party_type'] = $t ?: null;
                    $in['lines'][$i]['party_id'] = $t === 'vendor' ? ($l['vendor_party_id'] ?? null) : ($t === 'customer' ? ($l['party_id'] ?? null) : null);
                    unset($in['lines'][$i]['vendor_party_id']);
                    foreach (['debit', 'credit'] as $k) if (($l[$k] ?? '') === '') $in['lines'][$i][$k] = 0;
                }
                return $in;
            },
        ],
        'edit' => [
            'title' => fn($src, $ctx) => 'Edit ' . ($src['voucher']->voucher_no ?? 'voucher'), 'route' => 'vouchers.update', 'method' => 'PUT', 'perm' => 'vouchers.edit',
            'params' => fn($ctx) => ['type' => $ctx['type'] ?? 'journal', 'id' => $ctx['id'] ?? 0], 'source' => 'vouchers.edit', 'source_params' => fn($ctx) => ['type' => $ctx['type'] ?? 'journal', 'id' => $ctx['id'] ?? 0],
            'notes' => 'Debits must equal credits. A customer or vendor can be tagged on a line for their statement.',
            'fields' => fn($src) => [Ui::req(Ui::input('voucher_date', 'Date', 'date')), Ui::input('narration', 'Narration', 'textarea'),
                ['type' => 'lines', 'name' => 'lines', 'label' => 'Lines', 'min' => 2, 'fields' => [
                    Ui::req(Ui::select('account_id', 'Account', Ui::options($src['accounts'] ?? [], 'id', fn($a) => $a->account_code . ' · ' . $a->name))),
                    Ui::input('debit', 'Debit', 'number'), Ui::input('credit', 'Credit', 'number'),
                    Ui::select('party_type', 'Party type', Ui::pairs(['' => '—', 'customer' => 'Customer', 'vendor' => 'Vendor'])),
                    Ui::select('party_id', 'Customer', Ui::options($src['customers'] ?? []), ['show_if' => ['field' => 'party_type', 'in' => ['customer']]]),
                    Ui::select('vendor_party_id', 'Vendor', Ui::options($src['vendors'] ?? []), ['show_if' => ['field' => 'party_type', 'in' => ['vendor']]]),
                    Ui::input('ref_no', 'Ref no.', 'text', ['help' => 'Cheque / bill no.']), Ui::input('narration', 'Remarks')]]],
            'values' => function ($src) {
                $v = $src['voucher'];
                return ['voucher_date' => Ui::ymd($v->voucher_date), 'narration' => $v->narration,
                    'lines' => $v->entries->map(fn($e) => ['account_id' => (string) $e->account_id, 'debit' => (float) $e->debit ?: '', 'credit' => (float) $e->credit ?: '',
                        'party_type' => (string) $e->party_type, 'party_id' => $e->party_type === 'customer' ? (string) $e->party_id : '',
                        'vendor_party_id' => $e->party_type === 'vendor' ? (string) $e->party_id : '', 'ref_no' => $e->ref_no ?? '', 'narration' => $e->narration ?? ''])->values()->all()];
            },
            'preview' => function ($v) {
                $dr = collect($v['lines'] ?? [])->sum(fn($l) => (float) ($l['debit'] ?? 0)); $cr = collect($v['lines'] ?? [])->sum(fn($l) => (float) ($l['credit'] ?? 0));
                return ['title' => 'Balance check', 'sections' => [Ui::fields(null, ['Debit' => Ui::money($dr), 'Credit' => Ui::money($cr), 'Difference' => Ui::money($dr - $cr)])]];
            },
            'transform' => function ($in) {
                foreach ($in['lines'] ?? [] as $i => $l) {
                    $t = $l['party_type'] ?? '';
                    $in['lines'][$i]['party_type'] = $t ?: null;
                    $in['lines'][$i]['party_id'] = $t === 'vendor' ? ($l['vendor_party_id'] ?? null) : ($t === 'customer' ? ($l['party_id'] ?? null) : null);
                    unset($in['lines'][$i]['vendor_party_id']);
                    foreach (['debit', 'credit'] as $k) if (($l[$k] ?? '') === '') $in['lines'][$i][$k] = 0;
                }
                return $in;
            },
        ]];
    }
}
