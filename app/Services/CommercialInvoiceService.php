<?php

namespace App\Services;

use App\Models\{CompanySetting, CustomerInvoice, CustomerInvoiceItem, JobProduction, PackingList, StockMovement, StockMovementItem};
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Commercial invoice (client format) from delivered packing lists of one production order / customer PO.
 *   One line per cutting-program SKU: yards packed, packages (cartons / rolls), rate per yard, amount — in the order's currency.
 *   Stored as a customer invoice (format 'commercial') with one item per delivered gate-pass line, so receipts,
 *   credit notes, cancellation and the customer ledger work as for any other invoice.
 *   Posting: Dr Accounts Receivable (customer) / Cr Sales Revenue (PKR at the invoice exchange rate). No sales tax (export).
 */
class CommercialInvoiceService
{
    private const YD = 0.9144;

    public function __construct(
        private DocumentNumberService $numbers,
        private VoucherService $vouchers,
        private AccountMappingService $mapping,
    ) {}

    /** Final, delivered, not yet invoiced packing lists of the order. */
    public function invoiceable(JobProduction $p): Collection
    {
        return $p->packingLists()->where('status', PackingList::FINAL)->whereNull('customer_invoice_id')->orderBy('packing_date')->orderBy('id')->get()
            ->filter(fn(PackingList $pl) => $pl->dispatch_state === 'delivered')->values();
    }

    /** Lists picked for an invoice, checked; and their SKU lines with defaults. */
    public function draft(JobProduction $p, array $listIds): array
    {
        $lists = $this->lists($p, $listIds);
        $job = $p->job;
        $lines = [];
        foreach ($lists as $pl) {
            foreach ($pl->rows as $r) {
                $l = $r->programLine;
                $k = $r->cutting_program_line_id;
                $lines[$k] ??= ['line' => $l, 'yards' => 0, 'packages' => 0, 'collection' => $pl->collection,
                    'description' => $this->describe($l), 'rate' => $this->defaultRate($job, $l, $pl->collection)];
                $lines[$k]['yards'] += (float) $r->yards;
                $lines[$k]['packages']++;
            }
        }
        foreach ($lines as &$x) $x['yards'] = round($x['yards'], 3);
        $s = CompanySetting::allValues();
        $days = (int) $job->payment_term_days;
        return [
            'lists' => $lists,
            'lines' => collect($lines)->values(),
            'header' => [
                'invoice_no' => $this->numbers->next('customer_invoice', 'customer_invoices', 'invoice_no', 'INV'),
                'invoice_date' => now()->toDateString(), 'currency' => $job->currency ?: 'USD', 'exchange_rate' => (float) $job->exchange_rate ?: null,
                'consignee_name' => $job->consignee_name ?: ($job->customer->name ?? ''),
                'consignee_address' => $job->shipping_address ?: ($job->customer->address ?? ''),
                'container_no' => '', 'fi_number' => 'N/A', 'destination' => '',
                'shipping_method' => $s['shipping_method'] ?? '', 'country_of_origin' => $s['country_of_origin'] ?? '',
                'shipped_from' => $s['shipped_from'] ?? '', 'hs_code' => $s['hs_code'] ?? '',
                'payment_terms' => $job->payment_term_note ?: ($days ? "Net {$days}" : ''),
                'collection' => $lists->pluck('collection')->filter()->unique()->implode(', '),
            ],
        ];
    }

