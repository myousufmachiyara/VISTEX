<?php

namespace App\Http\Controllers;

use App\Models\{CompanySetting, JobProduction};
use App\Services\CommercialInvoiceService;
use Illuminate\Http\Request;

/** Commercial invoice from delivered packing lists of a production order, and the company details printed on it. */
class CommercialInvoiceController extends Controller
{
    public function __construct(private CommercialInvoiceService $service) {}

    /** Sale invoice start page: every customer PO with delivered packing lists not yet invoiced. */
    public function pending()
    {
        $lists = \App\Models\PackingList::with('production.job.customer', 'dispatches')->where('status', \App\Models\PackingList::FINAL)
            ->whereNull('customer_invoice_id')->orderBy('packing_date')->get()->filter(fn($pl) => $pl->dispatch_state === 'delivered');
        $groups = $lists->groupBy('job_production_id')->map(fn($g) => ['p' => $g->first()->production, 'lists' => $g->values()])
            ->sortBy(fn($x) => ($x['p']->job->customer->name ?? '') . '|' . $x['p']->job->customer_po_number)->values();
        $atGate = \App\Models\PackingList::with('production.job', 'dispatches')->where('status', \App\Models\PackingList::FINAL)->whereNull('customer_invoice_id')
            ->get()->filter(fn($pl) => $pl->dispatch_state !== 'delivered');
        return view('commercial_invoices.pending', compact('groups', 'atGate'));
    }

    public function create(Request $request, $id)
    {
        $p = JobProduction::with('job.customer')->findOrFail($id);
        $available = $this->service->invoiceable($p);
        $picked = array_filter((array) $request->input('lists', $available->pluck('id')->all()));
        try {
            $draft = $picked ? $this->service->draft($p, $picked) : null;
        } catch (\Exception $e) {
            return redirect(route('job_production.show', $p->id) . '#invoice')->with('error', $e->getMessage());
        }
        if (!$draft) return redirect(route('job_production.show', $p->id) . '#invoice')->with('error', 'No delivered packing lists waiting to be invoiced.');
        return view('commercial_invoices.create', compact('p', 'available', 'picked', 'draft'));
    }

    public function store(Request $request, $id)
    {
        $request->validate([
            'lists' => 'required|array', 'lists.*' => 'integer', 'invoice_no' => 'nullable|string|max:50', 'invoice_date' => 'required|date',
            'exchange_rate' => 'nullable|numeric|min:0', 'consignee_name' => 'nullable|string|max:255', 'consignee_address' => 'nullable|string|max:1000',
            'container_no' => 'nullable|string|max:100', 'shipping_method' => 'nullable|string|max:100', 'fi_number' => 'nullable|string|max:100',
            'country_of_origin' => 'nullable|string|max:100', 'shipped_from' => 'nullable|string|max:150', 'destination' => 'nullable|string|max:150',
            'payment_terms' => 'nullable|string|max:150', 'hs_code' => 'nullable|string|max:50', 'collection' => 'nullable|string|max:255',
            'remarks' => 'nullable|string', 'lines' => 'required|array', 'lines.*.rate' => 'nullable|numeric|min:0', 'lines.*.description' => 'nullable|string|max:255',
        ]);
        $p = JobProduction::with('job.customer')->findOrFail($id);
        try {
            $inv = $this->service->create($p, $request->except('lists', 'lines', '_token'), $request->input('lists'), $request->input('lines'), auth()->id());
            return redirect()->route('customer_invoices.show', $inv->id)->with('success', "Commercial invoice {$inv->invoice_no} posted.");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function settings()
    {
        return view('commercial_invoices.settings', ['values' => CompanySetting::allValues()]);
    }

    public function saveSettings(Request $request)
    {
        $keys = collect(CompanySetting::FIELDS)->flatMap(fn($f) => array_keys($f))->all();
        $request->validate(collect($keys)->mapWithKeys(fn($k) => [$k => 'nullable|string|max:500'])->all());
        CompanySetting::put(collect($keys)->mapWithKeys(fn($k) => [$k => trim((string) $request->input($k))])->all());
        return back()->with('success', 'Invoice settings saved.');
    }
}
