<?php

namespace App\Services;

use App\Models\{CustomerInvoice, CustomerInvoiceItem, CuttingProgramLine, JobProduction, LocationStockLedger, PackingList, PackingListRow, ProductCategory,
    ProductionCutting, ProductionCuttingWastage, ProductionMaster, ProductionQc, ProductionRemedy, PurchaseReceiving, StockMovement};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Job closing report: where every meter received for the customer PO went, per lot —
 *   received (GRNs of the job's processing POs) = still in a stage + at the mill + dispatched + leftover / pieces / wastage + other movements,
 * with QC results, cutting wastage by category, per-SKU progress (PO qty → cut → packed → dispatched → invoiced) and the money side.
 * Closing locks the production order once nothing is in progress.
 */
class JobClosingService
{
    public const YD = 0.9144;

    /** Balance columns of the reconciliation, in order. */
    public const COLUMNS = [
        'fresh' => 'Unopened', 'opened' => 'Opened', 'remedy' => 'In remedy', 'reprocess' => 'Reprocess hold', 'at_mill' => 'At mill / in transit',
        'qc_passed' => 'QC passed (not cut)', 'cut' => 'Cut (not packed)', 'packed' => 'Packed (not dispatched)', 'dispatched' => 'Dispatched',
        'leftover' => 'Leftover', 'remnant' => 'Usable pieces', 'wastage' => 'Wastage', 'rejected' => 'Rejected', 'other_status' => 'Other stock',
    ];

    /** Stages that must be empty before closing (unopened packs, leftover, pieces and wastage may stay). */
    private const IN_PROGRESS = ['opened' => 'opened, waiting for QC', 'remedy' => 'in remedy', 'reprocess' => 'on reprocess hold',
        'at_mill' => 'at the mill / in transit', 'cut' => 'cut but not packed', 'packed' => 'packed but not dispatched'];

    public function report(JobProduction $p): array
    {
        $p->loadMissing('job.customer');
        $lots = $p->lotNumbers();
        $fabric = $this->fabricIds();
        $lines = $this->lines($p);
        return [
            'lots' => $this->reconcile($p, $lots, $fabric),
            'qc' => $this->qc($p),
            'wastage' => $this->wastage($p),
            'lines' => $lines,
            'packing' => $this->packing($p),
            'invoices' => CustomerInvoice::where('job_id', $p->job_id)->where('format', 'commercial')->orderBy('invoice_date')->orderBy('id')->get(),
            'money' => $this->money($p, $lots, $fabric),
            'blockers' => $this->blockers($p),
            'qc_left' => $this->qcPassedLeft($p),
        ];
    }

    // ── Reconciliation per lot (meters) ─────────────────────────────

    private function reconcile(JobProduction $p, array $lots, Collection $fabric): array
    {
        $rows = [];
        if (!$lots) return $rows;
        $blank = fn($lot) => ['lot_no' => $lot, 'received' => 0.0, 'received_amount' => 0.0] + array_fill_keys(array_keys(self::COLUMNS), 0.0) + ['other' => 0.0];

        // Received: GRNs of the job's own processing POs (reprocess returns are fabric coming back, not new fabric)
        $receivings = PurchaseReceiving::whereIn('purchase_order_id', $p->processingOrders()->pluck('id'))->pluck('id');
        $in = LocationStockLedger::join('locations as l', 'l.id', '=', 'location_stock_ledger.location_id')->whereNull('l.vendor_id')
            ->whereIn('location_stock_ledger.lot_no', $lots)->whereIn('location_stock_ledger.product_id', $fabric)
            ->whereIn('location_stock_ledger.reference_type', ['PurchaseReceiving', 'PurchaseReceivingRejection'])
            ->whereIn('location_stock_ledger.reference_id', $receivings->all() ?: [0])
            ->groupBy('location_stock_ledger.lot_no')->selectRaw('location_stock_ledger.lot_no, SUM(location_stock_ledger.quantity) q, SUM(location_stock_ledger.amount) a')->get();
        foreach ($in as $r) { $rows[$r->lot_no] ??= $blank($r->lot_no); $rows[$r->lot_no]['received'] = (float) $r->q; $rows[$r->lot_no]['received_amount'] = (float) $r->a; }

        // What is where now
        $bal = LocationStockLedger::join('locations as l', 'l.id', '=', 'location_stock_ledger.location_id')
            ->whereIn('location_stock_ledger.lot_no', $lots)->whereIn('location_stock_ledger.product_id', $fabric)
            ->groupBy('location_stock_ledger.lot_no', 'location_stock_ledger.status', DB::raw('l.vendor_id IS NULL'))
            ->selectRaw('location_stock_ledger.lot_no, location_stock_ledger.status, (l.vendor_id IS NULL) AS ours, SUM(location_stock_ledger.quantity) q')->get();
        foreach ($bal as $r) {
            $rows[$r->lot_no] ??= $blank($r->lot_no);
            $col = in_array($r->status, ['in_process', 'in_transit'], true) || !$r->ours ? 'at_mill'
                : (array_key_exists($r->status, self::COLUMNS) ? $r->status : 'other_status');
            $rows[$r->lot_no][$col] += (float) $r->q;
        }

        // Dispatched to the customer (sale gate passes, net of the packed stock they took)
        $sales = StockMovement::where('movement_type', StockMovement::SALE)->pluck('id');
        $out = LocationStockLedger::whereIn('lot_no', $lots)->whereIn('product_id', $fabric)->where('reference_type', 'StockMovement')
            ->whereIn('reference_id', $sales->all() ?: [0])->where('quantity', '<', 0)
            ->groupBy('lot_no')->selectRaw('lot_no, -SUM(quantity) q')->pluck('q', 'lot_no');
        foreach ($out as $lot => $q) { $rows[$lot] ??= $blank($lot); $rows[$lot]['dispatched'] = (float) $q; }

        foreach ($rows as &$r) {
            $accounted = array_sum(array_intersect_key($r, self::COLUMNS));
            $r['other'] = round($r['received'] - $accounted, 3);   // shrinkage at the mill, returns to the mill, adjustments
            foreach ($r as $k => $v) if (is_float($v)) $r[$k] = round($v, 3);
        }
        ksort($rows);
        return array_values($rows);
    }

    // ── QC ──────────────────────────────────────────────────────────

    private function qc(JobProduction $p): array
    {
        $qcs = ProductionQc::where('job_production_id', $p->id)->get();
        $defects = [];
        $names = ProductionMaster::ofType('defect')->pluck('name', 'id');
        foreach ($qcs as $q) foreach ((array) $q->defects as $id) $defects[$names[$id] ?? "#{$id}"] = ($defects[$names[$id] ?? "#{$id}"] ?? 0) + 1;
        arsort($defects);
        return [
            'checked' => (float) $qcs->sum('qty_checked'), 'pass_a' => (float) $qcs->sum('pass_a'), 'pass_b' => (float) $qcs->sum('pass_b'),
            'pass_c' => (float) $qcs->sum('pass_c'), 'reprocess' => (float) $qcs->sum('reprocess_qty'), 'remedy' => (float) $qcs->sum('remedy_qty'),
            'count' => $qcs->count(), 'defects' => $defects,
            'remedies' => ProductionRemedy::where('job_production_id', $p->id)->groupBy('status')->selectRaw('status, COUNT(*) n, SUM(quantity) q')->get(),
        ];
    }

    // ── Cutting wastage (yards) ─────────────────────────────────────

    private function wastage(JobProduction $p): array
    {
        $cuts = ProductionCutting::where('job_production_id', $p->id);
        $taken = (float) (clone $cuts)->sum('taken_yards');
        $cats = ProductionCuttingWastage::whereIn('production_cutting_id', (clone $cuts)->pluck('id'))
            ->groupBy('category_name', 'is_waste')->selectRaw('category_name, is_waste, SUM(yards) y')->orderByDesc('is_waste')->orderBy('category_name')->get()
            ->map(fn($r) => ['name' => $r->category_name, 'is_waste' => (bool) $r->is_waste, 'yards' => round((float) $r->y, 3),
                'pct' => $taken > 0 ? round($r->y / $taken * 100, 2) : 0]);
        $leftover = (float) (clone $cuts)->sum('leftover_yards');
        $cut = (float) (clone $cuts)->sum('cut_yards');
        return ['taken' => round($taken, 3), 'cut' => round($cut, 3), 'categories' => $cats, 'leftover' => round($leftover, 3),
            'waste' => round($cats->where('is_waste', true)->sum('yards'), 3), 'pieces' => round($cats->where('is_waste', false)->sum('yards'), 3),
            'cut_pct' => $taken > 0 ? round($cut / $taken * 100, 2) : 0, 'leftover_pct' => $taken > 0 ? round($leftover / $taken * 100, 2) : 0];
    }

    // ── Per SKU: PO qty → cut → packed → dispatched → invoiced (yards) ─

    private function lines(JobProduction $p): Collection
    {
        $cutLines = ProductionCutting::where('job_production_id', $p->id)->pluck('cutting_program_line_id');
        $lines = $p->programLines()->get()->concat(CuttingProgramLine::whereIn('id', $cutLines)->get())->unique('id')->values();
        $ids = $lines->pluck('id');
        $sum = fn($q, $col) => $q->whereIn('cutting_program_line_id', $ids)->groupBy('cutting_program_line_id')
            ->selectRaw("cutting_program_line_id, SUM({$col}) v")->pluck('v', 'cutting_program_line_id');
        $cut = $sum(ProductionCutting::where('job_production_id', $p->id), 'cut_yards');
        $units = $sum(ProductionCutting::where('job_production_id', $p->id), 'units');
        $waste = $sum(ProductionCutting::where('job_production_id', $p->id), 'wastage_yards');
        $left = $sum(ProductionCutting::where('job_production_id', $p->id), 'leftover_yards');
        $finalLists = PackingList::where('job_production_id', $p->id)->where('status', PackingList::FINAL)->with('dispatches')->get();
        $delivered = $finalLists->filter(fn($pl) => $pl->dispatch_state === 'delivered')->pluck('id');
        $packed = $sum(PackingListRow::whereIn('packing_list_id', $finalLists->pluck('id')), 'yards');
        $dispatched = $sum(PackingListRow::whereIn('packing_list_id', $delivered), 'yards');
        $cartons = PackingListRow::whereIn('packing_list_id', $finalLists->pluck('id'))->whereIn('cutting_program_line_id', $ids)
            ->groupBy('cutting_program_line_id')->selectRaw('cutting_program_line_id, COUNT(*) v')->pluck('v', 'cutting_program_line_id');
        $inv = CustomerInvoiceItem::join('customer_invoices as i', 'i.id', '=', 'customer_invoice_items.customer_invoice_id')
            ->where('i.status', '!=', 'Cancelled')->whereIn('customer_invoice_items.cutting_program_line_id', $ids)
            ->groupBy('customer_invoice_items.cutting_program_line_id')
            ->selectRaw('customer_invoice_items.cutting_program_line_id id, SUM(customer_invoice_items.quantity) y, SUM(customer_invoice_items.amount) a')->get()->keyBy('id');
        return $lines->map(fn($l) => [
            'line' => $l, 'po_yards' => (float) $l->total_yards, 'units' => (float) ($units[$l->id] ?? 0), 'cut' => (float) ($cut[$l->id] ?? 0),
            'waste' => (float) ($waste[$l->id] ?? 0), 'leftover' => (float) ($left[$l->id] ?? 0), 'packed' => (float) ($packed[$l->id] ?? 0),
            'packages' => (int) ($cartons[$l->id] ?? 0), 'dispatched' => (float) ($dispatched[$l->id] ?? 0),
            'invoiced' => (float) ($inv[$l->id]->y ?? 0), 'amount' => (float) ($inv[$l->id]->a ?? 0),
            'pct' => $l->total_yards > 0 ? round(($packed[$l->id] ?? 0) / $l->total_yards * 100, 1) : null,
        ]);
    }

    private function packing(JobProduction $p): array
    {
        $lists = PackingList::where('job_production_id', $p->id)->get();
        $final = $lists->where('status', PackingList::FINAL);
        return ['lists' => $final->count(), 'drafts' => $lists->where('status', PackingList::DRAFT)->count(),
            'cartons' => (int) $final->where('layout', 'bolting')->sum('total_packages'), 'rolls' => (int) $final->where('layout', 'rolling')->sum('total_packages'),
            'bolts' => (float) $final->sum('total_bolts'), 'yards' => (float) $final->sum('total_yards'), 'packaging' => (float) $final->sum('packaging_amount')];
    }

    // ── Money (PKR) ─────────────────────────────────────────────────

    private function money(JobProduction $p, array $lots, Collection $fabric): array
    {
        $listIds = PackingList::where('job_production_id', $p->id)->pluck('id');
        $cogs = (float) StockMovement::where('movement_type', StockMovement::SALE)->whereIn('packing_list_id', $listIds->all() ?: [0])
            ->where('status', StockMovement::RECEIVED)->sum('cogs_amount');
        $invoices = CustomerInvoice::where('job_id', $p->job_id)->where('format', 'commercial')->where('status', '!=', 'Cancelled')->get();
        $revenue = (float) $invoices->sum('total_pkr');
        $held = $lots ? LocationStockLedger::join('locations as l', 'l.id', '=', 'location_stock_ledger.location_id')->whereNull('l.vendor_id')
            ->whereIn('location_stock_ledger.lot_no', $lots)->whereIn('location_stock_ledger.product_id', $fabric)
            ->whereIn('location_stock_ledger.status', ['leftover', 'remnant', 'wastage'])
            ->groupBy('location_stock_ledger.status')->selectRaw('location_stock_ledger.status, SUM(location_stock_ledger.amount) a')->pluck('a', 'status') : collect();
        $expenses = \Illuminate\Support\Facades\Schema::hasTable('production_expenses') ? \App\Services\ProductionExpenseService::totalFor($p->id) : 0.0;
        return ['packaging' => (float) PackingList::where('job_production_id', $p->id)->where('status', PackingList::FINAL)->sum('packaging_amount'),
            'cogs' => $cogs, 'revenue' => $revenue, 'gross' => round($revenue - $cogs, 2), 'margin' => $revenue > 0 ? round(($revenue - $cogs) / $revenue * 100, 1) : null,
            'expenses' => $expenses, 'net' => round($revenue - $cogs - $expenses, 2), 'net_margin' => $revenue > 0 ? round(($revenue - $cogs - $expenses) / $revenue * 100, 1) : null,
            'invoiced_fc' => $invoices->groupBy('currency')->map(fn($g) => $g->sum('total')),
            'leftover_value' => (float) ($held['leftover'] ?? 0), 'remnant_value' => (float) ($held['remnant'] ?? 0), 'wastage_value' => (float) ($held['wastage'] ?? 0)];
    }

    // ── Closing ─────────────────────────────────────────────────────

    /** Reasons the order cannot be closed yet (empty = can close). QC-passed fabric is handled on closing. */
    public function blockers(JobProduction $p): array
    {
        $out = [];
        $totals = [];
        foreach ($this->reconcile($p, $p->lotNumbers(), $this->fabricIds()) as $r) foreach (self::IN_PROGRESS as $k => $_) $totals[$k] = ($totals[$k] ?? 0) + $r[$k];
        foreach (self::IN_PROGRESS as $k => $label) {
            if (($totals[$k] ?? 0) > 0.0005) $out[] = number_format($totals[$k], 2) . " m {$label}";
        }
        $lists = PackingList::where('job_production_id', $p->id)->with('dispatches')->get();
        if ($n = $lists->where('status', PackingList::DRAFT)->count()) $out[] = "{$n} draft packing list(s)";
        $final = $lists->where('status', PackingList::FINAL);
        if ($n = $final->filter(fn($pl) => $pl->dispatch_state === 'pending')->count()) $out[] = "{$n} packing list(s) on an open gate pass";
        if ($n = $final->filter(fn($pl) => $pl->dispatch_state === 'delivered' && !$pl->customer_invoice_id)->count()) $out[] = "{$n} delivered packing list(s) not invoiced";
        $open = ProductionRemedy::where('job_production_id', $p->id)->where('status', '!=', 'Done')->count();
        if ($open) $out[] = "{$open} remedy job(s) not done";
        return $out;
    }

    /** QC-passed fabric still uncut, per warehouse / product / lot / grade. */
    public function qcPassedLeft(JobProduction $p): Collection
    {
        return app(JobProductionService::class)->cuttable($p);
    }

    public function close(JobProduction $p, bool $qcToLeftover, ?string $remarks, int $userId): JobProduction
    {
        return DB::transaction(function () use ($p, $qcToLeftover, $remarks, $userId) {
            $p = JobProduction::lockForUpdate()->findOrFail($p->id);
            if (!$p->isOpen()) throw new \Exception("{$p->production_no} is already closed.");
            if ($b = $this->blockers($p)) throw new \Exception("{$p->production_no} cannot be closed yet: " . implode('; ', $b) . '.');
            $left = $this->qcPassedLeft($p);
            if ($left->isNotEmpty() && !$qcToLeftover) {
                throw new \Exception(number_format($left->sum('qty'), 2) . ' m QC-passed fabric is not cut. Tick "move it to leftover" to close, or cut it first.');
            }
            $date = now()->toDateString();
            foreach ($left as $r) {
                $q = (float) $r['qty'];
                $amt = round((float) LocationStockLedger::where('location_id', $r['location_id'])->where('product_id', $r['product_id'])->where('lot_no', $r['lot_no'])
                    ->where('status', 'qc_passed')->where('grade', $r['grade'])->sum('amount'), 2);
                foreach ([['qc_passed', -$q, -$amt], ['leftover', $q, $amt]] as [$status, $qty, $a]) {
                    LocationStockLedger::create(['doc_no' => $p->production_no, 'location_id' => $r['location_id'], 'product_id' => $r['product_id'],
                        'lot_no' => $r['lot_no'], 'grade' => $r['grade'], 'status' => $status, 'quantity' => round($qty, 3), 'amount' => $a,
                        'reference_type' => 'JobProductionClose', 'reference_id' => $p->id, 'entry_date' => $date,
                        'remarks' => "Closing {$p->production_no}: QC-passed not cut → leftover"]);
                }
            }
            $p->update(['status' => JobProduction::CLOSED, 'closed_at' => now(), 'closed_by' => $userId,
                'closing_remarks' => trim((string) $remarks) ?: null, 'updated_by' => $userId]);
            return $p;
        });
    }

    public function reopen(JobProduction $p, int $userId): JobProduction
    {
        return DB::transaction(function () use ($p, $userId) {
            $p = JobProduction::lockForUpdate()->findOrFail($p->id);
            if ($p->isOpen()) throw new \Exception("{$p->production_no} is already open.");
            // Fabric moved to leftover on closing goes back to QC passed — if it is still there
            $moved = LocationStockLedger::where('reference_type', 'JobProductionClose')->where('reference_id', $p->id)->where('status', 'leftover')->get();
            foreach ($moved as $m) {
                $have = LocationStockLedger::balance($m->location_id, $m->product_id, 'leftover', $m->lot_no, $m->grade);
                if ($have + 0.001 < (float) $m->quantity) throw new \Exception("The leftover moved on closing (lot {$m->lot_no}) has since been used — {$p->production_no} cannot be reopened.");
            }
            LocationStockLedger::where('reference_type', 'JobProductionClose')->where('reference_id', $p->id)->delete();
            $p->update(['status' => JobProduction::OPEN, 'closed_at' => null, 'closed_by' => null, 'updated_by' => $userId]);
            return $p;
        });
    }

    private function fabricIds(): Collection
    {
        return \App\Models\Product::where('category_id', ProductCategory::where('code', 'processed')->value('id'))->pluck('id');
    }
}