    /**
     * $data: header fields (invoice_no optional, invoice_date, exchange_rate, container_no, ...);
     * $lineInputs: [cutting_program_line_id => ['rate' => .., 'description' => ..]]
     */
    public function create(JobProduction $p, array $data, array $listIds, array $lineInputs, int $userId): CustomerInvoice
    {
        return DB::transaction(function () use ($p, $data, $listIds, $lineInputs, $userId) {
            $lists = $this->lists($p, $listIds, true);
            $job = $p->job;
            $customer = $job->customer;
            $currency = $job->currency ?: 'USD';
            $rate = $currency === 'PKR' ? 1 : round((float) ($data['exchange_rate'] ?? 0), 4);
            if ($rate <= 0) throw new \Exception("Enter the {$currency} → PKR exchange rate.");

            $no = trim((string) ($data['invoice_no'] ?? '')) ?: $this->numbers->next('customer_invoice', 'customer_invoices', 'invoice_no', 'INV');
            if (CustomerInvoice::where('invoice_no', $no)->exists()) throw new \Exception("Invoice number {$no} is already used.");
            $date = $data['invoice_date'] ?? now()->toDateString();
            $due = in_array($job->payment_term_type, ['credit', 'pdc']) && $job->payment_term_days ? Carbon::parse($date)->addDays((int) $job->payment_term_days)->toDateString() : $date;

            // Group packing rows and delivered gate-pass lines by program line
            $groups = [];
            foreach ($lists as $pl) {
                foreach ($pl->rows as $r) {
                    $g = &$groups[$r->cutting_program_line_id];
                    $g['line'] ??= $r->programLine;
                    $g['yards'] = ($g['yards'] ?? 0) + (float) $r->yards;
                    $g['packages'] = ($g['packages'] ?? 0) + 1;
                    unset($g);
                }
                foreach ($pl->activeDispatch()->items()->lockForUpdate()->get() as $mi) $groups[$mi->cutting_program_line_id]['items'][] = $mi;
            }

            $invoice = CustomerInvoice::create([
                'invoice_no' => $no, 'customer_id' => $customer->id, 'invoice_date' => $date, 'due_date' => $due, 'currency' => $currency,
                'exchange_rate' => $rate, 'status' => 'Unpaid', 'remarks' => $data['remarks'] ?? null, 'created_by' => $userId,
                'format' => 'commercial', 'job_id' => $job->id,
                'customer_po_numbers' => collect($groups)->pluck('line.po_number')->filter()->unique()->implode(', ') ?: $job->customer_po_number,
            ] + collect($data)->only(['consignee_name', 'consignee_address', 'container_no', 'shipping_method', 'fi_number', 'country_of_origin',
                'shipped_from', 'destination', 'payment_terms', 'hs_code', 'collection'])->map(fn($v) => trim((string) $v) === '' ? null : trim((string) $v))->all());

            $sub = 0; $packages = 0;
            foreach ($groups as $lineId => $g) {
                $l = $g['line'];
                $unitRate = round((float) ($lineInputs[$lineId]['rate'] ?? 0), 4);
                if ($unitRate <= 0) throw new \Exception("Enter the rate per yard for {$l->sku}.");
                $desc = trim((string) ($lineInputs[$lineId]['description'] ?? '')) ?: $this->describe($l);
                $items = $g['items'] ?? [];
                if (!$items) throw new \Exception("{$l->sku}: no delivered goods found on the gate passes.");
                $left = []; $fullM = 0;
                foreach ($items as $mi) {
                    $fullM += (float) $mi->quantity;
                    $q = round((float) $mi->quantity - (float) $mi->invoiced_qty - (float) $mi->returned_qty, 3);
                    if ($q > 0.0005) $left[] = [$mi, $q];
                }
                $totalM = array_sum(array_column($left, 1));
                if ($totalM <= 0.0005) throw new \Exception("{$l->sku}: already invoiced or returned.");
                // Bill the packed yards (less anything the customer sent back)
                $yards = round($g['yards'] * ($fullM > 0 ? $totalM / $fullM : 1), 3);
                $lineAmount = round($yards * $unitRate, 2);
                $doneY = 0; $doneA = 0; $n = count($left);
                foreach ($left as $i => [$mi, $q]) {
                    $last = $i === $n - 1;
                    $y = $last ? round($yards - $doneY, 3) : round($q / self::YD, 3);
                    $a = $last ? round($lineAmount - $doneA, 2) : round($y * $unitRate, 2);
                    CustomerInvoiceItem::create([
                        'customer_invoice_id' => $invoice->id, 'stock_movement_item_id' => $mi->id, 'product_id' => $mi->product_id,
                        'cutting_program_line_id' => $lineId, 'description' => $desc, 'delivered_qty' => $q, 'quantity' => $y, 'unit' => 'YD',
                        'rate' => $unitRate, 'discount_pct' => 0, 'amount' => $a, 'tax_rate' => 0, 'tax_amount' => 0,
                        'packages' => $i === 0 ? $g['packages'] : 0,
                    ]);
                    $mi->increment('invoiced_qty', $q);
                    $doneY += $y; $doneA += $a;
                }
                $sub += $lineAmount; $packages += $g['packages'];
            }
            $sub = round($sub, 2);
            $totalPkr = round($sub * $rate, 2);
            $invoice->update(['subtotal' => $sub, 'tax_amount' => 0, 'total' => $sub, 'total_pkr' => $totalPkr, 'total_packages' => $packages]);
            PackingList::whereIn('id', $lists->pluck('id'))->update(['customer_invoice_id' => $invoice->id]);

            $ar = $this->mapping->accountId('accounts_receivable'); $rev = $this->mapping->accountId('sales_revenue');
            if (!$ar || !$rev) throw new \Exception('Receivable / Sales Revenue account mapping is missing.');
            $this->vouchers->post('system', $date, [
                ['account_id' => $ar, 'debit' => $totalPkr, 'credit' => 0, 'party_type' => 'customer', 'party_id' => $customer->id],
                ['account_id' => $rev, 'debit' => 0, 'credit' => $totalPkr],
            ], "Commercial invoice {$no} — {$customer->name}, PO {$invoice->customer_po_numbers}" . ($currency !== 'PKR' ? " ({$currency} {$sub} @ {$rate})" : ''),
                'CustomerInvoice', $invoice->id, $userId);

            return $invoice->fresh('items');
        });
    }

