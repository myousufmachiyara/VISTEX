<?php

namespace App\Services;

use App\Models\{CuttingProgramLine, JobProduction, Location, LocationStockLedger, PackingList, PackingListConsumption, PackingListRow,
    PackingListSource, Product, ProductCategory, ProductionCutting};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Packing list (= dispatch sheet) per production order, in the client's Bolting / Rolling layout, with packaging consumption.
 *   Draft     rows (carton or roll) against cutting program lines, packaging used — freely editable, no stock effect
 *   Finalize  per program line: cut stock of that line's cuttings → packed (oldest cutting first);
 *             packaging materials leave stock and their cost is added to the packed goods; one voucher moves the value
 *             between stock accounts (packaging stock → fabric stock)
 *   Back to draft  reverses all of that while the packed goods are untouched (not yet dispatched)
 *   Dispatch  a final list goes out on a sale gate pass taking exactly its packed stock (approval → gate → delivered, COGS)
 */
class PackingListService
{
    public function __construct(
        private DocumentNumberService $numbers,
        private VoucherService $vouchers,
        private AccountMappingService $mapping,
    ) {}

    private const YD = 0.9144;
    private function m(float $yards): float { return round($yards * self::YD, 3); }

    /** Per program line: yards cut, yards packed on finalized lists, yards still to pack. Keyed by line id. */
    public function packable(JobProduction $p, ?int $excludeListId = null): Collection
    {
        $lines = $p->programLines()->get();
        $cut = ProductionCutting::whereIn('cutting_program_line_id', $lines->pluck('id'))->groupBy('cutting_program_line_id')
            ->selectRaw('cutting_program_line_id, SUM(cut_yards) AS y')->pluck('y', 'cutting_program_line_id');
        $packed = PackingListRow::join('packing_lists as pl', 'pl.id', '=', 'packing_list_rows.packing_list_id')
            ->where('pl.status', PackingList::FINAL)->when($excludeListId, fn($q) => $q->where('pl.id', '!=', $excludeListId))
            ->whereIn('packing_list_rows.cutting_program_line_id', $lines->pluck('id'))
            ->groupBy('packing_list_rows.cutting_program_line_id')->selectRaw('packing_list_rows.cutting_program_line_id, SUM(packing_list_rows.yards) AS y')
            ->pluck('y', 'cutting_program_line_id');
        return $lines->mapWithKeys(fn($l) => [$l->id => [
            'line' => $l,
            'cut_yards' => round((float) ($cut[$l->id] ?? 0), 3),
            'packed_yards' => round((float) ($packed[$l->id] ?? 0), 3),
            'to_pack_yards' => round(max(0, (float) ($cut[$l->id] ?? 0) - (float) ($packed[$l->id] ?? 0)), 3),
        ]]);
    }

    public function packagingProducts(): Collection
    {
        $cat = ProductCategory::where('code', 'packaging')->value('id');
        return Product::where('category_id', $cat)->where('is_active', true)->with('measurementUnit')->orderBy('name')->get();
    }

    // ── Draft ───────────────────────────────────────────────────────

