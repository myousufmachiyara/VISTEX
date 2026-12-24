<?php

namespace App\Http\Controllers;

use App\Models\{JobProduction, ProductionCutting, ProductionKanta, ProductionMaster, ProductionQc, ProductionRemedy};
use App\Services\JobProductionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;

/** Production order per customer job: kanta, QC, remedy (part 1). */
class JobProductionController extends Controller
{
    public function __construct(private JobProductionService $service) {}

    public function index(Request $request)
    {
        $orders = JobProduction::with('job.customer')
            ->when($request->status, fn($q, $s) => $q->where('status', $s))
            ->when($request->q, fn($q, $t) => $q->where(fn($w) => $w->where('production_no', 'like', "%{$t}%")
                ->orWhereHas('job', fn($j) => $j->where('job_no', 'like', "%{$t}%")->orWhere('customer_po_number', 'like', "%{$t}%"))))
            ->orderByDesc('id')->paginate(25)->withQueryString();
        $summaries = $orders->getCollection()->mapWithKeys(fn($o) => [$o->id => collect($this->service->summary($o))]);
        return view('job_production.index', compact('orders', 'summaries'));
    }

    /** Every open production order with its progress: ordered / packed / dispatched pieces, fabric stages, delivery date. */
    public function ongoing(Request $request)
    {
        $orders = JobProduction::with('job.customer', 'job.items.product')->where('status', JobProduction::OPEN)
            ->when($request->q, fn($q, $t) => $q->where(fn($w) => $w->where('production_no', 'like', "%{$t}%")
                ->orWhereHas('job', fn($j) => $j->where('job_no', 'like', "%{$t}%")->orWhere('customer_po_number', 'like', "%{$t}%")
                    ->orWhereHas('customer', fn($c) => $c->where('name', 'like', "%{$t}%")))))
            ->get();
        $rows = $orders->map(function ($o) {
            $items = $o->job?->items ?? collect();
            $ordered = $items->sum(fn($i) => (float) ($i->pieces ?? 0));
            $packed = $items->sum(fn($i) => \App\Services\ProductionService::packedFor($i->id));
            $sent = $items->isEmpty() ? 0 : (float) \App\Models\StockMovementItem::whereIn('job_item_id', $items->pluck('id'))
                ->whereHas('stockMovement', fn($q) => $q->where('status', 'Received'))->sum(DB::raw('quantity - returned_qty'));
            $s = collect($this->service->summary($o));
            $due = $o->job?->expected_date;
            $expenses = Schema::hasTable('production_expenses') ? (float) DB::table('production_expenses')->where('job_production_id', $o->id)->whereNull('deleted_at')->sum('amount') : 0;
            return (object) ['o' => $o, 'ordered_m' => (float) $items->sum('quantity'), 'ordered' => $ordered, 'packed' => $packed, 'sent' => $sent,
                'fabric' => $s->sum('fresh') + $s->sum('opened'), 'qc' => $s->sum('qc_A') + $s->sum('qc_B') + $s->sum('qc_C'),
                'remedy' => $s->sum('remedy') + $s->sum('reprocess') + $s->sum('at_mill'), 'expenses' => $expenses,
                'days' => $o->start_date ? (int) $o->start_date->diffInDays(now()) : null,
                'due' => $due, 'left' => $due ? (int) now()->startOfDay()->diffInDays($due->copy()->startOfDay(), false) : null,
                'pct' => $ordered > 0 ? min(100, round($packed / $ordered * 100)) : null];
        })->sortBy(fn($r) => $r->due ? $r->due->timestamp : PHP_INT_MAX)->values();
        return view('job_production.ongoing', compact('rows'));
    }

    public function create(Request $request)
    {
        return view('job_production.create', ['jobs' => $this->service->jobsWithoutProduction(), 'preselect' => $request->integer('job_id') ?: null]);
    }

