<?php

namespace App\Http\Controllers;

use App\Models\{JobProduction, Location, PackingList};
use App\Services\PackingListService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Packing list (= dispatch sheet) and packaging consumption of a production order. */
class PackingListController extends Controller
{
    public function __construct(private PackingListService $service) {}

    public function create(Request $request, $id)
    {
        $p = JobProduction::with('job.customer', 'job.items')->findOrFail($id);
        $layout = $request->layout === 'rolling' ? 'rolling' : 'bolting';
        return view('packing_lists.form', $this->formData($p, null, $layout));
    }

    public function edit($id, $plId)
    {
        $p = JobProduction::with('job.customer', 'job.items')->findOrFail($id);
        $pl = PackingList::with('rows', 'consumptions')->where('job_production_id', $p->id)->findOrFail($plId);
        if (!$pl->isDraft()) return redirect()->route('job_production.packing.show', [$p->id, $pl->id])->with('error', "{$pl->packing_no} is final — put it back to draft to change it.");
        return view('packing_lists.form', $this->formData($p, $pl, $pl->layout));
    }

    private function formData(JobProduction $p, ?PackingList $pl, string $layout): array
    {
        $nextNo = $pl ? null : ((int) \App\Models\PackingListRow::join('packing_lists as l', 'l.id', '=', 'packing_list_rows.packing_list_id')
            ->where('l.job_production_id', $p->id)->where('l.layout', $layout)->max('package_no')) + 1;
        return [
            'p' => $p, 'pl' => $pl, 'layout' => $layout,
            'packable' => $this->service->packable($p, $pl?->id),
            'packaging' => $this->service->packagingProducts(),
            'warehouses' => Location::whereNull('vendor_id')->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'defaultLocation' => \App\Models\ProductionCutting::where('job_production_id', $p->id)->latest('id')->value('location_id') ?? Location::defaultId(),
            'nextNo' => $nextNo ?: 1,
        ];
    }

    public function store(Request $request, $id)
    {
        $this->validateForm($request);
        $p = JobProduction::findOrFail($id);
        try {
            $pl = $this->service->save($p, null, $request->only('packing_date', 'layout', 'location_id', 'ship_to', 'collection', 'remarks'),
                $request->input('rows', []), $request->input('consumptions', []), auth()->id());
            return redirect()->route('job_production.packing.show', [$p->id, $pl->id])->with('success', "Packing list {$pl->packing_no} saved as draft.");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function update(Request $request, $id, $plId)
    {
        $this->validateForm($request);
        $pl = PackingList::where('job_production_id', $id)->findOrFail($plId);
        try {
            $this->service->save($pl->production, $pl, $request->only('packing_date', 'location_id', 'ship_to', 'collection', 'remarks'),
                $request->input('rows', []), $request->input('consumptions', []), auth()->id());
            return redirect()->route('job_production.packing.show', [$id, $pl->id])->with('success', "{$pl->packing_no} updated.");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    private function validateForm(Request $request): void
    {
        $request->validate([
            'packing_date' => 'required|date', 'layout' => 'nullable|in:bolting,rolling', 'location_id' => 'required|exists:locations,id',
            'ship_to' => 'nullable|string|max:255', 'collection' => 'nullable|string|max:255', 'remarks' => 'nullable|string|max:1000',
            'rows' => 'required|array', 'rows.*.cutting_program_line_id' => 'nullable|integer', 'rows.*.package_no' => 'nullable|integer',
            'rows.*.pallet_no' => 'nullable|integer|min:0', 'rows.*.yards_per_bolt' => 'nullable|numeric|min:0', 'rows.*.bolts' => 'nullable|numeric|min:0',
            'rows.*.yards' => 'nullable|numeric|min:0', 'consumptions' => 'nullable|array', 'consumptions.*.product_id' => 'nullable|integer',
            'consumptions.*.quantity' => 'nullable|numeric|min:0',
        ], ['rows.required' => 'Add at least one carton or roll.']);
    }

    public function show($id, $plId)
    {
        $p = JobProduction::with('job.customer')->findOrFail($id);
        $pl = PackingList::with('rows.programLine', 'consumptions.product.measurementUnit', 'location', 'creator', 'finalizer', 'dispatches', 'invoice')
            ->where('job_production_id', $p->id)->findOrFail($plId);
        return view('packing_lists.show', compact('p', 'pl'));
    }

    public function print($id, $plId)
    {
        $p = JobProduction::with('job.customer')->findOrFail($id);
        $pl = PackingList::with('rows.programLine')->where('job_production_id', $p->id)->findOrFail($plId);
        return view('packing_lists.print', compact('p', 'pl'));
    }

    public function printConsumption($id, $plId)
    {
        $p = JobProduction::with('job.customer')->findOrFail($id);
        $pl = PackingList::with('rows.programLine', 'consumptions.product.measurementUnit')->where('job_production_id', $p->id)->findOrFail($plId);
        return view('packing_lists.consumption_print', compact('p', 'pl'));
    }

    public function finalize($id, $plId)
    {
        return $this->act($id, $plId, fn($pl) => $this->service->finalize($pl, auth()->id()),
            fn($pl) => "{$pl->packing_no} is final: goods moved to packed stock" . ($pl->packaging_amount > 0 ? ' and packaging deducted.' : '.'));
    }

    public function reopen($id, $plId)
    {
        return $this->act($id, $plId, fn($pl) => $this->service->reopen($pl), fn($pl) => "{$pl->packing_no} is a draft again; its stock moves were reversed.");
    }

    /** Final list → sale gate pass (warehouse approval → gate → delivered). */
    public function dispatch(Request $request, $id, $plId)
    {
        $request->validate(['dispatch_date' => 'required|date', 'remarks' => 'nullable|string|max:500']);
        $pl = PackingList::where('job_production_id', $id)->findOrFail($plId);
        try {
            $m = $this->service->dispatch($pl, $request->only('dispatch_date', 'remarks'), auth()->id());
            return redirect()->route('job_production.packing.show', [$id, $pl->id])
                ->with('success', "Dispatch gate pass {$m->movement_no} created — waiting for the warehouse in-charge's approval, then the gate.");
        } catch (\Exception $e) {
            return redirect()->route('job_production.packing.show', [$id, $plId])->with('error', $e->getMessage());
        }
    }

    public function destroy($id, $plId)
    {
        $pl = PackingList::where('job_production_id', $id)->findOrFail($plId);
        try {
            $this->service->delete($pl);
            return redirect(route('job_production.show', $id) . '#packing')->with('success', "{$pl->packing_no} deleted.");
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    private function act($id, $plId, callable $fn, callable $msg)
    {
        $pl = PackingList::where('job_production_id', $id)->findOrFail($plId);
        try {
            $pl = $fn($pl);
            return redirect()->route('job_production.packing.show', [$id, $pl->id])->with('success', $msg($pl));
        } catch (\Exception $e) {
            Log::warning('[PackingList] ' . $e->getMessage(), ['packing_list' => $plId]);
            return redirect()->route('job_production.packing.show', [$id, $plId])->with('error', $e->getMessage());
        }
    }
}