    /**
     * $data: packing_date, layout, location_id, ship_to, collection, remarks
     * $rows: [['cutting_program_line_id','package_no','pallet_no','yards_per_bolt','bolts','yards','is_tp'], ...]
     * $consumptions: [['product_id','quantity'], ...]
     */
    public function save(JobProduction $p, ?PackingList $pl, array $data, array $rows, array $consumptions, int $userId): PackingList
    {
        return DB::transaction(function () use ($p, $pl, $data, $rows, $consumptions, $userId) {
            $p = JobProduction::lockForUpdate()->findOrFail($p->id);
            if (!$p->isOpen()) throw new \Exception("{$p->production_no} is closed.");
            if ($pl) {
                $pl = PackingList::lockForUpdate()->findOrFail($pl->id);
                if (!$pl->isDraft()) throw new \Exception("{$pl->packing_no} is final — put it back to draft to change it.");
            }
            $layout = $pl->layout ?? ($data['layout'] ?? '');
            if (!array_key_exists($layout, PackingList::LAYOUTS)) throw new \Exception('Choose Bolting or Rolling.');
            $loc = Location::find($data['location_id'] ?? 0);
            if (!$loc || $loc->vendor_id) throw new \Exception('Choose the warehouse the goods are packed at.');

            [$clean, $totals] = $this->cleanRows($p, $layout, $rows);
            $cons = $this->cleanConsumptions($consumptions);

            $header = [
                'packing_date' => $data['packing_date'] ?? now()->toDateString(), 'location_id' => $loc->id,
                'ship_to' => trim((string) ($data['ship_to'] ?? '')) ?: null, 'collection' => trim((string) ($data['collection'] ?? '')) ?: null,
                'remarks' => trim((string) ($data['remarks'] ?? '')) ?: null,
            ] + $totals;
            if ($pl) {
                $pl->update($header);
                $pl->rows()->delete();
                $pl->consumptions()->delete();
            } else {
                $pl = PackingList::create($header + [
                    'job_production_id' => $p->id, 'layout' => $layout, 'status' => PackingList::DRAFT, 'created_by' => $userId,
                    'packing_no' => $this->numbers->next('packing_list', 'packing_lists', 'packing_no', 'PL'),
                ]);
            }
            foreach ($clean as $i => $r) PackingListRow::create($r + ['packing_list_id' => $pl->id, 'sort' => $i]);
            foreach ($cons as $c) PackingListConsumption::create($c + ['packing_list_id' => $pl->id]);
            return $pl->fresh(['rows', 'consumptions']);
        });
    }

    private function cleanRows(JobProduction $p, string $layout, array $rows): array
    {
        $lines = $p->programLines()->get()->keyBy('id');
        $out = []; $seen = [];
        foreach ($rows as $r) {
            if (!array_filter($r, fn($v) => $v !== null && $v !== '' && $v !== '0')) continue;
            $line = $lines[(int) ($r['cutting_program_line_id'] ?? 0)] ?? null;
            $no = (int) ($r['package_no'] ?? 0);
            $what = ($layout === 'bolting' ? 'Carton' : 'Roll') . " #{$no}";
            if (!$line) throw new \Exception("{$what}: choose the SKU (cutting program line) of PO {$p->job->customer_po_number}.");
            if ($no <= 0) throw new \Exception(($layout === 'bolting' ? 'Carton' : 'Roll') . ' numbers must be 1 or more.');
            if (isset($seen[$no])) throw new \Exception("{$what} appears twice.");
            $seen[$no] = true;
            $isTp = !empty($r['is_tp']) && $r['is_tp'] !== '0';
            if ($isTp && strtoupper((string) $line->tp_allowed) === 'N') throw new \Exception("{$what}: T/P (joined bolts) is not allowed for {$line->sku}.");

            if ($layout === 'bolting') {
                $per = round((float) ($r['yards_per_bolt'] ?? 0), 3);
                $bolts = round((float) ($r['bolts'] ?? 0), 3);
                if ($per <= 0 || $bolts <= 0) throw new \Exception("{$what}: enter yards per bolt and the number of bolts.");
                $yards = round($per * $bolts, 3);
            } else {
                $per = null; $bolts = null;
                $yards = round((float) ($r['yards'] ?? 0), 3);
                if ($yards <= 0) throw new \Exception("{$what}: enter the yards on the roll.");
            }
            $out[] = ['cutting_program_line_id' => $line->id, 'package_no' => $no,
                'pallet_no' => ($r['pallet_no'] ?? '') === '' ? null : max(0, (int) $r['pallet_no']),
                'yards_per_bolt' => $per, 'bolts' => $bolts, 'yards' => $yards, 'is_tp' => $isTp];
        }
        if (!$out) throw new \Exception('Add at least one ' . ($layout === 'bolting' ? 'carton.' : 'roll.'));
        usort($out, fn($a, $b) => $a['package_no'] <=> $b['package_no']);
        $totals = ['total_packages' => count($out), 'total_bolts' => round(array_sum(array_map(fn($r) => (float) $r['bolts'], $out)), 3),
            'total_yards' => round(array_sum(array_column($out, 'yards')), 3)];
        return [$out, $totals];
    }