    public function store(Request $request)
    {
        $request->validate(['job_id' => 'required|exists:job_orders,id', 'start_date' => 'required|date', 'remarks' => 'nullable|string|max:1000']);
        try {
            $p = $this->service->create((int) $request->job_id, $request->only('start_date', 'remarks'), auth()->id());
            return redirect()->route('job_production.show', $p->id)->with('success', "Production order {$p->production_no} started for {$p->job->job_no}.");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function show($id)
    {
        $p = JobProduction::with('job.customer', 'job.items', 'kantas.product', 'kantas.location', 'kantas.creator',
            'cuttings.programLine', 'cuttings.product', 'cuttings.wastages', 'cuttings.creator', 'packingLists.creator', 'packingLists.dispatches', 'packingLists.invoice',
            'qcs.product', 'qcs.location', 'qcs.remedyType', 'qcs.creator', 'remedies.remedyType', 'remedies.product', 'remedies.logs.user')->findOrFail($id);
        return view('job_production.show', [
            'p' => $p,
            'expenses' => \Illuminate\Support\Facades\Schema::hasTable('production_expenses')
                ? \App\Models\ProductionExpense::with('expenseAccount', 'payableAccount', 'staffAccount', 'vendor', 'creator')->where('job_production_id', $p->id)->orderBy('expense_date')->orderBy('id')->get()
                : collect(),
            'expenseOptions' => \App\Http\Controllers\ProductionExpenseController::canManage() ? app(\App\Http\Controllers\ProductionExpenseController::class)->formOptions() : null,
            'orders' => $p->processingOrders()->with('vendor')->get(),
            'summary' => $this->service->summary($p),
            'unopened' => $this->service->unopened($p),
            'opened' => $this->service->opened($p),
            'defects' => ProductionMaster::options('defect'),
            'remedyTypes' => ProductionMaster::options('remedy_type'),
            // Cutting program lines for this job's customer PO, with cutting progress
            'progress' => $this->service->programProgress($p),
            'cuttable' => $this->service->cuttable($p),
            'wastageCats' => ProductionMaster::ofType('wastage')->active()->get(),
            'packed' => app(\App\Services\PackingListService::class)->packable($p)->map(fn($g) => $g['packed_yards']),
        ]);
    }

    public function storeKanta(Request $request, $id)
    {
        $data = $request->validate([
            'kanta_date' => 'required|date', 'fabric' => 'required|string', 'quality' => 'required|in:A,B,C',
            'packs' => 'nullable|integer|min:0', 'rolls' => 'nullable|integer|min:0', 'meters' => 'required|numeric|gt:0',
            'remarks' => 'nullable|string|max:1000',
        ], ['fabric.required' => 'Choose the unopened fabric (lot) the packs are from.', 'meters.gt' => 'Enter the meters measured on the kanta.']);
        return $this->run(fn() => $this->service->kanta(JobProduction::findOrFail($id), $this->fabric($data), auth()->id()),
            fn($k) => "Kanta {$k->kanta_no}: {$k->quality} quality, {$k->meters} m opened.", $id, 'kanta');
    }

    public function destroyKanta($id, $kantaId)
    {
        $k = ProductionKanta::where('job_production_id', $id)->findOrFail($kantaId);
        return $this->run(function () use ($k) { $this->service->deleteKanta($k); return $k; }, fn($k) => "{$k->kanta_no} deleted.", $id, 'kanta');
    }

    public function storeQc(Request $request, $id)
    {
        $data = $request->validate([
            'qc_date' => 'required|date', 'fabric' => 'required|string', 'qty_checked' => 'required|numeric|gt:0',
            'rolls' => 'required|integer|min:1', 'width_inch' => 'required|numeric|gt:0', 'gsm' => 'nullable|numeric|min:0', 'gross_kg' => 'nullable|numeric|min:0',
            'pass_a' => 'nullable|numeric|min:0', 'pass_b' => 'nullable|numeric|min:0', 'pass_c' => 'nullable|numeric|min:0',
            'reprocess_qty' => 'nullable|numeric|min:0', 'remedy_qty' => 'nullable|numeric|min:0', 'remedy_type_id' => 'nullable|integer',
            'defects' => 'nullable|array', 'defects.*' => 'integer', 'remarks' => 'nullable|string|max:1000',
        ], ['fabric.required' => 'Choose the opened fabric to check.', 'rolls.required' => 'Rolls is required.', 'width_inch.required' => 'Width is required.']);
        return $this->run(fn() => $this->service->qc(JobProduction::findOrFail($id), $this->fabric($data), auth()->id()),
            fn($q) => "QC {$q->qc_no} saved.", $id, 'qc');
    }

    public function destroyQc($id, $qcId)
    {
        $q = ProductionQc::with('remedy')->where('job_production_id', $id)->findOrFail($qcId);
        return $this->run(function () use ($q) { $this->service->deleteQc($q); return $q; }, fn($q) => "{$q->qc_no} deleted.", $id, 'qc');
    }

    public function remedyStatus(Request $request, $id, $remedyId)
    {
        $data = $request->validate(['status' => 'required|in:' . implode(',', array_keys(ProductionRemedy::STATUSES)), 'remarks' => 'nullable|string|max:1000']);
        $r = ProductionRemedy::where('job_production_id', $id)->findOrFail($remedyId);
        return $this->run(fn() => $this->service->remedyStatus($r, $data['status'], $data['remarks'] ?? null, auth()->id()),
            fn($r) => "{$r->remedy_no} is now {$r->status}." . ($r->isDone() ? ' The fabric is back in the QC queue.' : ''), $id, 'remedy');
    }

    public function storeCut(Request $request, $id)
    {
        $data = $request->validate([
            'cutting_date' => 'required|date', 'cutting_program_line_id' => 'required|integer', 'fabric' => 'required|string',
            'units' => 'nullable|numeric|min:0', 'cut_yards' => 'nullable|numeric|min:0', 'leftover_yards' => 'nullable|numeric|min:0',
            'wastage' => 'nullable|array', 'wastage.*' => 'nullable|numeric|min:0', 'remarks' => 'nullable|string|max:1000',
        ], ['cutting_program_line_id.required' => 'Choose the cutting program line.', 'fabric.required' => 'Choose the QC-passed fabric to cut.']);
        $data = $this->fabric($data);
        $data['grade'] = $data['quality'] ?? null;
        return $this->run(fn() => $this->service->cut(JobProduction::findOrFail($id), $data, auth()->id()),
            fn($c) => "Cutting {$c->cutting_no}: " . ($c->units !== null ? rtrim(rtrim(number_format($c->units, 3), '0'), '.') . ' units, ' : '')
                . number_format($c->cut_yards, 2) . ' yd cut, ' . number_format($c->taken_yards, 2) . ' yd fabric used.', $id, 'cutting');
    }

    public function destroyCut($id, $cutId)
    {
        $c = ProductionCutting::where('job_production_id', $id)->findOrFail($cutId);
        return $this->run(function () use ($c) { $this->service->deleteCut($c); return $c; }, fn($c) => "{$c->cutting_no} deleted.", $id, 'cutting');
    }

    /** "location|product|lot|quality" from the fabric picker */
    private function fabric(array $data): array
    {
        [$loc, $pid, $lot, $q] = array_pad(explode('|', (string) $data['fabric'], 4), 4, null);
        $data += ['location_id' => (int) $loc, 'product_id' => (int) $pid, 'lot_no' => $lot];
        if ($q !== null && $q !== '' && !isset($data['quality'])) $data['quality'] = $q;
        return $data;
    }

    private function run(callable $fn, callable $msg, $id, string $anchor)
    {
        try {
            $r = $fn();
            return redirect(route('job_production.show', $id) . "#{$anchor}")->with('success', $msg($r));
        } catch (\Exception $e) {
            Log::warning('[JobProduction] ' . $e->getMessage(), ['production' => $id]);
            return redirect(route('job_production.show', $id) . "#{$anchor}")->withInput()->with('error', $e->getMessage());
        }
    }
}
