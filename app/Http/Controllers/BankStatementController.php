<?php

namespace App\Http\Controllers;

use App\Models\{BankStatement, ChartOfAccounts, Customer, Vendor};
use App\Services\BankStatementService;
use Illuminate\Http\Request;

/** Finance → Import Bank Statement (CSV / Excel / PDF read in the browser) → one receipt / payment voucher per line. */
class BankStatementController extends Controller
{
    public function __construct(private BankStatementService $service) {}

    private function guard(): void
    {
        $u = auth()->user();
        abort_unless($u && ($u->hasRole('superadmin') || $u->can('vouchers.create')), 403, 'You cannot import bank statements.');
    }

    public function index()
    {
        $this->guard();
        $imports = BankStatement::with('bankAccount', 'creator')->orderByDesc('id')->get();
        return view('bank_statements.index', compact('imports'));
    }

    public function create()
    {
        $this->guard();
        return view('bank_statements.create', [
            'banks' => ChartOfAccounts::whereIn('account_type', ['bank', 'cash'])->orderBy('account_type')->orderBy('account_code')->get(['id', 'account_code', 'name', 'account_type']),
            'accounts' => ChartOfAccounts::where('is_active', true)->orderBy('account_code')->get(['id', 'account_code', 'name']),
            'parties' => collect()->concat(Vendor::orderBy('name')->get(['id', 'name'])->map(fn($v) => ['id' => "vendor:{$v->id}", 'name' => 'Vendor · ' . $v->name]))
                ->concat(Customer::orderBy('name')->get(['id', 'name'])->map(fn($c) => ['id' => "customer:{$c->id}", 'name' => 'Customer · ' . $c->name]))->values(),
        ]);
    }

    public function prepare(Request $request)
    {
        $this->guard();
        $request->validate(['bank_account_id' => 'required|exists:chart_of_accounts,id', 'rows' => 'required|array|max:3000']);
        return response()->json(['rows' => $this->service->prepare((int) $request->bank_account_id, $request->rows)]);
    }

    public function store(Request $request)
    {
        $this->guard();
        $request->validate(['bank_account_id' => 'required|exists:chart_of_accounts,id', 'rows' => 'required|array|max:3000', 'file_name' => 'nullable|string|max:191']);
        try {
            $st = $this->service->import((int) $request->bank_account_id, $request->rows, $request->file_name, auth()->id());
            $msg = "{$st->import_no}: {$st->posted_count} line(s) posted" . ($st->lines_count > $st->posted_count ? ', ' . ($st->lines_count - $st->posted_count) . ' already in the books were skipped' : '') . '.';
            return $request->expectsJson() ? response()->json(['ok' => true, 'message' => $msg, 'url' => route('bank_statements.show', $st->id)])
                : redirect()->route('bank_statements.show', $st->id)->with('success', $msg);
        } catch (\Exception $e) {
            return $request->expectsJson() ? response()->json(['ok' => false, 'message' => $e->getMessage()], 422) : back()->with('error', $e->getMessage());
        }
    }

    public function show($id)
    {
        $this->guard();
        $st = BankStatement::with('bankAccount', 'creator', 'lines.account', 'lines.voucher')->findOrFail($id);
        return view('bank_statements.show', compact('st'));
    }

    public function destroy($id)
    {
        $this->guard();
        $st = BankStatement::findOrFail($id);
        $this->service->undo($st);
        return redirect()->route('bank_statements.index')->with('success', "{$st->import_no} undone — its vouchers were reversed.");
    }
}
