<?php

namespace App\Http\Controllers;

use App\Models\ChartOfAccounts;
use App\Models\SubHeadOfAccounts;
use App\Models\HeadOfAccounts;
use App\Imports\ChartOfAccountsImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;

class COAController extends Controller
{
    private const EXTRA_RULES = [
        'opening_balance'  => 'nullable|numeric',
        'opening_date'     => 'nullable|date',
        'is_active'        => 'nullable|boolean',
        'receivables'      => 'nullable|numeric',
        'payables'         => 'nullable|numeric',
        'credit_limit'     => 'nullable|numeric',
        'contact_no'       => 'nullable|string|max:191',
        'remarks'          => 'nullable|string',
        'address'          => 'nullable|string',
    ];

    /** Next free code for a sub-head (used by the Add form to show the code before saving). */
    public function nextCode(Request $request)
    {
        $request->validate(['shoa_id' => 'required|exists:sub_head_of_accounts,id']);
        return response()->json(['code' => ChartOfAccounts::nextCode((int) $request->shoa_id)]);
    }

    public function index()
    {
        $heads = HeadOfAccounts::with(['subHeads' => function ($q) {
            $q->orderBy('name');
        }, 'subHeads.accounts' => function ($q) {
            $q->orderBy('account_code');
        }])->orderBy('id')->get();

        // Compute running balance per account once here, so the view stays dumb
        foreach ($heads as $head) {
            foreach ($head->subHeads as $subHead) {
                foreach ($subHead->accounts as $account) {
                    $account->computed_balance = $account->balance; // uses the model's getBalanceAttribute()
                }
            }
        }

        $subHeads = SubHeadOfAccounts::orderBy('name')->get(); // still needed for the filter dropdown + modals

        return view('accounts.coa', compact('heads', 'subHeads'));
    }

    public function store(Request $request)
    {
        $request->validate([
            // blank = the next code of the sub-head is given automatically (the Add form has no code field)
            'account_code'     => 'nullable|string|max:20|unique:chart_of_accounts,account_code',
            'shoa_id'          => 'required|exists:sub_head_of_accounts,id',
            'name'             => 'required|string|max:255',
            'account_type'     => 'required|string|max:50',
        ] + self::EXTRA_RULES);

        try {
            $account = ChartOfAccounts::create([
                'account_code'    => trim((string) $request->account_code) !== '' ? trim($request->account_code) : ChartOfAccounts::nextCode((int) $request->shoa_id),
                'shoa_id'         => $request->shoa_id,
                'name'            => $request->name,
                'account_type'    => $request->account_type,
                'opening_balance' => $request->opening_balance ?? 0,
                'opening_date'    => $request->opening_date ?? now()->toDateString(),
                'is_active'       => $request->boolean('is_active', true),
                'receivables'     => $request->receivables ?? 0,
                'payables'        => $request->payables ?? 0,
                'credit_limit'    => $request->credit_limit ?? 0,
                'contact_no'      => $request->contact_no,
                'remarks'         => $request->remarks,
                'address'         => $request->address,
                'created_by'      => auth()->id(),
                'updated_by'      => auth()->id(),
            ]);

            Log::info('[COA] Created', ['id' => $account->id, 'by' => auth()->id()]);

            return redirect()->route('coa.index')->with('success', 'Account "' . $account->name . '" (' . $account->account_code . ') created successfully.');

        } catch (\Exception $e) {
            Log::error('[COA] Store failed', ['message' => $e->getMessage()]);
            return back()->withInput()->with('error', 'Could not create the account: ' . $e->getMessage());
        }
    }

    public function edit($id)
    {
        try {
            return response()->json(ChartOfAccounts::findOrFail($id));
        } catch (\Exception $e) {
            return response()->json(['error' => 'Account not found.'], 404);
        }
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            // the Edit form has no code field: blank keeps the current code
            'account_code'     => 'nullable|string|max:20|unique:chart_of_accounts,account_code,' . $id,
            'shoa_id'          => 'required|exists:sub_head_of_accounts,id',
            'name'             => 'required|string|max:255',
            'account_type'     => 'nullable|string|max:50',
        ] + self::EXTRA_RULES);

        try {
            $account = ChartOfAccounts::findOrFail($id);

            $account->update([
                'account_code'    => trim((string) $request->account_code) !== '' ? trim($request->account_code) : $account->account_code,
                'shoa_id'         => $request->shoa_id,
                'name'            => $request->name,
                'account_type'    => $request->filled('account_type') ? $request->account_type : $account->account_type,
                'opening_balance' => $request->opening_balance ?? $account->opening_balance,
                'receivables'     => $request->receivables ?? $account->receivables,
                'payables'        => $request->payables ?? $account->payables,
                'credit_limit'    => $request->credit_limit ?? $account->credit_limit,
                'contact_no'      => $request->has('contact_no') ? $request->contact_no : $account->contact_no,
                'remarks'         => $request->has('remarks') ? $request->remarks : $account->remarks,
                'address'         => $request->has('address') ? $request->address : $account->address,
                'opening_date'    => $request->opening_date ?? $account->opening_date,
                'is_active'       => $request->boolean('is_active', $account->is_active),
                'updated_by'      => auth()->id(),
            ]);

            Log::info('[COA] Updated', ['id' => $id, 'by' => auth()->id()]);

            return redirect()->route('coa.index')->with('success', 'Account updated successfully.');

        } catch (\Exception $e) {
            Log::error('[COA] Update failed', ['id' => $id, 'message' => $e->getMessage()]);
            return back()->withInput()->with('error', 'Could not update the account: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        try {
            $account = ChartOfAccounts::findOrFail($id);

            $hasEntries = \App\Models\VoucherEntry::where('account_id', $id)->exists();
            if ($hasEntries) {
                return back()->with('error', 'Cannot delete "' . $account->name . '" — it has transaction history. Deactivate instead.');
            }

            $account->delete();
            return redirect()->route('coa.index')->with('success', 'Account deleted successfully.');

        } catch (\Exception $e) {
            Log::error('[COA] Destroy failed', ['id' => $id, 'message' => $e->getMessage()]);
            return back()->with('error', 'Could not delete account.');
        }
    }

    public function search(Request $request)
    {
        $q = $request->get('q', '');
        $accounts = ChartOfAccounts::active()
            ->when($q, fn($query) => $query->where('name', 'like', "%{$q}%")->orWhere('account_code', 'like', "%{$q}%"))
            ->orderBy('account_code')
            ->limit(30)
            ->get(['id', 'account_code', 'name']);

        return response()->json($accounts);
    }
    public function importForm()
    {
        return view('accounts.import');
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:5120',
        ]);

        try {
            $import = new ChartOfAccountsImport();
            Excel::import($import, $request->file('file'));

            $message = "Imported {$import->imported} accounts. Skipped {$import->skipped}.";

            Log::info('[COA Import] Completed', [
                'imported' => $import->imported,
                'skipped'  => $import->skipped,
                'by'       => auth()->id(),
            ]);

            return redirect()->route('coa.index')
                ->with('success', $message)
                ->with('import_errors', $import->errors);

        } catch (\Exception $e) {
            Log::error('[COA Import] Failed', ['message' => $e->getMessage()]);
            return back()->with('error', 'Import failed: ' . $e->getMessage());
        }
    }

    public function downloadImportTemplate()
    {
        $headers = ['account_code', 'shoa_id', 'name', 'account_type', 'opening_balance', 'opening_date'];

        $filename = 'coa_import_template.csv';
        $handle = fopen('php://temp', 'w+');
        fputcsv($handle, $headers);
        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return response($content, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }
}