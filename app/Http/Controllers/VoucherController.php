<?php

namespace App\Http\Controllers;

use App\Models\Voucher;
use App\Models\ChartOfAccounts;
use App\Models\Customer;
use App\Models\Vendor;
use App\Services\VoucherService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class VoucherController extends Controller
{
    public function __construct(private VoucherService $voucherService) {}

    private function validTypes(): array
    {
        return ['journal', 'payment', 'receipt', 'contra'];
    }

    public function index(string $type)
    {
        abort_unless(in_array($type, array_merge($this->validTypes(), ['system'])), 404);

        $vouchers = Voucher::with('entries.account', 'creator:id,name')
            ->where('type', $type)
            ->orderByDesc('voucher_date')
            ->orderByDesc('id')
            ->get();

        return view('vouchers.index', compact('vouchers', 'type'));
    }

    public function create(string $type)
    {
        abort_unless(in_array($type, $this->validTypes()), 404);

        $accounts  = ChartOfAccounts::active()->orderBy('account_code')->get();
        $customers = Customer::active()->orderBy('name')->get();
        $vendors   = Vendor::active()->orderBy('name')->get();

        return view('vouchers.create', compact('type', 'accounts', 'customers', 'vendors'));
    }

    private function validated(Request $request): array
    {
        $request->validate([
            'voucher_date'          => 'required|date',
            'narration'             => 'nullable|string|max:500',
            'lines'                  => 'required|array|min:2',
            'lines.*.account_id'    => 'required|exists:chart_of_accounts,id',
            'lines.*.debit'         => 'nullable|numeric|min:0',
            'lines.*.credit'        => 'nullable|numeric|min:0',
            'lines.*.party_type'    => 'nullable|in:customer,vendor',
            'lines.*.party_id'      => 'nullable|integer',
            'lines.*.ref_no'        => 'nullable|string|max:100',
            'lines.*.narration'     => 'nullable|string|max:500',
        ]);

        return collect($request->lines)->map(fn($l) => [
            'account_id' => $l['account_id'],
            'debit'      => $l['debit']  ?? 0,
            'credit'     => $l['credit'] ?? 0,
            'party_type' => ($l['party_type'] ?? null) ?: null,
            'party_id'   => !empty($l['party_type']) ? (($l['party_id'] ?? null) ?: null) : null,
            'ref_no'     => isset($l['ref_no']) ? trim($l['ref_no']) : null,
            'narration'  => isset($l['narration']) ? trim($l['narration']) : null,
        ])->values()->toArray();
    }

    public function store(Request $request, string $type)
    {
        abort_unless(in_array($type, $this->validTypes()), 404);
        $lines = $this->validated($request);

        try {
            $voucher = $this->voucherService->post(
                $type,
                $request->voucher_date,
                $lines,
                $request->narration,
                null,
                null,
                auth()->id()
            );

            Log::info('[Voucher] Created', ['id' => $voucher->id, 'type' => $type, 'by' => auth()->id()]);

            return redirect()->route('vouchers.index', $type)
                ->with('success', 'Voucher ' . $voucher->voucher_no . ' posted successfully.');

        } catch (\Exception $e) {
            Log::error('[Voucher] Store failed', ['message' => $e->getMessage()]);
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /** Vouchers entered by hand can be corrected; ones posted by invoices, GRNs etc. are changed through their document. */
    public function edit(string $type, $id)
    {
        $voucher = Voucher::with('entries')->where('type', $type)->findOrFail($id);
        abort_if($voucher->reference_type, 403, 'This voucher was posted by ' . $voucher->reference_type . ' — change that document instead.');

        $accounts  = ChartOfAccounts::active()->orWhereIn('id', $voucher->entries->pluck('account_id'))->orderBy('account_code')->get();
        $customers = Customer::active()->orderBy('name')->get();
        $vendors   = Vendor::active()->orderBy('name')->get();

        return view('vouchers.create', compact('type', 'accounts', 'customers', 'vendors', 'voucher'));
    }

    public function update(Request $request, string $type, $id)
    {
        $voucher = Voucher::where('type', $type)->findOrFail($id);
        abort_if($voucher->reference_type, 403, 'This voucher was posted by ' . $voucher->reference_type . ' — change that document instead.');
        $lines = $this->validated($request);

        try {
            $voucher = $this->voucherService->update($voucher, $request->voucher_date, $lines, $request->narration, auth()->id());
            Log::info('[Voucher] Updated', ['id' => $voucher->id, 'type' => $type, 'by' => auth()->id()]);
            return redirect()->route('vouchers.index', $type)->with('success', 'Voucher ' . $voucher->voucher_no . ' updated.');
        } catch (\Exception $e) {
            Log::error('[Voucher] Update failed', ['id' => $id, 'message' => $e->getMessage()]);
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function show(string $type, $id)
    {
        $voucher = Voucher::with('entries.account', 'entries.party', 'creator')->findOrFail($id);

        return response()->json([
            'created'    => trim(($voucher->creator->name ?? 'System') . ' · ' . $voucher->created_at?->format('d-M-Y H:i')),
            'history'    => \App\Services\ActivityLogger::ready() ? \App\Models\ActivityLog::for($voucher)->map(fn($l) => [
                'when' => $l->created_at?->format('d-M-Y H:i'), 'who' => $l->user->name ?? 'System', 'event' => ucfirst($l->event),
                'details' => isset($l->changes['_lines']) ? 'Lines: ' . collect($l->changes['_lines']['before'])->map(fn($x) => $x['account'] . ' ' . ($x['debit'] ? 'Dr ' . $x['debit'] : 'Cr ' . $x['credit']))->implode(', ')
                        . '  →  ' . collect($l->changes['_lines']['after'])->map(fn($x) => $x['account'] . ' ' . ($x['debit'] ? 'Dr ' . $x['debit'] : 'Cr ' . $x['credit']))->implode(', ')
                    : (isset($l->changes['_new']) ? '' : collect($l->changes ?? [])->map(fn($p, $k) => str_replace('_', ' ', $k) . ': ' . ($p[0] ?? '—') . ' → ' . ($p[1] ?? '—'))->implode('; ')),
            ])->values() : [],
            'voucher_no' => $voucher->voucher_no,
            'date'       => $voucher->voucher_date->format('Y-m-d'),
            'narration'  => $voucher->narration,
            'entries'    => $voucher->entries->map(fn($e) => [
                'account_name' => $e->account->name ?? '—',
                'party_name'   => $e->party->name ?? null,
                'ref_no'       => $e->ref_no,
                'remarks'      => $e->narration,
                'debit'        => (float) $e->debit,
                'credit'       => (float) $e->credit,
            ]),
        ]);
    }

    public function destroy(string $type, $id)
    {
        try {
            $voucher = Voucher::findOrFail($id);

            if ($voucher->reference_type) {
                return back()->with('error',
                    'This voucher was auto-generated by ' . $voucher->reference_type .
                    '. Delete/reverse that record instead.');
            }

            $voucher->entries()->delete();
            $voucher->delete();

            Log::info('[Voucher] Deleted', ['id' => $id, 'by' => auth()->id()]);

            return redirect()->route('vouchers.index', $type)->with('success', 'Voucher deleted successfully.');

        } catch (\Exception $e) {
            Log::error('[Voucher] Destroy failed', ['id' => $id, 'message' => $e->getMessage()]);
            return back()->with('error', 'Could not delete voucher.');
        }
    }
}