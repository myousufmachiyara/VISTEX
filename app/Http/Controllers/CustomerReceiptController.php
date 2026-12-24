<?php

namespace App\Http\Controllers;

use App\Models\{ChartOfAccounts, Customer, CustomerInvoice, CustomerReceipt};
use App\Services\{CustomerCreditService, CustomerReceiptService};
use Illuminate\Http\Request;

class CustomerReceiptController extends Controller
{
    public function __construct(private CustomerReceiptService $service) {}

    public function index()
    {
        $receipts = CustomerReceipt::with('customer', 'account')->orderByDesc('receipt_date')->orderByDesc('id')->get();
        return view('customer_receipts.index', compact('receipts'));
    }

    public function create(Request $request)
    {
        return view('customer_receipts.create', [
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'accounts' => ChartOfAccounts::whereIn('account_type', ['cash', 'bank'])->where('is_active', true)->orderBy('name')->get(['id', 'name', 'account_type']),
            'preset' => $request->only('customer_id', 'invoice_id'),
        ]);
    }

    // Open invoices of a customer with balances
    public function openInvoices($customerId)
    {
        return response()->json(CustomerInvoice::where('customer_id', $customerId)->whereIn('status', ['Unpaid', 'PartiallyPaid'])
            ->orderBy('invoice_date')->orderBy('id')->get()
            ->map(fn($i) => ['id' => $i->id, 'invoice_no' => $i->invoice_no, 'date' => $i->invoice_date->format('d-M-Y'),
                'due' => $i->due_date?->format('d-M-Y'), 'currency' => $i->currency, 'exchange_rate' => $i->exchange_rate,
                'total' => $i->total, 'balance' => $i->balance, 'overdue' => $i->isOverdue()]));
    }

    public function store(Request $request)
    {
        $request->validate(['customer_id' => 'required|exists:customers,id', 'receipt_date' => 'required|date', 'account_id' => 'required|exists:chart_of_accounts,id',
            'method' => 'required|in:cash,bank,cheque,pdc', 'cheque_date' => 'nullable|required_if:method,pdc|date', 'reference' => 'nullable|string|max:100', 'currency' => 'required|string|size:3',
            'exchange_rate' => 'nullable|numeric|min:0', 'amount' => 'required|numeric|min:0.01', 'remarks' => 'nullable|string',
            'allocations' => 'nullable|array', 'allocations.*.customer_invoice_id' => 'required|integer', 'allocations.*.amount' => 'nullable|numeric|min:0',
            'wht_amount' => 'nullable|numeric|min:0', 'wht_rate' => 'nullable|numeric|min:0|max:100', 'wht_certificate_no' => 'nullable|string|max:100']);
        try {
            $wht = null;
            $r = \Illuminate\Support\Facades\DB::transaction(function () use ($request, &$wht) {
                $r = $this->service->create($request->except('allocations', '_token', 'wht_amount', 'wht_rate', 'wht_certificate_no'), $request->input('allocations', []), auth()->id());
                // WHT the customer deducted from this payment: against the one invoice paid, otherwise on account
                if ((float) $request->wht_amount > 0) {
                    $inv = $r->allocations->pluck('customer_invoice_id')->unique();
                    $wht = app(\App\Services\WhtService::class)->create(array_filter([
                        'reference_type' => $inv->count() === 1 ? 'CustomerInvoice' : null, 'reference_id' => $inv->count() === 1 ? $inv->first() : null,
                        'party_type' => 'customer', 'party_id' => $r->customer_id, 'note_date' => $r->receipt_date->format('Y-m-d'),
                        'rate' => $request->wht_rate, 'amount' => $request->wht_amount, 'certificate_no' => $request->wht_certificate_no,
                        'remarks' => "Deducted from receipt {$r->receipt_no}",
                    ], fn($v) => $v !== null && $v !== ''), auth()->id());
                }
                return $r;
            });
            return redirect()->route('customer_receipts.show', $r->id)->with('success', "Receipt {$r->receipt_no} posted." . ($wht ? " WHT {$wht->wht_no} of " . number_format($wht->amount, 2) . ' recorded.' : ''));
        } catch (\Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function show($id)
    {
        $receipt = CustomerReceipt::with('customer', 'account', 'allocations.invoice', 'creator')->findOrFail($id);
        $open = $receipt->unallocated > 0.004 && $receipt->status !== 'Bounced'
            ? CustomerInvoice::where('customer_id', $receipt->customer_id)->where('currency', $receipt->currency)->whereIn('status', ['Unpaid', 'PartiallyPaid'])->orderBy('invoice_date')->get()
            : collect();
        return view('customer_receipts.show', compact('receipt', 'open'));
    }

    public function clear(Request $request, $id)
    {
        $request->validate(['cleared_at' => 'required|date']);
        return $this->act(fn() => $this->service->clear(CustomerReceipt::findOrFail($id), $request->cleared_at, auth()->id()), 'Cheque cleared into the bank.');
    }

    public function bounce(Request $request, $id)
    {
        $request->validate(['reason' => 'required|string|max:255']);
        return $this->act(fn() => $this->service->bounce(CustomerReceipt::findOrFail($id), $request->reason), 'Cheque marked bounced; its invoices are open again.');
    }

    public function apply(Request $request, CustomerCreditService $credits, $id)
    {
        $request->validate(['rows' => 'required|array', 'rows.*.customer_invoice_id' => 'required|integer', 'rows.*.amount' => 'nullable|numeric|min:0']);
        return $this->act(fn() => $credits->applyReceipt(CustomerReceipt::findOrFail($id), $request->input('rows'), auth()->id()), 'Applied to the invoices.');
    }

    private function act(callable $fn, string $msg)
    {
        try { $fn(); return back()->with('success', $msg); }
        catch (\Exception $e) { return back()->with('error', $e->getMessage()); }
    }

    public function destroy($id)
    {
        $this->service->delete(CustomerReceipt::findOrFail($id));
        return redirect()->route('customer_receipts.index')->with('success', 'Receipt deleted; its invoices are open again.');
    }
}