    private function cleanConsumptions(array $rows): array
    {
        $allowed = $this->packagingProducts()->pluck('id')->all();
        $out = [];
        foreach ($rows as $r) {
            $qty = round((float) ($r['quantity'] ?? 0), 4);
            if (empty($r['product_id']) && $qty <= 0) continue;
            $pid = (int) ($r['product_id'] ?? 0);
            if (!in_array($pid, $allowed, true)) throw new \Exception('Packaging used: choose a packaging material.');
            if ($qty <= 0) throw new \Exception('Packaging used: enter the quantity.');
            $out[$pid] = ['product_id' => $pid, 'quantity' => round(($out[$pid]['quantity'] ?? 0) + $qty, 4)];
        }
        return array_values($out);
    }

    public function delete(PackingList $pl): void
    {
        if (!$pl->isDraft()) throw new \Exception("{$pl->packing_no} is final — put it back to draft first.");
        $pl->delete();
    }

    // ── Finalize ────────────────────────────────────────────────────

    public function finalize(PackingList $pl, int $userId): PackingList
    {
        return DB::transaction(function () use ($pl, $userId) {
            $pl = PackingList::with('rows.programLine', 'consumptions.product', 'production.job')->lockForUpdate()->findOrFail($pl->id);
            if (!$pl->isDraft()) throw new \Exception("{$pl->packing_no} is already final.");
            $p = $pl->production;
            if (!$p->isOpen()) throw new \Exception("{$p->production_no} is closed.");
            $locId = (int) $pl->location_id;
            $packable = $this->packable($p, $pl->id);
            $doc = $pl->packing_no; $date = $pl->packing_date->format('Y-m-d');

            // 1. Cut pieces → packed, per program line, from that line's cuttings (oldest first)
            $packedRows = [];
            foreach ($pl->rows->groupBy('cutting_program_line_id') as $lineId => $rows) {
                $line = $rows->first()->programLine;
                $yards = round($rows->sum('yards'), 3);
                $left = $packable[$lineId]['to_pack_yards'] ?? 0;
                if ($yards > $left + 0.001) {
                    throw new \Exception("{$line->sku} {$line->put_up_label}: packing " . $this->fmt($yards) . ' yd but only ' . $this->fmt($left)
                        . ' yd is cut and not yet packed. Cut more first.');
                }
                $need = $this->m($yards);
                foreach ($this->sourceBuckets($line, $locId, $pl->id) as $b) {
                    if ($need <= 0.0005) break;
                    $take = round(min($need, $b['free']), 3);
                    if ($take <= 0) continue;
                    $rate = LocationStockLedger::lotRate($locId, $b['product_id'], $b['lot_no'], 0, 'cut', $b['grade']);
                    $amt = round($take * $rate, 2);
                    PackingListSource::create(['packing_list_id' => $pl->id, 'cutting_program_line_id' => $lineId, 'product_id' => $b['product_id'],
                        'lot_no' => $b['lot_no'], 'grade' => $b['grade'], 'meters' => $take, 'amount' => $amt]);
                    $this->post($doc, $date, $locId, $b['product_id'], $b['lot_no'], $b['grade'], 'cut', -$take, -$amt, $pl->id, "Packed {$line->sku} — {$p->production_no}");
                    $packedRows[] = ['product_id' => $b['product_id'], 'lot_no' => $b['lot_no'], 'grade' => $b['grade'], 'meters' => $take, 'amount' => $amt, 'sku' => $line->sku];
                    $need = round($need - $take, 3);
                }
                if ($need > 0.001) {
                    $loc = Location::find($locId)->name ?? 'this warehouse';
                    throw new \Exception("{$line->sku}: the cut pieces are not all at {$loc} — " . $this->fmt($need) . ' m short there.');
                }
            }

            // 2. Packaging materials leave stock (oldest lot first)
            $packAmt = 0.0;
            foreach ($pl->consumptions as $c) {
                $mat = $c->product;
                $have = LocationStockLedger::balance($locId, $mat->id);
                if ($c->quantity > $have + 0.0001) {
                    throw new \Exception("Not enough {$mat->name} at " . (Location::find($locId)->name ?? '') . ': using ' . $this->fmt($c->quantity) . ', in stock ' . $this->fmt($have) . '.');
                }
                $avg = $mat->weightedAverageCost($locId); $amt = 0.0;
                foreach (LocationStockLedger::allocate($locId, $mat->id, (float) $c->quantity) as $part) {
                    $a = round($part['quantity'] * LocationStockLedger::lotRate($locId, $mat->id, $part['lot_no'], $avg), 2);
                    $this->post($doc, $date, $locId, $mat->id, $part['lot_no'], null, 'fresh', -$part['quantity'], -$a, $pl->id, "Packaging for {$pl->packing_no}");
                    $amt += $a;
                }
                $c->update(['amount' => round($amt, 2)]);
                $packAmt += $amt;
            }

            // 3. Packed goods: cut value + their share of the packaging cost (by meters)
            $totalM = array_sum(array_column($packedRows, 'meters')); $spread = 0.0;
            foreach ($packedRows as $i => $r) {
                $share = $i === array_key_last($packedRows) ? round($packAmt - $spread, 2) : round($totalM > 0 ? $packAmt * $r['meters'] / $totalM : 0, 2);
                $spread += $share;
                $this->post($doc, $date, $locId, $r['product_id'], $r['lot_no'], $r['grade'], 'packed', $r['meters'], round($r['amount'] + $share, 2), $pl->id,
                    "Packed {$r['sku']} — {$pl->packing_no} PO {$p->job->customer_po_number}");
            }

            $pl->update(['status' => PackingList::FINAL, 'packaging_amount' => round($packAmt, 2), 'finalized_at' => now(), 'finalized_by' => $userId]);
            $this->postVoucher($pl, $userId);
            return $pl->fresh();
        });
    }