    /** Picked lists: must belong to this order, be final, delivered and not invoiced. */
    private function lists(JobProduction $p, array $ids, bool $lock = false): Collection
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) throw new \Exception('Pick at least one delivered packing list.');
        $lists = PackingList::with('rows.programLine')->where('job_production_id', $p->id)->whereIn('id', $ids)
            ->when($lock, fn($q) => $q->lockForUpdate())->orderBy('packing_date')->orderBy('id')->get();
        if ($lists->count() !== count($ids)) throw new \Exception('A packing list picked is not on this production order.');
        foreach ($lists as $pl) {
            if ($pl->isDraft()) throw new \Exception("{$pl->packing_no} is still a draft.");
            if ($pl->customer_invoice_id) throw new \Exception("{$pl->packing_no} is already on invoice " . ($pl->invoice->invoice_no ?? '') . '.');
            if ($pl->dispatch_state !== 'delivered') throw new \Exception("{$pl->packing_no} has not left the gate yet — it can be invoiced once delivered.");
        }
        return $lists;
    }

    /** Design, plus the width when the design name does not already carry it. */
    private function describe($l): string
    {
        $d = trim((string) $l->design); $w = trim((string) $l->width);
        return $w && stripos($d, $w) === false ? trim("{$d} {$w}") : $d;
    }

    /** Last rate billed to this customer for the SKU; else the customer order's unit price, per yard. */
    private function defaultRate($job, $line, ?string $collection): ?float
    {
        $last = CustomerInvoiceItem::join('customer_invoices as i', 'i.id', '=', 'customer_invoice_items.customer_invoice_id')
            ->join('cutting_program_lines as l', 'l.id', '=', 'customer_invoice_items.cutting_program_line_id')
            ->where('i.customer_id', $job->customer_id)->where('i.status', '!=', 'Cancelled')->where('l.sku', $line->sku)
            ->orderByDesc('customer_invoice_items.id')->value('customer_invoice_items.rate');
        if ($last) return (float) $last;
        $items = DB::table('job_order_items')->where('job_id', $job->id)->where('unit_price', '>', 0)->get();
        $item = $items->first(fn($i) => $collection && strcasecmp(trim((string) $i->collection), trim($collection)) === 0) ?? $items->first();
        if (!$item) return null;
        $unit = DB::table('measurement_units')->where('id', $item->measurement_unit)->value('shortcode');
        return round((float) $item->unit_price * ($unit === 'm' ? self::YD : 1), 4);
    }
}
