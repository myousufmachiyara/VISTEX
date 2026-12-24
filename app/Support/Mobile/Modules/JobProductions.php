<?php

namespace App\Support\Mobile\Modules;

use App\Models\{JobProduction, ProductionMaster, ProductionRemedy};
use App\Services\{CommercialInvoiceService, JobProductionService};
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/**
 * Production orders per customer job: kanta (open packs) → QC → remedy → cutting against the cutting program
 * → packing lists → dispatch → commercial invoice → closing report / close / reopen.
 */
class JobProductions extends Module
{
    public string $key = 'job_production';
    public string $title = 'Production Orders';
    public string $icon = 'precision_manufacturing';
    public string $group = 'Production';
    public int $order = 30;
    public ?string $perm = 'production_orders.index';
    public ?string $indexRoute = 'job_production.index';
    public ?string $showRoute = 'job_production.show';
    public bool $webPaginated = true;
    public array $fileRoutes = ['job_production.closing.print'];
    public array $targetRoutes = ['job_production.closing'];

    private function m($v): string { return rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.'); }
    private function cell($v): string { return $v > 0.0005 ? number_format($v, 2) : '—'; }

    public function indexQuery(Request $r): array { return array_filter($r->only('status'), fn($v) => $v !== null && $v !== ''); }
    public function items(array $data, Request $r): iterable { return $data['orders'] ?? []; }
    public function row($o): array
    {
        return ['id' => $o->id, 'title' => $o->production_no, 'subtitle' => ($o->job->customer->name ?? '') . ' · ' . ($o->job->job_no ?? ''),
            'meta' => 'PO ' . ($o->job->customer_po_number ?? '') . ' · started ' . Ui::date($o->start_date), 'status' => $o->status];
    }
    public function filters(array $data, Request $r): array { return [Ui::select('status', 'Status', Ui::pairs([JobProduction::OPEN => 'Open', 'Closed' => 'Closed']))]; }
    public function createForms(): array { return [['form' => 'create', 'label' => 'Start production order']]; }

    // ── record ──
    public function detail(array $data, int $id): array
    {
        $p = $data['p'];
        $job = $p->job;
        $s = [Ui::fields(null, ['Job' => $job->job_no, 'Customer' => $job->customer->name ?? null, 'Customer PO' => $job->customer_po_number,
            'Started' => Ui::date($p->start_date), 'Closed' => $p->closed_at ? $p->closed_at->format('d-M-Y H:i') : null, 'Remarks' => $p->remarks])];
        $links = [Ui::link('jobs', $job->id, $job->job_no, 'Customer order')];
        foreach ($data['orders'] as $o) $links[] = Ui::link('purchase_orders', $o->id, $o->order_no, ($o->vendor->name ?? '') . ' · ' . $o->status);
        $s[] = Ui::links('Customer order & processing lots', $links);

        $sum = collect($data['summary']);
        if ($sum->isNotEmpty()) {
            $s[] = Ui::table('Fabric by stage (m)', ['Fabric', 'Lot', ['label' => 'Unopened', 'align' => 'right'], ['label' => 'Opened', 'align' => 'right'],
                ['label' => 'Remedy', 'align' => 'right'], ['label' => 'Reprocess', 'align' => 'right'], ['label' => 'QC A', 'align' => 'right'], ['label' => 'QC B', 'align' => 'right'],
                ['label' => 'QC C', 'align' => 'right'], ['label' => 'At mill', 'align' => 'right'], ['label' => 'Leftover', 'align' => 'right']],
                $sum->map(fn($r) => [$r['product'], $r['lot_no'], $this->cell($r['fresh']), $this->cell($r['opened']), $this->cell($r['remedy']), $this->cell($r['reprocess']),
                    $this->cell($r['qc_A']), $this->cell($r['qc_B']), $this->cell($r['qc_C']), $this->cell($r['at_mill']), $this->cell($r['leftover'] ?? 0)])->all());
        }
        if ($data['progress']->isNotEmpty()) {
            $s[] = Ui::table('Cutting program', ['SKU', 'Article', ['label' => 'Planned yd', 'align' => 'right'], ['label' => 'Cut yd', 'align' => 'right'], ['label' => 'Units', 'align' => 'right'],
                ['label' => 'Packed yd', 'align' => 'right'], ['label' => '%', 'align' => 'right']],
                $data['progress']->map(fn($g) => [$g['line']->sku, trim($g['line']->article . ' ' . $g['line']->put_up_label), $this->m($g['line']->total_yards), $this->m($g['cut_yards']),
                    $this->m($g['cut_units']), $this->m($data['packed'][$g['line']->id] ?? 0), $g['pct'] !== null ? $g['pct'] . '%' : ''])->values()->all());
        }
        if ($p->kantas->isNotEmpty()) {
            $s[] = Ui::table('Kanta (packs opened)', ['Kanta #', 'Date', 'Fabric', 'Lot', 'Quality', ['label' => 'Packs', 'align' => 'right'], ['label' => 'Rolls', 'align' => 'right'], ['label' => 'Meters', 'align' => 'right']],
                $p->kantas->map(fn($k) => [$k->kanta_no, Ui::date($k->kanta_date), $k->product->name ?? '', $k->lot_no, $k->quality, $k->packs ?? '—', $k->rolls ?? '—', $this->m($k->meters)])->all());
        }
        if ($p->qcs->isNotEmpty()) {
            $s[] = Ui::table('QC', ['QC #', 'Date', 'Fabric', 'Lot', ['label' => 'Checked', 'align' => 'right'], ['label' => 'A / B / C', 'align' => 'right'], ['label' => 'Reprocess', 'align' => 'right'], ['label' => 'Remedy', 'align' => 'right']],
                $p->qcs->map(fn($q) => [$q->qc_no, Ui::date($q->qc_date), $q->product->name ?? '', $q->lot_no . ' ' . $q->quality, $this->m($q->qty_checked),
                    $this->m($q->pass_a) . ' / ' . $this->m($q->pass_b) . ' / ' . $this->m($q->pass_c), $this->m($q->reprocess_qty), $this->m($q->remedy_qty) . ($q->remedyType ? ' ' . $q->remedyType->name : '')])->all());
        }
        if ($p->remedies->isNotEmpty()) {
            $s[] = Ui::table('Remedy (in-house)', ['Remedy #', 'Type', 'Fabric', ['label' => 'Meters', 'align' => 'right'], 'Status'],
                $p->remedies->map(fn($r) => [$r->remedy_no, $r->remedyType->name ?? '', ($r->product->name ?? '') . ' · ' . $r->lot_no, $this->m($r->quantity), $r->status])->all());
        }
        if ($p->cuttings->isNotEmpty()) {
            $s[] = Ui::table('Cutting', ['Cut #', 'Date', 'Line', 'Fabric', ['label' => 'Units', 'align' => 'right'], ['label' => 'Cut yd', 'align' => 'right'], ['label' => 'Wastage yd', 'align' => 'right'], ['label' => 'Leftover yd', 'align' => 'right']],
                $p->cuttings->map(fn($c) => [$c->cutting_no, Ui::date($c->cutting_date), $c->programLine->sku ?? '', ($c->product->name ?? '') . ' · ' . $c->lot_no . ' ' . $c->grade,
                    $c->units !== null ? $this->m($c->units) : '', number_format($c->cut_yards, 2), number_format($c->wastage_yards, 2), number_format($c->leftover_yards, 2)])->all());
        }
        if ($p->packingLists->isNotEmpty()) {
            $s[] = Ui::links('Packing lists', $p->packingLists->map(fn($pl) => Ui::link('packing_lists', $pl->id, $pl->packing_no,
                ucfirst($pl->layout) . ' · ' . Ui::date($pl->packing_date) . ' · ' . $pl->status . ' · ' . $pl->dispatch_state . ($pl->invoice ? ' · ' . $pl->invoice->invoice_no : '')))->all());
            $inv = $p->packingLists->pluck('invoice')->filter()->unique('id');
            if ($inv->isNotEmpty()) $s[] = Ui::links('Commercial invoices', $inv->map(fn($i) => Ui::link('customer_invoices', $i->id, $i->invoice_no, Ui::date($i->invoice_date) . ' · ' . $i->status))->values()->all());
        }
        $ex = $data['expenses'] ?? collect();
        if ($ex->isNotEmpty()) {
            $s[] = Ui::table('Expenses against this order', ['Date', 'Account', 'Description', 'Staff', 'Payable', ['label' => 'Amount', 'align' => 'right']],
                $ex->map(fn($e) => [Ui::date($e->expense_date), $e->expenseAccount->name ?? '', $e->description ?? '', $e->staffAccount->name ?? '',
                    ($e->payableAccount->name ?? '') . ($e->vendor ? ' · ' . $e->vendor->name : ''), Ui::money($e->amount)])->all(),
                ['Total', '', '', '', '', Ui::money($ex->sum('amount'))]);
        }
        return ['title' => $p->production_no, 'subtitle' => ($job->customer->name ?? '') . ' · ' . $job->job_no, 'status' => $p->status, 'sections' => $s];
    }

    public function actions(array $data, int $id): array
    {
        $p = $data['p'];
        $open = $p->isOpen();
        $a = [];
        if ($open) {
            $a[] = $this->formAct('Kanta — open packs', 'kanta', ['id' => $id], ['style' => 'primary']);
            $a[] = $this->formAct('QC', 'qc', ['id' => $id]);
            if ($p->remedies->contains(fn($r) => !$r->isDone())) $a[] = $this->formAct('Remedy status', 'remedy', ['id' => $id]);
            if ($data['progress']->isNotEmpty()) {
                $a[] = $this->formAct('Cutting', 'cut', ['id' => $id]);
                $a[] = $this->formAct('New bolting list', 'create', ['production_id' => $id, 'layout' => 'bolting'], ['module' => 'packing_lists']);
                $a[] = $this->formAct('New rolling list', 'create', ['production_id' => $id, 'layout' => 'rolling'], ['module' => 'packing_lists']);
            }
            if ($p->kantas->isNotEmpty()) $a[] = $this->formAct('Delete a kanta', 'delete_kanta', ['id' => $id], ['style' => 'danger']);
            if ($p->qcs->isNotEmpty()) $a[] = $this->formAct('Delete a QC', 'delete_qc', ['id' => $id], ['style' => 'danger']);
            if ($p->cuttings->isNotEmpty()) $a[] = $this->formAct('Delete a cutting', 'delete_cut', ['id' => $id], ['style' => 'danger']);
        }
        if (!empty($data['expenseOptions'])) $a[] = $this->formAct('Add expense', 'expense', ['id' => $id]);
        if (app(CommercialInvoiceService::class)->invoiceable($p)->isNotEmpty()) $a[] = $this->formAct('Make commercial invoice', 'invoice', ['id' => $id], ['style' => 'primary']);
        $a[] = ['label' => 'Closing report', 'print' => 'job_production.closing.print', 'params' => ['id' => $id]];
        if ($open) $a[] = $this->formAct('Close order', 'close', ['id' => $id], ['style' => 'danger']);
        else $a[] = $this->act('Reopen order', 'job_production.reopen', ['id' => $id], ['confirm' => 'Reopen ' . $p->production_no . '?']);
        return $a;
    }

    // ── forms ──
    private function src(): array { return ['source' => 'job_production.show', 'source_params' => fn($ctx) => ['id' => $ctx['id'] ?? 0], 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0]]; }

