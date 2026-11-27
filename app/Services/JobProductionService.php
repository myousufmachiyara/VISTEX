<?php

namespace App\Services;

use App\Models\{CuttingProgramLine, Job, JobProduction, Location, LocationStockLedger, Product, ProductCategory, ProductionCutting,
    ProductionCuttingWastage, ProductionKanta, ProductionMaster, ProductionQc, ProductionRemedy, ProductionRemedyLog};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Production order per customer job (part 1: kanta, QC, reprocess hand-off, in-house remedy).
 *
 * Fabric of the job = processed fabric in the lots of the job's processing POs (lot # = PPO order #).
 * Stock moves at the same value from stage to stage (no accounting entries):
 *   Kanta   fresh (unopened, any grade)  → opened (quality opened: A / B / C, measured meters)
 *   QC      opened → qc_passed A / B / C   (ready for cutting)
 *                  → reprocess              (picked up by Purchase → Reprocess: FOC or billed, back via the mill)
 *                  → remedy                 (in-house: On hold → In process → Done)
 *   Remedy  Done: remedy → opened           (back to QC)
 *   Cutting qc_passed → cut (pieces for a cutting program line) + remnant (usable 1-up / 2-up)
 *                       + wastage (chillar, pao-pona …) + leftover (stays in stock under the same design)
 * Every entry can be deleted while what it produced is still untouched; that reverses its stock rows.
 */
class JobProductionService
{
    public function __construct(private DocumentNumberService $numbers) {}

    // ── Production order ────────────────────────────────────────────

    public function create(int $jobId, array $data, int $userId): JobProduction
    {
        return DB::transaction(function () use ($jobId, $data, $userId) {
            $job = Job::lockForUpdate()->findOrFail($jobId);
            if ($job->status !== 'Approved') throw new \Exception("{$job->job_no} is {$job->status} — production starts only for an approved job.");
            if (JobProduction::where('job_id', $job->id)->exists()) throw new \Exception("{$job->job_no} already has a production order.");

            return JobProduction::create([
                'production_no' => $this->numbers->next('job_production', 'job_productions', 'production_no', 'PRD'),
                'job_id' => $job->id,
                'start_date' => $data['start_date'] ?? now()->toDateString(),
                'status' => JobProduction::OPEN,
                'remarks' => trim((string) ($data['remarks'] ?? '')) ?: null,
                'created_by' => $userId,
            ]);
        });
    }

    /** Approved jobs that don't have a production order yet. */
    public function jobsWithoutProduction(): Collection
    {
        return Job::with('customer:id,name')->where('status', 'Approved')
            ->whereNotIn('id', JobProduction::pluck('job_id'))->orderByDesc('id')
            ->get(['id', 'job_no', 'customer_id', 'customer_po_number']);
    }

    // ── Stock views ─────────────────────────────────────────────────

    private function processedProductIds(): Collection
    {
        $cat = ProductCategory::where('code', 'processed')->value('id');
        return Product::where('category_id', $cat)->pluck('id');
    }