    /** Cut stock of a program line's cuttings at a warehouse, per product / lot / grade, minus what finalized lists already took. */
    private function sourceBuckets(CuttingProgramLine $line, int $locId, int $excludeListId): array
    {
        $cut = ProductionCutting::where('cutting_program_line_id', $line->id)->where('location_id', $locId)
            ->groupBy('product_id', 'lot_no', 'grade')->selectRaw('product_id, lot_no, grade, SUM(cut_yards) AS y, MIN(id) AS first_id')
            ->orderBy('first_id')->get();
        $out = [];
        foreach ($cut as $c) {
            $used = (float) PackingListSource::join('packing_lists as pl', 'pl.id', '=', 'packing_list_sources.packing_list_id')
                ->where('pl.status', PackingList::FINAL)->where('pl.id', '!=', $excludeListId)
                ->where('packing_list_sources.cutting_program_line_id', $line->id)->where('packing_list_sources.product_id', $c->product_id)
                ->where('packing_list_sources.lot_no', $c->lot_no)->where('packing_list_sources.grade', $c->grade)->sum('packing_list_sources.meters');
            $free = min($this->m((float) $c->y) - $used, LocationStockLedger::balance($locId, $c->product_id, 'cut', $c->lot_no, $c->grade));
            if ($free > 0.0005) $out[] = ['product_id' => (int) $c->product_id, 'lot_no' => $c->lot_no, 'grade' => $c->grade, 'free' => round($free, 3)];
        }
        return $out;
    }

    // ── Back to draft ───────────────────────────────────────────────

    public function reopen(PackingList $pl): PackingList
    {
        return DB::transaction(function () use ($pl) {
            $pl = PackingList::with('sources')->lockForUpdate()->findOrFail($pl->id);
            if ($pl->isDraft()) throw new \Exception("{$pl->packing_no} is already a draft.");
            if ($m = $pl->activeDispatch()) throw new \Exception("{$pl->packing_no} is on dispatch gate pass {$m->movement_no} — reject that gate pass first.");
            $packed = LocationStockLedger::where('reference_type', 'PackingList')->where('reference_id', $pl->id)->where('status', 'packed')
                ->groupBy('product_id', 'lot_no', 'grade')->selectRaw('product_id, lot_no, grade, SUM(quantity) AS q')->get();
            foreach ($packed as $r) {
                $left = LocationStockLedger::balance($pl->location_id, $r->product_id, 'packed', $r->lot_no, $r->grade);
                if ($left + 0.001 < (float) $r->q) throw new \Exception("Cannot change {$pl->packing_no} — its goods have already been dispatched.");
            }
            LocationStockLedger::where('reference_type', 'PackingList')->where('reference_id', $pl->id)->delete();
            $this->vouchers->deleteByReference('PackingList', $pl->id);
            $pl->sources()->delete();
            $pl->consumptions()->update(['amount' => 0]);
            $pl->update(['status' => PackingList::DRAFT, 'packaging_amount' => 0, 'finalized_at' => null, 'finalized_by' => null]);
            return $pl->fresh();
        });
    }

