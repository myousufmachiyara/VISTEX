<?php

namespace App\Http\Controllers;

use App\Models\ChartOfAccounts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Finance → Accounts Dashboard: cash & bank balances (click → account statement), today / this month, receivables, payables, cheques due. */
class AccountsDashboardController extends Controller
{
    public function index()
    {
        abort_unless(ReportController::allowed('accounts'), 403, 'You do not have access to the accounts dashboard.');
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();
        $e = fn() => DB::table('voucher_entries as e')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')->whereNull('v.deleted_at');

        $accounts = ChartOfAccounts::whereIn('account_type', ['cash', 'bank'])->orderBy('account_type')->orderBy('account_code')->get();
        $sums = $e()->whereIn('e.account_id', $accounts->pluck('id')->all() ?: [0])->where('v.voucher_date', '<=', $today)->groupBy('e.account_id')
            ->selectRaw('e.account_id,
                SUM(e.debit) - SUM(e.credit) AS net,
                SUM(CASE WHEN v.voucher_date = ? THEN e.debit ELSE 0 END) AS in_today,
                SUM(CASE WHEN v.voucher_date = ? THEN e.credit ELSE 0 END) AS out_today,
                SUM(CASE WHEN v.voucher_date >= ? THEN e.debit ELSE 0 END) AS in_month,
                SUM(CASE WHEN v.voucher_date >= ? THEN e.credit ELSE 0 END) AS out_month,
                MAX(v.voucher_date) AS last_date', [$today, $today, $monthStart, $monthStart])
            ->get()->keyBy('account_id');
        $cards = $accounts->map(function ($a) use ($sums, $today, $monthStart) {
            $s = $sums[$a->id] ?? null;
            $open = (!$a->opening_date || $a->opening_date->toDateString() <= $today) ? (float) $a->opening_balance : 0;
            return (object) ['a' => $a, 'balance' => $open + (float) ($s->net ?? 0), 'in_today' => (float) ($s->in_today ?? 0), 'out_today' => (float) ($s->out_today ?? 0),
                'in_month' => (float) ($s->in_month ?? 0), 'out_month' => (float) ($s->out_month ?? 0), 'last' => $s->last_date ?? null,
                'url' => route('reports.show', ['group' => 'accounts', 'key' => 'cash_bank_book', 'account_id' => $a->id, 'from' => $monthStart, 'to' => $today])];
        });

        // receivable / payable from party-tagged entries plus party opening balances (same as the balances reports)
        $party = fn($type) => $e()->where('e.party_type', $type)->where('v.voucher_date', '<=', $today)->selectRaw('COALESCE(SUM(e.debit) - SUM(e.credit), 0) b')->value('b');
        $receivable = (float) $party('customer') + (float) \App\Models\Customer::get()->sum(fn($c) => (float) ($c->opening_balance_signed ?? 0));
        $payable = -((float) $party('vendor') + (float) \App\Models\Vendor::get()->sum(fn($v) => (float) ($v->opening_balance_signed ?? 0)));

        $cheques = collect();
        if (Schema::hasTable('pdc_cheques')) {
            $cheques = DB::table('pdc_cheques as c')->join('pdcs as p', 'p.id', '=', 'c.pdc_id')->whereNull('c.deleted_at')->whereNull('p.deleted_at')
                ->whereNotIn('c.status', ['Cleared', 'Bounced', 'Cancelled'])
                ->where(fn($q) => $q->whereNull('c.cheque_date')->where('p.due_date', '<=', now()->addDays(15)->toDateString())->orWhere('c.cheque_date', '<=', now()->addDays(15)->toDateString()))
                ->orderByRaw('COALESCE(c.cheque_date, p.due_date)')->limit(12)
                ->get(['p.id as pdc_id', 'p.pdc_no', 'p.party_type', 'p.party_id', 'c.amount', 'c.status', 'c.cheque_no', DB::raw('COALESCE(c.cheque_date, p.due_date) as due')]);
            $names = ['vendor' => \App\Models\Vendor::pluck('name', 'id'), 'customer' => \App\Models\Customer::pluck('name', 'id')];
            $cheques->each(fn($c) => $c->party = $names[$c->party_type][$c->party_id] ?? '');
        }

        $recent = \App\Models\Voucher::with('entries.account')->orderByDesc('voucher_date')->orderByDesc('id')->limit(10)->get();

        return view('accounts.dashboard', compact('cards', 'receivable', 'payable', 'cheques', 'recent', 'today', 'monthStart'));
    }
}
