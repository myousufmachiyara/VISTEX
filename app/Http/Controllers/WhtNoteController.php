<?php

namespace App\Http\Controllers;

use App\Models\{Customer, Vendor, WhtNote};
use App\Services\WhtService;
use Illuminate\Http\Request;

/** Finance → WHT Credit Notes: withholding tax for vendors (on GRN / mill bill / payment) and customers (on sale invoice / receipt). */
class WhtNoteController extends Controller
{
    public function __construct(private WhtService $service) {}

    public static function canManage(): bool
    {
        $u = auth()->user();
        return $u && ($u->hasRole('superadmin') || $u->can('vouchers.create'));
    }

    public function index(Request $request)
    {
        $notes = WhtNote::with('account', 'voucher', 'creator')
            ->when($request->party_type, fn($q, $v) => $q->where('party_type', $v))
            ->when($request->from, fn($q, $v) => $q->where('note_date', '>=', $v))
            ->when($request->to, fn($q, $v) => $q->where('note_date', '<=', $v))
            ->orderByDesc('note_date')->orderByDesc('id')->get();
        return view('wht_notes.index', ['notes' => $notes, 'customers' => Customer::orderBy('name')->get(['id', 'name']),
            'vendors' => Vendor::orderBy('name')->get(['id', 'name']), 'canManage' => self::canManage()]);
    }

    public function store(Request $request)
    {
        abort_unless(self::canManage(), 403, 'You cannot record withholding tax.');
        $request->validate([
            'reference_type' => 'nullable|in:PurchaseReceiving,MillBill,CustomerInvoice',
            'reference_id'   => 'nullable|integer|required_with:reference_type',
            'party_type'     => 'required_without:reference_type|nullable|in:vendor,customer',
            'party_id'       => 'required_without:reference_type|nullable|integer',
            'note_date'      => 'required|date',
            'base_amount'    => 'nullable|numeric|min:0',
            'rate'           => 'nullable|numeric|min:0|max:100',
            'amount'         => 'nullable|numeric|min:0',
            'certificate_no' => 'nullable|string|max:100',
            'remarks'        => 'nullable|string|max:500',
        ]);
        try {
            $n = $this->service->create($request->all(), auth()->id());
            return back()->with('success', "{$n->wht_no}: WHT " . number_format($n->amount, 2) . ' ' . $n->currency . ' recorded'
                . ($n->pdc_reduced > 0 ? '; payment PDC reduced by ' . number_format($n->pdc_reduced, 2) : '') . '.');
        } catch (\Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function destroy($id)
    {
        abort_unless(self::canManage(), 403);
        $n = WhtNote::findOrFail($id);
        try {
            $this->service->delete($n, auth()->id());
            return back()->with('success', "{$n->wht_no} deleted and reversed.");
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