    /** Final list → sale gate pass for exactly its packed goods (per program line, lot and grade). */
    public function dispatch(PackingList $pl, array $data, int $userId): \App\Models\StockMovement
    {
        return DB::transaction(function () use ($pl, $data, $userId) {
            $pl = PackingList::with('sources', 'production.job')->lockForUpdate()->findOrFail($pl->id);
            if ($pl->isDraft()) throw new \Exception("Finalize {$pl->packing_no} before dispatching it.");
            if ($m = $pl->activeDispatch()) throw new \Exception("{$pl->packing_no} is already on gate pass {$m->movement_no}.");
            $job = $pl->production->job;
            if (in_array($job->status, ['Cancelled', 'Rejected'], true)) throw new \Exception("{$job->job_no} is {$job->status} — it cannot be dispatched.");
            $items = $pl->sources->groupBy(fn($s) => "{$s->cutting_program_line_id}|{$s->product_id}|{$s->lot_no}|{$s->grade}")
                ->map(fn($g) => ['product_id' => $g->first()->product_id, 'quantity' => round($g->sum('meters'), 3), 'source_lot_no' => $g->first()->lot_no,
                    'source_status' => 'packed', 'source_grade' => $g->first()->grade, 'cutting_program_line_id' => $g->first()->cutting_program_line_id])
                ->values()->all();
            if (empty($items)) throw new \Exception("{$pl->packing_no} has no packed goods.");
            return app(StockMovementService::class)->create([
                'movement_type' => \App\Models\StockMovement::SALE, 'from_location_id' => $pl->location_id, 'job_id' => $job->id,
                'customer_id' => $job->customer_id, 'packing_list_id' => $pl->id, 'movement_date' => $data['dispatch_date'] ?? now()->toDateString(),
                'remarks' => trim("Dispatch {$pl->packing_no} ({$job->job_no}, PO {$job->customer_po_number}) " . ($data['remarks'] ?? '')),
            ], $items, $userId);
        });
    }

    // ── helpers ─────────────────────────────────────────────────────

    private function post(string $doc, string $date, int $locId, int $productId, ?string $lot, ?string $grade, string $status, float $qty, float $amount, int $plId, string $remarks): void
    {
        LocationStockLedger::create(['doc_no' => $doc, 'location_id' => $locId, 'product_id' => $productId, 'lot_no' => $lot, 'grade' => $grade,
            'status' => $status, 'quantity' => round($qty, 3), 'amount' => round($amount, 2), 'reference_type' => 'PackingList', 'reference_id' => $plId,
            'entry_date' => $date, 'remarks' => $remarks]);
    }

    /** Packaging value moves into the fabric stock account. */
    private function postVoucher(PackingList $pl, int $userId): void
    {
        $net = [];
        $rows = LocationStockLedger::where('reference_type', 'PackingList')->where('reference_id', $pl->id)->with('product.category')->get();
        foreach ($rows as $r) {
            $acc = $r->product->category->stock_account_id ?? $this->mapping->accountId('stock_in_hand');
            if ($acc) $net[$acc] = ($net[$acc] ?? 0) + (float) $r->amount;
        }
        $lines = [];
        foreach ($net as $acc => $amt) {
            if ($amt > 0.004) $lines[] = ['account_id' => $acc, 'debit' => round($amt, 2), 'credit' => 0];
            if ($amt < -0.004) $lines[] = ['account_id' => $acc, 'debit' => 0, 'credit' => round(-$amt, 2)];
        }
        if (count($lines) >= 2) {
            $this->vouchers->post('system', $pl->packing_date->format('Y-m-d'), $lines, "Packing list {$pl->packing_no}", 'PackingList', $pl->id, $userId);
        }
    }

    private function fmt(float $v): string { return rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.'); }
}
