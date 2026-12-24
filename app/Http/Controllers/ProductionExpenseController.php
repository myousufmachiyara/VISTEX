<?php

namespace App\Http\Controllers;

use App\Models\{ChartOfAccounts, JobProduction, ProductionExpense, Vendor};
use App\Services\ProductionExpenseService;
use Illuminate\Http\Request;

/** Production-order-wise expenses (with payable account and staff reference) and their list / summary. */
class ProductionExpenseController extends Controller
{
    public function __construct(private ProductionExpenseService $service) {}

    public static function canManage(): bool
    {
        $u = auth()->user();
        return $u && ($u->hasRole('superadmin') || $u->can('vouchers.create') || $u->can('production_orders.edit'));
    }

    private function rules(): array
    {
        return [
            'job_production_id'  => 'required|exists:job_productions,id',
            'expense_date'       => 'required|date',
            'expense_account_id' => 'required|exists:chart_of_accounts,id',
            'payable_account_id' => 'nullable|exists:chart_of_accounts,id',
            'vendor_id'          => 'nullable|exists:vendors,id',
            'staff_account_id'   => 'nullable|exists:chart_of_accounts,id',
            'amount'             => 'required|numeric|min:0.01',
            'ref_no'             => 'nullable|string|max:100',
            'description'        => 'nullable|string|max:500',
        ];
    }

    public function index(Request $request)
    {
        $q = ProductionExpense::with('production.job.customer', 'expenseAccount', 'payableAccount', 'staffAccount', 'vendor', 'creator')
            ->when($request->production_id, fn($q, $v) => $q->where('job_production_id', $v))
            ->when($request->staff_account_id, fn($q, $v) => $q->where('staff_account_id', $v))
            ->when($request->expense_account_id, fn($q, $v) => $q->where('expense_account_id', $v))
            ->when($request->from, fn($q, $v) => $q->where('expense_date', '>=', $v))
            ->when($request->to, fn($q, $v) => $q->where('expense_date', '<=', $v))
            ->orderByDesc('expense_date')->orderByDesc('id');
        $expenses = $q->get();
        return view('production_expenses.index', [
            'expenses' => $expenses,
            'byOrder' => $expenses->groupBy('job_production_id')->map(fn($g) => ['p' => $g->first()->production, 'total' => $g->sum('amount'), 'count' => $g->count()])->sortByDesc('total'),
            'productions' => JobProduction::with('job:id,job_no')->orderByDesc('id')->get(['id', 'production_no', 'job_id', 'status']),
            'staff' => ProductionExpense::staffAccounts(), 'expenseAccounts' => ProductionExpense::expenseAccounts(),
        ] + $this->formOptions());
    }

    public function formOptions(): array
    {
        return ['expenseAccounts' => ProductionExpense::expenseAccounts(), 'payableAccounts' => ProductionExpense::payableAccounts(),
            'staffAccounts' => ProductionExpense::staffAccounts(), 'vendors' => Vendor::orderBy('name')->get(['id', 'name']),
            'apId' => app(\App\Services\AccountMappingService::class)->accountId('accounts_payable')];
    }

    public function store(Request $request)
    {
        abort_unless(self::canManage(), 403, 'You cannot book production expenses.');
        $request->validate($this->rules());
        try {
            $e = $this->service->save(null, $request->all(), auth()->id());
            return back()->with('success', "Expense {$e->expense_no} of " . number_format($e->amount, 2) . ' booked.');
        } catch (\Exception $ex) {
            return back()->withInput()->with('error', $ex->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        abort_unless(self::canManage(), 403, 'You cannot change production expenses.');
        $e = ProductionExpense::findOrFail($id);
        $request->validate($this->rules());
        try {
            $e = $this->service->save($e, $request->all(), auth()->id());
            return back()->with('success', "Expense {$e->expense_no} updated.");
        } catch (\Exception $ex) {
            return back()->withInput()->with('error', $ex->getMessage());
        }
    }

    public function destroy($id)
    {
        abort_unless(self::canManage(), 403, 'You cannot delete production expenses.');
        $e = ProductionExpense::findOrFail($id);
        $this->service->delete($e, auth()->id());
        return back()->with('success', "Expense {$e->expense_no} deleted and its voucher reversed.");
    }
}