    private function fabricOptions($rows, bool $withGrade, bool $yards = false): array
    {
        return collect($rows)->map(fn($r) => ['value' => $r['location_id'] . '|' . $r['product_id'] . '|' . $r['lot_no'] . ($withGrade ? '|' . $r['grade'] : ''),
            'label' => $r['product'] . ' · lot ' . $r['lot_no'] . ($withGrade ? ' · ' . $r['grade'] : '') . ' · ' . $r['location'] . ' — '
                . ($yards ? number_format($r['qty'] / 0.9144, 2) . ' yd' : number_format($r['qty'], 2) . ' m')])->values()->all();
    }

    public function forms(): array
    {
        $today = fn() => now()->toDateString();
        return [
            'expense' => ['title' => fn($src) => 'Expense · ' . $src['p']->production_no, 'route' => 'production_expenses.store', 'perm' => 'production_orders.index',
                'source' => 'job_production.show', 'source_params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
                'fields' => fn($src) => [
                    Ui::input('job_production_id', '', 'hidden'), Ui::req(Ui::input('expense_date', 'Date', 'date')),
                    Ui::req(Ui::select('expense_account_id', 'Expense account (Dr)', Ui::options($src['expenseOptions']['expenseAccounts'] ?? [], 'id', fn($a) => $a->account_code . ' — ' . $a->name))),
                    Ui::req(Ui::input('amount', 'Amount', 'number')),
                    Ui::select('staff_account_id', 'Staff (COA account)', Ui::options($src['expenseOptions']['staffAccounts'] ?? [])),
                    Ui::select('payable_account_id', 'Payable / paid from (Cr) — blank = staff account', Ui::options($src['expenseOptions']['payableAccounts'] ?? [], 'id', fn($a) => $a->account_code . ' — ' . $a->name)),
                    Ui::select('vendor_id', 'Vendor (when payable is Accounts Payable)', Ui::options($src['expenseOptions']['vendors'] ?? [])),
                    Ui::input('ref_no', 'Ref / bill no.'), Ui::input('description', 'Description'),
                ],
                'values' => fn($src) => ['job_production_id' => $src['p']->id, 'expense_date' => now()->toDateString()]],
            'create' => ['title' => 'Start production order', 'route' => 'job_production.store', 'source' => 'job_production.create',
                'source_query' => fn($ctx) => ['job_id' => $ctx['job_id'] ?? null],
                'fields' => fn($src) => [Ui::req(Ui::select('job_id', 'Customer order', Ui::options($src['jobs'] ?? [], 'id', fn($j) => $j->job_no . ' · ' . ($j->customer->name ?? '') . ' · ' . $j->customer_po_number))),
                    Ui::req(Ui::input('start_date', 'Start date', 'date')), Ui::input('remarks', 'Remarks', 'textarea')],
                'values' => fn($src) => ['start_date' => now()->toDateString(), 'job_id' => (string) ($src['preselect'] ?? '')]],

            'kanta' => $this->src() + ['title' => 'Kanta — open packs', 'route' => 'job_production.kanta.store', 'perm' => 'production_orders.create',
                'notes' => 'Open A first. Open B or C packs only when A falls short for the job. Unopened packs stay as they are.',
                'fields' => fn($src) => [Ui::req(Ui::select('fabric', 'Unopened fabric', $this->fabricOptions($src['unopened'], false))),
                    Ui::req(Ui::select('quality', 'Quality', Ui::pairs(['A' => 'A', 'B' => 'B', 'C' => 'C']))), Ui::input('packs', 'Packs', 'number'), Ui::input('rolls', 'Rolls', 'number'),
                    Ui::req(Ui::input('meters', 'Measured meters', 'number')), Ui::req(Ui::input('kanta_date', 'Date', 'date')), Ui::input('remarks', 'Remarks')],
                'values' => fn() => ['kanta_date' => $today(), 'quality' => 'A']],

            'qc' => $this->src() + ['title' => 'QC of opened fabric', 'route' => 'job_production.qc.store', 'perm' => 'production_orders.create',
                'fields' => fn($src) => [Ui::req(Ui::select('fabric', 'Opened fabric', $this->fabricOptions($src['opened'], true))),
                    Ui::req(Ui::input('qty_checked', 'Meters checked', 'number')), Ui::req(Ui::input('qc_date', 'Date', 'date')),
                    Ui::req(Ui::input('rolls', 'Rolls', 'number')), Ui::req(Ui::input('width_inch', 'Width (inch)', 'number')), Ui::input('gsm', 'GSM', 'number'), Ui::input('gross_kg', 'Gross kg', 'number'),
                    ['type' => 'heading', 'name' => '_h', 'label' => 'Result (meters) — must add up to meters checked'],
                    Ui::input('pass_a', 'Passed A', 'number'), Ui::input('pass_b', 'Passed B', 'number'), Ui::input('pass_c', 'Passed C', 'number'),
                    Ui::input('reprocess_qty', 'Reprocess at mill', 'number'), Ui::input('remedy_qty', 'Remedy in-house', 'number'),
                    Ui::select('remedy_type_id', 'Remedy type', Ui::pairs($src['remedyTypes'] ?? []), ['show_if' => ['field' => 'remedy_qty', 'filled' => true]]),
                    Ui::input('defects', 'Defects', 'multiselect', ['options' => Ui::pairs($src['defects'] ?? [])]), Ui::input('remarks', 'Remarks')],
                'values' => fn() => ['qc_date' => $today()]],

            'remedy' => $this->src() + ['title' => 'Remedy status', 'perm' => 'production_orders.edit',
                'route' => 'job_production.remedy.status', 'params' => fn($ctx, $in = []) => ['id' => $ctx['id'] ?? 0, 'remedyId' => $in['remedy_id'] ?? 0],
                'fields' => fn($src) => [Ui::req(Ui::select('remedy_id', 'Remedy', $src['p']->remedies->reject(fn($r) => $r->isDone())->map(fn($r) => ['value' => (string) $r->id,
                    'label' => $r->remedy_no . ' · ' . ($r->remedyType->name ?? '') . ' · ' . $this->m($r->quantity) . ' m · ' . $r->status])->values()->all())),
                    Ui::req(Ui::select('status', 'New status', Ui::pairs(array_combine(array_keys(ProductionRemedy::STATUSES), array_keys(ProductionRemedy::STATUSES))))),
                    Ui::input('remarks', 'Remarks')]],

            'cut' => $this->src() + ['title' => 'Cutting', 'route' => 'job_production.cutting.store', 'perm' => 'production_orders.create',
                'fields' => fn($src) => array_merge([
                    Ui::req(Ui::select('cutting_program_line_id', 'Cutting program line', $src['progress']->map(fn($g) => ['value' => (string) $g['line']->id,
                        'label' => $g['line']->sku . ' · ' . $g['line']->article . ' ' . $g['line']->put_up_label . ' — ' . $this->m($g['cut_yards']) . ' / ' . $this->m($g['line']->total_yards) . ' yd cut'
                            . ($g['line']->put_up_yards ? ' (' . $this->m($g['line']->put_up_yards) . ' yd/unit)' : '')])->values()->all())),
                    Ui::req(Ui::select('fabric', 'QC-passed fabric', $this->fabricOptions($src['cuttable'], true, true))),
                    Ui::req(Ui::input('cutting_date', 'Date', 'date')),
                    Ui::input('units', 'Units cut', 'number', ['help' => 'For lines cut in units (yards per unit is on the line)']),
                    Ui::input('cut_yards', 'Yards cut', 'number', ['help' => 'For lines cut by length']),
                    ['type' => 'heading', 'name' => '_hw', 'label' => 'Wastage (yd)']],
                    $src['wastageCats']->map(fn($w) => Ui::input('wastage.' . $w->id, $w->name, 'number', ['help' => $w->range_label]))->all(),
                    [Ui::input('leftover_yards', 'Leftover (yd)', 'number'), Ui::input('remarks', 'Remarks')]),
                'values' => fn() => ['cutting_date' => $today()]],

            'delete_kanta' => $this->deleteForm('kanta', 'Kanta', 'kantas', 'kanta_no', 'kantaId', 'job_production.kanta.destroy', 'The fabric goes back to unopened.'),
            'delete_qc' => $this->deleteForm('qc', 'QC', 'qcs', 'qc_no', 'qcId', 'job_production.qc.destroy', 'The fabric goes back to awaiting QC.'),
            'delete_cut' => $this->deleteForm('cut', 'Cutting', 'cuttings', 'cutting_no', 'cutId', 'job_production.cutting.destroy', 'The fabric goes back to QC passed.'),

            'close' => ['title' => 'Close production order', 'route' => 'job_production.close', 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
                'notes' => 'Closing locks the order. Check the closing report first.',
                'fields' => fn() => [Ui::input('qc_to_leftover', 'Move remaining QC-passed fabric to leftover', 'checkbox'), Ui::input('closing_remarks', 'Closing remarks', 'textarea')],
                'confirm' => 'Close this production order?'],

            'invoice' => [
                'title' => 'Commercial invoice', 'route' => 'job_production.invoice.store', 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
                'source' => 'job_production.invoice.create', 'source_params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
                'source_query' => fn($ctx) => isset($ctx['lists']) && $ctx['lists'] !== '' ? ['lists' => explode(',', $ctx['lists'])] : [],
                'fields' => function ($src) {
                    $cur = $src['draft']['header']['currency'] ?? '';
                    return [
                        Ui::req(Ui::input('lists', 'Packing lists (delivered)', 'multiselect', ['reload' => true, 'options' => $src['available']->map(fn($pl) => ['value' => (string) $pl->id,
                            'label' => $pl->packing_no . ' · ' . $pl->total_packages . ' ' . strtolower($pl->package_label) . ' · ' . number_format($pl->total_yards, 2) . ' yd'])->values()->all()])),
                        Ui::input('invoice_no', 'Invoice #', 'text', ['help' => 'Blank = next number']), Ui::req(Ui::input('invoice_date', 'Invoice date', 'date')),
                        Ui::input('exchange_rate', 'Exchange rate (' . $cur . ' → PKR)', 'number'),
                        Ui::input('consignee_name', 'Consignee'), Ui::input('consignee_address', 'Consignee address', 'textarea'), Ui::input('container_no', 'Container #'),
                        Ui::input('shipping_method', 'Shipping method'), Ui::input('fi_number', 'FI number'), Ui::input('country_of_origin', 'Country of origin'),
                        Ui::input('shipped_from', 'Shipped from'), Ui::input('destination', 'Destination'), Ui::input('payment_terms', 'Payment terms'),
                        Ui::input('hs_code', 'HS code'), Ui::input('collection', 'Collection'),
                        ['type' => 'lines', 'name' => 'lines', 'label' => 'Lines (' . $cur . ')', 'add' => false, 'remove' => false, 'title_field' => '_name', 'fields' => [
                            Ui::input('line_id', '', 'hidden'), Ui::input('_qty', 'Yards / packages', 'info'), Ui::input('description', 'Description'), Ui::req(Ui::input('rate', 'Rate per yard', 'number'))]],
                        Ui::input('remarks', 'Remarks', 'textarea'),
                    ];
                },
                'values' => function ($src) {
                    $v = $src['draft']['header'];
                    unset($v['currency']);
                    $v['lists'] = array_map('strval', $src['picked']);
                    $v['lines'] = $src['draft']['lines']->map(fn($l) => ['line_id' => $l['line']->id, '_name' => $l['line']->sku . ' · ' . $l['line']->article,
                        '_qty' => number_format($l['yards'], 2) . ' yd · ' . $l['packages'] . ' packages', 'description' => $l['description'], 'rate' => $l['rate']])->all();
                    return $v;
                },
                // the web keys lines by cutting program line id
                'transform' => function ($in) {
                    $lines = [];
                    foreach ($in['lines'] ?? [] as $l) $lines[$l['line_id']] = ['rate' => $l['rate'], 'description' => $l['description'] ?? null];
                    $in['lines'] = $lines;
                    return $in;
                },
            ],
        ];
    }

    private function deleteForm(string $what, string $label, string $rel, string $noField, string $param, string $route, string $note): array
    {
        return $this->src() + ['title' => 'Delete a ' . strtolower($label), 'route' => $route, 'method' => 'DELETE', 'perm' => 'production_orders.delete', 'notes' => $note,
            'params' => fn($ctx, $in = []) => ['id' => $ctx['id'] ?? 0, $param => $in['record_id'] ?? 0], 'submit_label' => 'Delete', 'confirm' => 'Delete it?',
            'fields' => fn($src) => [Ui::req(Ui::select('record_id', $label, $src['p']->$rel->map(fn($x) => ['value' => (string) $x->id,
                'label' => $x->$noField . ' · ' . ($x->product->name ?? '') . ' · ' . $x->lot_no])->values()->all()))]];
    }
}