    /**
     * Job fabric in our warehouses by stage: rows of
     * [location_id, location, product_id, product, lot_no, status, grade, qty]
     */
    public function stock(JobProduction $p, array $statuses): Collection
    {
        $lots = $p->lotNumbers();
        if (!$lots) return collect();
        return LocationStockLedger::query()
            ->join('locations as l', 'l.id', '=', 'location_stock_ledger.location_id')
            ->join('products as pr', 'pr.id', '=', 'location_stock_ledger.product_id')
            ->whereNull('l.vendor_id')
            ->whereIn('location_stock_ledger.lot_no', $lots)
            ->whereIn('location_stock_ledger.status', $statuses)
            ->whereIn('location_stock_ledger.product_id', $this->processedProductIds())
            ->groupBy('location_stock_ledger.location_id', 'l.name', 'location_stock_ledger.product_id', 'pr.name',
                'location_stock_ledger.lot_no', 'location_stock_ledger.status', 'location_stock_ledger.grade')
            ->selectRaw('location_stock_ledger.location_id, l.name AS location, location_stock_ledger.product_id, pr.name AS product,
                location_stock_ledger.lot_no, location_stock_ledger.status, location_stock_ledger.grade, SUM(location_stock_ledger.quantity) AS qty')
            ->havingRaw('SUM(location_stock_ledger.quantity) > 0.0005')
            ->orderBy('pr.name')->orderBy('location_stock_ledger.lot_no')->get()
            ->map(fn($r) => ['location_id' => (int) $r->location_id, 'location' => $r->location, 'product_id' => (int) $r->product_id,
                'product' => $r->product, 'lot_no' => $r->lot_no, 'status' => $r->status, 'grade' => $r->grade, 'qty' => round((float) $r->qty, 3)]);
    }

    /** Unopened fabric (fresh, all grades together) per warehouse / product / lot. */
    public function unopened(JobProduction $p): Collection
    {
        return $this->stock($p, ['fresh'])
            ->groupBy(fn($r) => "{$r['location_id']}|{$r['product_id']}|{$r['lot_no']}")
            ->map(fn($g) => array_merge($g->first(), ['grade' => null, 'qty' => round($g->sum('qty'), 3)]))->values();
    }

    /** Opened fabric waiting for QC, per warehouse / product / lot / quality. */
    public function opened(JobProduction $p): Collection
    {
        return $this->stock($p, ['opened']);
    }

    /**
     * Stage summary per product / lot: unopened, opened (awaiting QC), in remedy, reprocess hold,
     * QC passed A / B / C, and reprocess fabric at the mill.
     */
    public function summary(JobProduction $p): array
    {
        $rows = [];
        foreach ($this->stock($p, array_keys(JobProduction::STAGES)) as $r) {
            $k = "{$r['product_id']}|{$r['lot_no']}";
            $rows[$k] ??= $this->blankRow($r['product'], $r['lot_no']);
            $col = $r['status'] === 'qc_passed' ? 'qc_' . ($r['grade'] ?: 'A') : $r['status'];
            $rows[$k][$col] += $r['qty'];
        }
        // Reprocess fabric at the mill (gate passes out, in process, on the way back)
        $lots = $p->lotNumbers();
        if ($lots) {
            $atMill = LocationStockLedger::whereIn('lot_no', $lots)->whereIn('status', ['in_process', 'in_transit'])
                ->whereIn('product_id', $this->processedProductIds())
                ->groupBy('product_id', 'lot_no')->selectRaw('product_id, lot_no, SUM(quantity) AS qty')
                ->havingRaw('SUM(quantity) > 0.0005')->get();
            foreach ($atMill as $r) {
                $k = "{$r->product_id}|{$r->lot_no}";
                $rows[$k] ??= $this->blankRow(Product::find($r->product_id)->name ?? '', $r->lot_no);
                $rows[$k]['at_mill'] += round((float) $r->qty, 3);
            }
        }
        return array_values($rows);
    }

    private function blankRow(string $product, ?string $lot): array
    {
        return ['product' => $product, 'lot_no' => $lot, 'fresh' => 0, 'opened' => 0, 'remedy' => 0, 'reprocess' => 0,
            'qc_A' => 0, 'qc_B' => 0, 'qc_C' => 0, 'at_mill' => 0, 'cut' => 0, 'leftover' => 0, 'remnant' => 0, 'wastage' => 0, 'packed' => 0];
    }

    /** QC-passed fabric ready for cutting, per warehouse / product / lot / grade. */
    public function cuttable(JobProduction $p): Collection
    {
        return $this->stock($p, ['qc_passed']);
    }

    /**
     * Cutting program lines of the job with progress: planned, cut so far (units / yards), remaining,
     * and the most that may still be cut (+ allowance). Keyed by line id.
     */
    public function programProgress(JobProduction $p): Collection
    {
        $lines = $p->programLines()->get();
        $done = ProductionCutting::whereIn('cutting_program_line_id', $lines->pluck('id'))
            ->groupBy('cutting_program_line_id')->selectRaw('cutting_program_line_id, SUM(units) AS units, SUM(cut_yards) AS yards')
            ->get()->keyBy('cutting_program_line_id');
        return $lines->mapWithKeys(function ($l) use ($done) {
            $cutYd = round((float) ($done[$l->id]->yards ?? 0), 3);
            [, $maxYd] = $l->yards_range;
            return [$l->id => [
                'line' => $l,
                'cut_units' => round((float) ($done[$l->id]->units ?? 0), 3),
                'cut_yards' => $cutYd,
                'remaining_yards' => round(max(0, $l->total_yards - $cutYd), 3),
                'max_more_yards' => round(max(0, $maxYd - $cutYd), 3),
                'pct' => $l->total_yards > 0 ? round($cutYd / $l->total_yards * 100, 1) : null,
            ]];
        });
    }

    // ── Kanta ───────────────────────────────────────────────────────

    /** $data: kanta_date, location_id, product_id, lot_no, quality (A|B|C), packs, rolls, meters, remarks */
    public function kanta(JobProduction $p, array $data, int $userId): ProductionKanta
    {
        return DB::transaction(function () use ($p, $data, $userId) {
            $p = $this->lockOpen($p);
            $quality = strtoupper((string) ($data['quality'] ?? ''));
            if (!in_array($quality, ProductionKanta::QUALITIES, true)) throw new \Exception('Choose the quality of the packs opened (A, B or C).');
            $meters = round((float) ($data['meters'] ?? 0), 3);
            if ($meters <= 0) throw new \Exception('Enter the meters measured on the kanta.');
            [$loc, $product, $lot] = $this->checkFabric($p, $data);

            // Take from unopened stock of this lot (all grades), the opened quality's grade first
            $buckets = LocationStockLedger::where('location_id', $loc->id)->where('product_id', $product->id)->where('lot_no', $lot)
                ->where('status', 'fresh')->groupBy('grade')->selectRaw('grade, SUM(quantity) AS qty, SUM(amount) AS amt')
                ->havingRaw('SUM(quantity) > 0.0005')->get()
                ->sortBy(fn($b) => $b->grade === $quality ? 0 : ($b->grade === null ? 1 : 2))->values();
            $have = (float) $buckets->sum('qty');
            if ($meters > $have + 0.001) {
                throw new \Exception("Only {$this->fmt($have)} m of {$product->name} lot {$lot} is unopened at {$loc->name}; the kanta shows {$this->fmt($meters)} m.");
            }

            $kanta = ProductionKanta::create([
                'job_production_id' => $p->id,
                'kanta_no' => $this->numbers->next('production_kanta', 'production_kantas', 'kanta_no', 'KNT'),
                'kanta_date' => $data['kanta_date'] ?? now()->toDateString(),
                'location_id' => $loc->id, 'product_id' => $product->id, 'lot_no' => $lot, 'quality' => $quality,
                'packs' => ($data['packs'] ?? '') === '' ? null : max(0, (int) $data['packs']),
                'rolls' => ($data['rolls'] ?? '') === '' ? null : max(0, (int) $data['rolls']),
                'meters' => $meters, 'remarks' => trim((string) ($data['remarks'] ?? '')) ?: null, 'created_by' => $userId,
            ]);

            $left = $meters; $amount = 0.0;
            foreach ($buckets as $b) {
                if ($left <= 0.0005) break;
                $take = round(min($left, (float) $b->qty), 3);
                $val = round($take * ((float) $b->qty > 0 ? (float) $b->amt / (float) $b->qty : 0), 2);
                $this->post($kanta->kanta_no, $kanta->kanta_date, $loc->id, $product->id, $lot, $b->grade, 'fresh', -$take, -$val, 'ProductionKanta', $kanta->id, "Kanta {$quality} — {$p->production_no}");
                $amount += $val; $left -= $take;
            }
            $this->post($kanta->kanta_no, $kanta->kanta_date, $loc->id, $product->id, $lot, $quality, 'opened', $meters, round($amount, 2), 'ProductionKanta', $kanta->id, "Opened {$quality} — {$p->production_no}");
            $kanta->update(['amount' => round($amount, 2)]);
            return $kanta;
        });
    }

    public function deleteKanta(ProductionKanta $kanta): void
    {
        DB::transaction(function () use ($kanta) {
            $this->lockOpen($kanta->production);
            $left = LocationStockLedger::balance($kanta->location_id, $kanta->product_id, 'opened', $kanta->lot_no, $kanta->quality);
            if ($left + 0.001 < $kanta->meters) {
                throw new \Exception("Cannot delete {$kanta->kanta_no} — part of the opened {$kanta->quality} fabric has already been through QC. Delete that QC first.");
            }
            LocationStockLedger::where('reference_type', 'ProductionKanta')->where('reference_id', $kanta->id)->delete();
            $kanta->delete();
        });
    }

    // ── QC ──────────────────────────────────────────────────────────

    /**
     * $data: qc_date, location_id, product_id, lot_no, quality, qty_checked, rolls, width_inch, gsm, gross_kg,
     *        pass_a, pass_b, pass_c, reprocess_qty, remedy_qty, remedy_type_id, defects[], remarks
     */
    public function qc(JobProduction $p, array $data, int $userId): ProductionQc
    {
        return DB::transaction(function () use ($p, $data, $userId) {
            $p = $this->lockOpen($p);
            [$loc, $product, $lot] = $this->checkFabric($p, $data);
            $quality = strtoupper((string) ($data['quality'] ?? ''));
            if (!in_array($quality, ProductionKanta::QUALITIES, true)) throw new \Exception('Choose the opened fabric to check.');

            $q = fn($k) => max(0, round((float) ($data[$k] ?? 0), 3));
            $checked = $q('qty_checked');
            $out = ['pass_a' => $q('pass_a'), 'pass_b' => $q('pass_b'), 'pass_c' => $q('pass_c'), 'reprocess_qty' => $q('reprocess_qty'), 'remedy_qty' => $q('remedy_qty')];
            if ($checked <= 0) throw new \Exception('Enter the meters checked.');
            $have = LocationStockLedger::balance($loc->id, $product->id, 'opened', $lot, $quality);
            if ($checked > $have + 0.001) throw new \Exception("Only {$this->fmt($have)} m of opened {$quality} {$product->name} lot {$lot} is waiting for QC.");
            $sum = array_sum($out);
            if (abs($sum - $checked) > 0.001) {
                throw new \Exception("Passed A + B + C + reprocess + remedy = {$this->fmt($sum)} m, but {$this->fmt($checked)} m was checked. They must match.");
            }
            $remedyType = null;
            if ($out['remedy_qty'] > 0) {
                $remedyType = ProductionMaster::ofType('remedy_type')->active()->find($data['remedy_type_id'] ?? 0);
                if (!$remedyType) throw new \Exception('Choose the remedy (washing, touching, polishing …) for the fabric sent to remedy.');
            }
            $defectIds = array_values(array_map('intval', array_intersect(
                array_map('strval', (array) ($data['defects'] ?? [])),
                array_map('strval', array_keys(ProductionMaster::options('defect'))))));

            $rate = LocationStockLedger::lotRate($loc->id, $product->id, $lot, $product->weightedAverageCost($loc->id), 'opened', $quality);
            $num = fn($k, $dp = 2) => ($data[$k] ?? '') === '' ? null : max(0, round((float) $data[$k], $dp));
            $qc = ProductionQc::create([
                'job_production_id' => $p->id,
                'qc_no' => $this->numbers->next('production_qc', 'production_qcs', 'qc_no', 'PQC'),
                'qc_date' => $data['qc_date'] ?? now()->toDateString(),
                'location_id' => $loc->id, 'product_id' => $product->id, 'lot_no' => $lot, 'quality' => $quality, 'qty_checked' => $checked,
                'rolls' => ($data['rolls'] ?? '') === '' ? null : max(0, (int) $data['rolls']),
                'width_inch' => $num('width_inch'), 'gsm' => $num('gsm'), 'gross_kg' => $num('gross_kg', 3),
                'remedy_type_id' => $remedyType?->id, 'defects' => $defectIds ?: null, 'rate' => round($rate, 4),
                'remarks' => trim((string) ($data['remarks'] ?? '')) ?: null, 'created_by' => $userId,
            ] + $out);

            $val = fn($m) => round($m * $rate, 2);
            $doc = $qc->qc_no; $date = $qc->qc_date;
            $this->post($doc, $date, $loc->id, $product->id, $lot, $quality, 'opened', -$checked, -$val($checked), 'ProductionQc', $qc->id, "QC — {$p->production_no}");
            foreach (['A' => 'pass_a', 'B' => 'pass_b', 'C' => 'pass_c'] as $g => $k) {
                if ($out[$k] > 0) $this->post($doc, $date, $loc->id, $product->id, $lot, $g, 'qc_passed', $out[$k], $val($out[$k]), 'ProductionQc', $qc->id, "QC passed {$g} — {$p->production_no}");
            }
            if ($out['reprocess_qty'] > 0) {
                $this->post($doc, $date, $loc->id, $product->id, $lot, $quality, 'reprocess', $out['reprocess_qty'], $val($out['reprocess_qty']), 'ProductionQc', $qc->id,
                    "QC → reprocess at mill — {$p->production_no}" . ($qc->defect_names ? " ({$qc->defect_names})" : ''));
            }
            if ($out['remedy_qty'] > 0) {
                $this->post($doc, $date, $loc->id, $product->id, $lot, $quality, 'remedy', $out['remedy_qty'], $val($out['remedy_qty']), 'ProductionQc', $qc->id, "QC → {$remedyType->name} — {$p->production_no}");
                $remedy = ProductionRemedy::create([
                    'job_production_id' => $p->id, 'production_qc_id' => $qc->id,
                    'remedy_no' => $this->numbers->next('production_remedy', 'production_remedies', 'remedy_no', 'RMD'),
                    'remedy_type_id' => $remedyType->id, 'location_id' => $loc->id, 'product_id' => $product->id, 'lot_no' => $lot,
                    'quality' => $quality, 'quantity' => $out['remedy_qty'], 'status' => 'On hold', 'created_by' => $userId,
                ]);
                ProductionRemedyLog::create(['production_remedy_id' => $remedy->id, 'from_status' => null, 'to_status' => 'On hold',
                    'remarks' => "From {$qc->qc_no}", 'changed_by' => $userId]);
            }
            return $qc;
        });
    }

    public function deleteQc(ProductionQc $qc): void
    {
        DB::transaction(function () use ($qc) {
            $this->lockOpen($qc->production);
            $f = fn($status, $grade) => LocationStockLedger::balance($qc->location_id, $qc->product_id, $status, $qc->lot_no, $grade);
            foreach (['A' => 'pass_a', 'B' => 'pass_b', 'C' => 'pass_c'] as $g => $k) {
                if ($qc->$k > 0 && $f('qc_passed', $g) + 0.001 < $qc->$k) throw new \Exception("Cannot delete {$qc->qc_no} — the passed {$g} fabric has already moved on.");
            }
            if ($qc->reprocess_qty > 0 && $f('reprocess', $qc->quality) + 0.001 < $qc->reprocess_qty) {
                throw new \Exception("Cannot delete {$qc->qc_no} — its reprocess fabric is already on a reprocess order.");
            }
            if ($qc->remedy && $qc->remedy->status !== 'On hold') {
                throw new \Exception("Cannot delete {$qc->qc_no} — its remedy {$qc->remedy->remedy_no} is {$qc->remedy->status}.");
            }
            LocationStockLedger::where('reference_type', 'ProductionQc')->where('reference_id', $qc->id)->delete();
            $qc->remedy?->delete();
            $qc->delete();
        });
    }

    // ── Remedy ──────────────────────────────────────────────────────

    /** On hold ⇄ In process → Done. Done puts the fabric back into the QC queue (opened). */
    public function remedyStatus(ProductionRemedy $remedy, string $to, ?string $remarks, int $userId): ProductionRemedy
    {
        return DB::transaction(function () use ($remedy, $to, $remarks, $userId) {
            $remedy = ProductionRemedy::lockForUpdate()->findOrFail($remedy->id);
            $p = $this->lockOpen($remedy->production);
            if (!array_key_exists($to, ProductionRemedy::STATUSES)) throw new \Exception('Unknown remedy status.');
            if ($remedy->isDone()) throw new \Exception("{$remedy->remedy_no} is already done.");
            if ($remedy->status === $to) throw new \Exception("{$remedy->remedy_no} is already {$to}.");
            $remarks = trim((string) $remarks) ?: null;

            $from = $remedy->status;
            $upd = ['status' => $to];
            if ($to === 'In process' && !$remedy->started_at) $upd['started_at'] = now();
            if ($to === 'Done') {
                $upd['completed_at'] = now();
                $rate = LocationStockLedger::lotRate($remedy->location_id, $remedy->product_id, $remedy->lot_no, 0, 'remedy', $remedy->quality);
                $val = round($remedy->quantity * $rate, 2);
                $name = $remedy->remedyType->name ?? 'Remedy';
                $this->post($remedy->remedy_no, now()->toDateString(), $remedy->location_id, $remedy->product_id, $remedy->lot_no, $remedy->quality,
                    'remedy', -$remedy->quantity, -$val, 'ProductionRemedy', $remedy->id, "{$name} done — {$p->production_no}");
                $this->post($remedy->remedy_no, now()->toDateString(), $remedy->location_id, $remedy->product_id, $remedy->lot_no, $remedy->quality,
                    'opened', $remedy->quantity, $val, 'ProductionRemedy', $remedy->id, "After {$name}, back to QC — {$p->production_no}");
            }
            $remedy->update($upd);
            ProductionRemedyLog::create(['production_remedy_id' => $remedy->id, 'from_status' => $from, 'to_status' => $to, 'remarks' => $remarks, 'changed_by' => $userId]);
            return $remedy;
        });
    }

    // ── Cutting ─────────────────────────────────────────────────────

    /**
     * $data: cutting_date, cutting_program_line_id, location_id, product_id, lot_no, grade, units (or cut_yards when the
     *        put-up is not a size), leftover_yards, wastage[category_id => yards], remarks.  All in yards.
     */
    public function cut(JobProduction $p, array $data, int $userId): ProductionCutting
    {
        return DB::transaction(function () use ($p, $data, $userId) {
            $p = $this->lockOpen($p);
            [$loc, $product, $lot] = $this->checkFabric($p, $data);
            $grade = strtoupper((string) ($data['grade'] ?? ''));
            if (!in_array($grade, ProductionKanta::QUALITIES, true)) throw new \Exception('Choose the QC-passed fabric to cut.');

            $line = CuttingProgramLine::lockForUpdate()->find($data['cutting_program_line_id'] ?? 0);
            if (!$line || $line->po_number !== $p->job->customer_po_number || !$line->in_latest_sheet) {
                throw new \Exception("Choose a cutting program line of PO {$p->job->customer_po_number}.");
            }
            $y = fn($k) => max(0, round((float) ($data[$k] ?? 0), 3));

            // Cut yards: units × yards per unit, or yards directly when the put-up is not a size (e.g. Sample Yardage)
            $ypu = $line->put_up_yards ?: null;
            $units = null;
            if ($ypu) {
                $units = max(0, round((float) ($data['units'] ?? 0), 3));
                $cutYd = round($units * $ypu, 3);
            } else {
                $cutYd = $y('cut_yards');
            }

            $cats = ProductionMaster::ofType('wastage')->get()->keyBy('id');
            $waste = [];
            foreach ((array) ($data['wastage'] ?? []) as $catId => $yd) {
                $yd = max(0, round((float) $yd, 3));
                if ($yd <= 0) continue;
                $cat = $cats[(int) $catId] ?? null;
                if (!$cat) throw new \Exception('Unknown wastage category.');
                $waste[] = ['cat' => $cat, 'yards' => $yd];
            }
            $leftYd = $y('leftover_yards');
            $wasteYd = round(array_sum(array_column($waste, 'yards')), 3);
            $takenYd = round($cutYd + $wasteYd + $leftYd, 3);
            if ($cutYd <= 0) throw new \Exception($ypu ? 'Enter the units (pieces) cut.' : 'Enter the yards cut.');

            // Not beyond the program line's + allowance
            $already = (float) ProductionCutting::where('cutting_program_line_id', $line->id)->sum('cut_yards');
            [, $maxYd] = $line->yards_range;
            if ($already + $cutYd > $maxYd + 0.001) {
                $allow = $line->allowance_pct ? " (incl. +{$this->fmt($line->allowance_pct)}%)" : '';
                throw new \Exception("{$line->sku} {$line->put_up_label}: program is {$this->fmt($line->total_yards)} yd{$allow}, max {$this->fmt($maxYd)} yd. "
                    . "Already cut {$this->fmt($already)} yd — this would make " . $this->fmt($already + $cutYd) . ' yd.');
            }

            // Fabric: QC-passed of this lot / grade. Every part converted to meters, the total taken is their sum.
            $parts = [['status' => 'cut', 'yards' => $cutYd, 'label' => "Cut {$line->sku} " . ($units !== null ? $this->fmt($units) . ' × ' . $line->put_up_label : $this->fmt($cutYd) . ' yd')]];
            foreach ($waste as $w) {
                $parts[] = ['status' => $w['cat']->is_waste ? 'wastage' : 'remnant', 'yards' => $w['yards'], 'label' => $w['cat']->name, 'cat' => $w['cat']];
            }
            if ($leftYd > 0) $parts[] = ['status' => 'leftover', 'yards' => $leftYd, 'label' => 'Leftover'];
            foreach ($parts as &$pt) $pt['meters'] = ProductionCutting::toMeters($pt['yards']);
            unset($pt);
            $takenM = round(array_sum(array_column($parts, 'meters')), 3);

            $have = LocationStockLedger::balance($loc->id, $product->id, 'qc_passed', $lot, $grade);
            if ($takenM > $have + 0.001) {
                throw new \Exception("Fabric taken is {$this->fmt($takenYd)} yd ({$this->fmt($takenM)} m) but only " . $this->fmt($have / ProductionCutting::METERS_PER_YARD)
                    . " yd ({$this->fmt($have)} m) of QC-passed {$grade} {$product->name} lot {$lot} is at {$loc->name}.");
            }
            $rate = LocationStockLedger::lotRate($loc->id, $product->id, $lot, $product->weightedAverageCost($loc->id), 'qc_passed', $grade);

            $cut = ProductionCutting::create([
                'job_production_id' => $p->id, 'cutting_program_line_id' => $line->id,
                'cutting_no' => $this->numbers->next('production_cutting', 'production_cuttings', 'cutting_no', 'CUT'),
                'cutting_date' => $data['cutting_date'] ?? now()->toDateString(),
                'location_id' => $loc->id, 'product_id' => $product->id, 'lot_no' => $lot, 'grade' => $grade,
                'units' => $units, 'yards_per_unit' => $ypu, 'cut_yards' => $cutYd, 'wastage_yards' => $wasteYd, 'leftover_yards' => $leftYd,
                'taken_yards' => $takenYd, 'taken_meters' => $takenM, 'rate' => round($rate, 4),
                'remarks' => trim((string) ($data['remarks'] ?? '')) ?: null, 'created_by' => $userId,
            ]);
            foreach ($waste as $w) {
                ProductionCuttingWastage::create(['production_cutting_id' => $cut->id, 'wastage_category_id' => $w['cat']->id,
                    'category_name' => $w['cat']->name, 'is_waste' => $w['cat']->is_waste, 'yards' => $w['yards']]);
            }

            $total = 0.0;
            foreach ($parts as $pt) {
                $val = round($pt['meters'] * $rate, 2); $total += $val;
                $this->post($cut->cutting_no, $cut->cutting_date, $loc->id, $product->id, $lot, $grade, $pt['status'], $pt['meters'], $val,
                    'ProductionCutting', $cut->id, "{$pt['label']} — {$p->production_no} / PO {$line->po_number}");
            }
            $this->post($cut->cutting_no, $cut->cutting_date, $loc->id, $product->id, $lot, $grade, 'qc_passed', -$takenM, -round($total, 2),
                'ProductionCutting', $cut->id, "Cutting {$line->sku} — {$p->production_no}");
            $cut->update(['amount' => round($total, 2)]);
            return $cut;
        });
    }

    public function deleteCut(ProductionCutting $cut): void
    {
        DB::transaction(function () use ($cut) {
            $this->lockOpen($cut->production);
            $rows = LocationStockLedger::where('reference_type', 'ProductionCutting')->where('reference_id', $cut->id)->where('quantity', '>', 0)
                ->groupBy('status')->selectRaw('status, SUM(quantity) AS q')->pluck('q', 'status');
            foreach ($rows as $status => $q) {
                $left = LocationStockLedger::balance($cut->location_id, $cut->product_id, $status, $cut->lot_no, $cut->grade);
                if ($left + 0.001 < (float) $q) {
                    $what = JobProduction::STAGES[$status] ?? $status;
                    throw new \Exception("Cannot delete {$cut->cutting_no} — its " . strtolower($what) . ' has already been used (packed or moved).');
                }
            }
            LocationStockLedger::where('reference_type', 'ProductionCutting')->where('reference_id', $cut->id)->delete();
            $cut->delete();
        });
    }

    // ── helpers ─────────────────────────────────────────────────────

    private function lockOpen(JobProduction $p): JobProduction
    {
        $p = JobProduction::lockForUpdate()->findOrFail($p->id);
        if (!$p->isOpen()) throw new \Exception("{$p->production_no} is closed.");
        return $p;
    }

    /** The warehouse, fabric and lot must belong to this job. */
    private function checkFabric(JobProduction $p, array $data): array
    {
        $loc = Location::find($data['location_id'] ?? 0);
        if (!$loc || $loc->vendor_id) throw new \Exception('Choose one of our warehouses.');
        $product = Product::find($data['product_id'] ?? 0);
        if (!$product || !$this->processedProductIds()->contains($product->id)) throw new \Exception('Choose the processed fabric.');
        $lot = trim((string) ($data['lot_no'] ?? ''));
        if (!in_array($lot, $p->lotNumbers(), true)) throw new \Exception("Lot {$lot} is not one of this job's processing POs.");
        return [$loc, $product, $lot];
    }

    private function post(string $doc, $date, int $locationId, int $productId, string $lot, ?string $grade, string $status,
                          float $qty, float $amount, string $refType, int $refId, string $remarks): void
    {
        LocationStockLedger::create([
            'doc_no' => $doc, 'location_id' => $locationId, 'product_id' => $productId, 'lot_no' => $lot, 'grade' => $grade,
            'status' => $status, 'quantity' => round($qty, 3), 'amount' => round($amount, 2),
            'reference_type' => $refType, 'reference_id' => $refId,
            'entry_date' => $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : $date, 'remarks' => $remarks,
        ]);
    }

    private function fmt(float $v): string { return rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.'); }
}
