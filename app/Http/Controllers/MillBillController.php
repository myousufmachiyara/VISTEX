<?php

namespace App\Http\Controllers;

use App\Models\{MillBill, Vendor};
use App\Services\MillBillService;
use Illuminate\Http\Request;

/** Mill bills: the mill's processing bill matched to its GRNs; the mill becomes a creditor. */
class MillBillController extends Controller
{
    public function __construct(private MillBillService $service) {}

    public function index(Request $request)
    {
        $bills = MillBill::with('vendor')
            ->when($request->filled('vendor_id'), fn($q) => $q->where('vendor_id', $request->vendor_id))
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->orderByDesc('bill_date')->orderByDesc('id')->get();
        $waiting = $this->service->vendorsWithUnbilled();
        $vendors = Vendor::orderBy('name')->get(['id', 'name']);
        return view('mill_bills.index', compact('bills', 'waiting', 'vendors'));
    }

    public function create(Request $request)
    {
        $waiting = $this->service->vendorsWithUnbilled();
        $vendors = Vendor::whereIn('id', $waiting->keys())->orderBy('name')->get(['id', 'name']);
        $vendor = $request->filled('vendor_id') ? Vendor::find($request->vendor_id) : null;
        $lines = $vendor ? $this->service->unbilled($vendor->id) : collect();
        return view('mill_bills.create', compact('vendors', 'vendor', 'lines', 'waiting'));
    }

    public function store(Request $request)
    {
        $request->validate(['vendor_id' => 'required|exists:vendors,id', 'vendor_bill_no' => 'required|string|max:100', 'bill_date' => 'required|date',
            'vendor_bill_amount' => 'required|numeric|min:0', 'remarks' => 'nullable|string|max:1000', 'receivings' => 'required|array', 'receivings.*' => 'integer'],
            ['receivings.required' => 'Pick the GRNs this bill is for.']);
        try {
            $bill = $this->service->create((int) $request->vendor_id, $request->only('vendor_bill_no', 'bill_date', 'vendor_bill_amount', 'remarks'),
                $request->input('receivings'), auth()->id());
            return redirect()->route('mill_bills.show', $bill->id)->with('success', "Mill bill {$bill->bill_no} posted — " . ($bill->vendor->name ?? '') . ' is owed ' . number_format($bill->total, 2) . '.');
        } catch (\Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function show($id)
    {
        $bill = MillBill::with('vendor', 'creator', 'items.receiving', 'items.purchaseOrder.job.customer')->findOrFail($id);
        $pdc = \App\Models\Pdc::where('reference_type', 'MillBill')->where('reference_id', $bill->id)->first();
        return view('mill_bills.show', compact('bill', 'pdc'));
    }

    public function print($id)
    {
        $bill = MillBill::with('vendor', 'creator', 'items.receiving', 'items.purchaseOrder.job.customer')->findOrFail($id);
        return view('mill_bills.print', ['bill' => $bill, 'company' => \App\Models\CompanySetting::allValues()]);
    }

    public function cancel($id)
    {
        try {
            $bill = $this->service->cancel(MillBill::findOrFail($id), auth()->id());
            return redirect()->route('mill_bills.show', $bill->id)->with('success', "{$bill->bill_no} cancelled; its GRNs can be billed again.");
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
