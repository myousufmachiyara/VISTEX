<?php

namespace App\Services\Reports;

use App\Models\{Broker, Customer, Vendor};
use App\Services\StatementService;
use Illuminate\Support\Facades\DB;

/**
 * Accounting reports, built from posted vouchers (voucher_entries) and the chart of accounts.
 *
 * Accounts are classified by their Head of Account: 1 Assets, 2 Liabilities, 3 Equity, 4 Revenue, 5 Expenses.
 * An account's "Opening Balance" in the chart of accounts is a debit balance when positive, credit when negative
 * (as on the Chart of Accounts page). A party's opening balance comes from the customer / vendor master.
 *
 * Rows may carry: _style (head | sub | total | grand) for layout, _nototal to leave them out of column totals.
 */
class AccountsReports extends BaseReports
{
    private const HEADS = [1 => 'Assets', 2 => 'Liabilities', 3 => 'Equity', 4 => 'Revenue', 5 => 'Expenses'];
    private const COST_OF_SALES = ['cogs', 'service_cost'];

    /** The account type decides where an account is reported; an unknown type falls back to its sub-head's head. */
    private const TYPE_CLASS = [
        'cash' => 1, 'bank' => 1, 'receivable' => 1, 'customer' => 1, 'inventory' => 1, 'inventory_transit' => 1, 'yarn_in_process' => 1,
        'tax_receivable' => 1, 'cheques_in_hand' => 1, 'advance' => 1, 'staff' => 1, 'fixed_asset' => 1, 'asset' => 1,
        'payable' => 2, 'vendor' => 2, 'liability' => 2, 'loan' => 2, 'tax_payable' => 2, 'customer_advance' => 2,
        'equity' => 3, 'drawings' => 3, 'retained_earnings' => 3,
        'revenue' => 4, 'sales' => 4, 'revenue_contra' => 4, 'other_income' => 4,
        'cogs' => 5, 'expenses' => 5, 'expense' => 5, 'service_cost' => 5, 'freight' => 5, 'sampling' => 5, 'packaging' => 5,
    ];

    public static function group(): string { return 'accounts'; }
    public static function title(): string { return 'Accounting Reports'; }

    public static function catalog(): array
    {
        return [
            'trial_balance'     => ['title' => 'Trial Balance',                'filter' => 'range', 'inputs' => [],
                'desc' => 'Every account under its head and sub-head: opening, debits and credits in the period, closing.'],
            'profit_loss'       => ['title' => 'Profit & Loss Statement',      'filter' => 'range', 'inputs' => [],
                'desc' => 'Sales, returns, cost of sales, gross profit, expenses by sub-head and net profit — with the previous period beside it.'],
            'balance_sheet'     => ['title' => 'Balance Sheet',                'filter' => 'asof',  'inputs' => [],
                'desc' => 'Assets, liabilities and equity on a date, with profit to date, by sub-head.'],
            'general_ledger'    => ['title' => 'General Ledger',               'filter' => 'range', 'inputs' => ['account'],
                'desc' => 'Every entry of an account (or of all accounts) with opposite account, party, ref no., remarks and running balance.'],
            'cash_bank_book'    => ['title' => 'Cash & Bank Book',             'filter' => 'range', 'inputs' => ['cash_account'],
                'desc' => 'Receipts and payments of each cash / bank account. Pick an account for its day-by-day book.'],
            'day_book'          => ['title' => 'Day Book / Voucher Register',  'filter' => 'range', 'inputs' => ['voucher_type'],
                'desc' => 'All vouchers posted in the period, line by line — manual and system vouchers.'],
            'party_ledger'      => ['title' => 'Party Ledger',                 'filter' => 'range', 'inputs' => ['party', 'job'],
                'desc' => 'Customer, vendor or broker account: opening, every voucher line, running balance. Pick a job (customer order) to see only its invoices, credit notes and receipts.'],
            'customer_balances' => ['title' => 'Customer Balances (Receivables)', 'filter' => 'asof', 'inputs' => [],
                'desc' => 'What each customer owes on a date: opening, total debits, total credits, balance, last activity.'],
            'vendor_balances'   => ['title' => 'Vendor Balances (Payables)',   'filter' => 'asof',  'inputs' => [],
                'desc' => 'What we owe each vendor / mill on a date: opening, total debits, total credits, balance.'],
            'customer_aging'    => ['title' => 'Receivables Aging (Ledger)',   'filter' => 'asof',  'inputs' => [],
                'desc' => 'Customer balances split by age (0–30, 31–60, 61–90, 91–180, 180+ days), payments set against the oldest first.'],
            'vendor_aging'      => ['title' => 'Payables Aging (Ledger)',      'filter' => 'asof',  'inputs' => [],
                'desc' => 'Vendor balances split by age, payments set against the oldest bills first.'],
            'monthly_summary'   => ['title' => 'Income & Expense by Month',    'filter' => 'range', 'inputs' => [],
                'desc' => 'Every revenue and expense account month by month, with net profit per month.'],
        ];
    }

    public function run(string $key, array $f): array
    {
        return match ($key) {
            'trial_balance'     => $this->trialBalance($f),
            'profit_loss'       => $this->profitLoss($f),
            'balance_sheet'     => $this->balanceSheet($f),
            'general_ledger'    => $this->ledger($f, $f['account_id'] ?? null, false),
            'cash_bank_book'    => $this->cashBankBook($f),
            'day_book'          => $this->dayBook($f),
            'party_ledger'      => $this->partyLedger($f),
            'customer_balances' => $this->partyBalances($f, 'customer'),
            'vendor_balances'   => $this->partyBalances($f, 'vendor'),
            'customer_aging'    => $this->aging($f, 'customer'),
            'vendor_aging'      => $this->aging($f, 'vendor'),
            'monthly_summary'   => $this->monthly($f),
        };
    }

    // ── shared ──────────────────────────────────────────────────────

    /** All accounts with their head / sub-head, in chart order. */
    private function accounts()
    {
        return DB::table('chart_of_accounts as a')
            ->join('sub_head_of_accounts as s', 's.id', '=', 'a.shoa_id')
            ->leftJoin('head_of_accounts as h', 'h.id', '=', 's.hoa_id')
            ->whereNull('a.deleted_at')
            ->orderBy('s.name')->orderBy('a.account_code')
            ->get(['a.id', 'a.account_code', 'a.name', 'a.account_type', 'a.opening_balance', 'a.opening_date', 'a.shoa_id',
                   's.name as sub_head', 's.hoa_id', 'h.name as head'])
            ->each(function ($a) {
                $a->cls = self::TYPE_CLASS[$a->account_type] ?? (int) $a->hoa_id;
                // an account filed under another head's sub-head (e.g. a revenue account under "Loans") is shown under its own type
                if ($a->cls !== (int) $a->hoa_id) $a->sub_head = self::HEADS[$a->cls] ?? $a->sub_head;
            })
            ->sortBy(fn($a) => sprintf('%d|%s|%s', $a->cls, $a->sub_head, $a->account_code))->values();
    }

    private function entries()
    {
        return DB::table('voucher_entries as e')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')->whereNull('v.deleted_at');
    }

    /** account_id => [d, c] of entries matching the date window. */
    private function sums(?string $from, ?string $to, bool $before = false): array
    {
        return $this->entries()
            ->when($before && $from, fn($q) => $q->where('v.voucher_date', '<', $from))
            ->when(!$before && $from, fn($q) => $q->where('v.voucher_date', '>=', $from))
            ->when(!$before && $to, fn($q) => $q->where('v.voucher_date', '<=', $to))
            ->groupBy('e.account_id')
            ->selectRaw('e.account_id, COALESCE(SUM(e.debit),0) d, COALESCE(SUM(e.credit),0) c')
            ->get()->keyBy('account_id')->map(fn($r) => [(float) $r->d, (float) $r->c])->all();
    }

    /** The chart-of-accounts opening balance counts from its opening date (no date = always). */
    private function coaOpening($a, string $upTo): float
    {
        if ($a->opening_date && $a->opening_date > $upTo) return 0.0;
        return (float) $a->opening_balance;
    }

    private function link(string $key, array $params): string
    {
        return route('reports.show', array_merge(['group' => 'accounts', 'key' => $key], $params));
    }

    private static function side(float $bal): string
    {
        return abs($bal) < 0.005 ? '' : ($bal > 0 ? 'Dr' : 'Cr');
    }

    private function period(array $f): string
    {
        return date('d-M-Y', strtotime($f['from'])) . ' to ' . date('d-M-Y', strtotime($f['to']));
    }

    // ── Trial balance ───────────────────────────────────────────────

    private function trialBalance(array $f): array
    {
        $cols = [self::col('code', 'Code'), self::col('account', 'Account', 'link'),
            self::col('op_dr', 'Opening Dr', 'money', true), self::col('op_cr', 'Opening Cr', 'money', true),
            self::col('dr', 'Debit', 'money', true), self::col('cr', 'Credit', 'money', true),
            self::col('cl_dr', 'Closing Dr', 'money', true), self::col('cl_cr', 'Closing Cr', 'money', true)];

        $before = $this->sums($f['from'], null, true);
        $during = $this->sums($f['from'], $f['to']);
        $rows = []; $grand = array_fill_keys(['op_dr', 'op_cr', 'dr', 'cr', 'cl_dr', 'cl_cr'], 0.0);

        foreach ($this->accounts()->groupBy('cls') as $hoa => $byHead) {
            $headRows = []; $headSum = array_fill_keys(array_keys($grand), 0.0);
            foreach ($byHead->groupBy('sub_head') as $sub => $accs) {
                $subRows = []; $subSum = array_fill_keys(array_keys($grand), 0.0);
                foreach ($accs as $a) {
                    $op = $this->coaOpening($a, $f['to']) + ($before[$a->id][0] ?? 0) - ($before[$a->id][1] ?? 0);
                    [$d, $c] = $during[$a->id] ?? [0.0, 0.0];
                    if (abs($op) < 0.005 && $d == 0 && $c == 0) continue;
                    $cl = $op + $d - $c;
                    $r = ['op_dr' => max($op, 0), 'op_cr' => max(-$op, 0), 'dr' => $d, 'cr' => $c, 'cl_dr' => max($cl, 0), 'cl_cr' => max(-$cl, 0)];
                    foreach ($r as $k => $v) $subSum[$k] += $v;
                    $subRows[] = ['code' => $a->account_code, 'account' => '    ' . $a->name,
                        'account_link' => $this->link('general_ledger', ['account_id' => $a->id, 'from' => $f['from'], 'to' => $f['to']])] + $r;
                }
                if (!$subRows) continue;
                $headRows[] = ['code' => '', 'account' => '  ' . $sub, '_style' => 'sub-head', '_nototal' => true];
                array_push($headRows, ...$subRows);
                $headRows[] = ['code' => '', 'account' => '  Total ' . $sub, '_style' => 'sub', '_nototal' => true] + $subSum;
                foreach ($subSum as $k => $v) $headSum[$k] += $v;
            }
            if (!$headRows) continue;
            $rows[] = ['code' => '', 'account' => strtoupper(self::HEADS[$hoa] ?? ($byHead->first()->head ?? 'Other')), '_style' => 'head', '_nototal' => true];
            array_push($rows, ...$headRows);
            $rows[] = ['code' => '', 'account' => 'Total ' . (self::HEADS[$hoa] ?? 'Other'), '_style' => 'total', '_nototal' => true] + $headSum;
            foreach ($headSum as $k => $v) $grand[$k] += $v;
        }

        $notes = ['Period ' . $this->period($f) . '. Click an account for its ledger.'];
        $diff = round($grand['cl_dr'] - $grand['cl_cr'], 2);
        if (abs($diff) >= 0.01) {
            $notes[] = 'Closing debits and credits differ by ' . number_format($diff, 2)
                . ' — the opening balances entered in the Chart of Accounts do not balance (vouchers always do).';
        }
        return ['columns' => $cols, 'rows' => $rows, 'notes' => $notes];
    }

    // ── Profit & loss ───────────────────────────────────────────────

    private function profitLoss(array $f): array
    {
        $days = (strtotime($f['to']) - strtotime($f['from'])) / 86400;
        $pTo = date('Y-m-d', strtotime($f['from'] . ' -1 day'));
        $pFrom = date('Y-m-d', strtotime($pTo . ' -' . (int) $days . ' days'));
        $cur = $this->sums($f['from'], $f['to']);
        $prev = $this->sums($pFrom, $pTo);

        $accs = $this->accounts()->whereIn('cls', [4, 5]);
        // revenue: credit − debit; expense: debit − credit
        $amt = fn($a, $s) => $a->cls == 4 ? (($s[$a->id][1] ?? 0) - ($s[$a->id][0] ?? 0)) : (($s[$a->id][0] ?? 0) - ($s[$a->id][1] ?? 0));

        $sales   = $accs->filter(fn($a) => $a->cls == 4 && !in_array($a->account_type, ['revenue_contra', 'other_income']));
        $returns = $accs->filter(fn($a) => $a->cls == 4 && $a->account_type === 'revenue_contra');
        $other   = $accs->filter(fn($a) => $a->cls == 4 && $a->account_type === 'other_income');
        $cos     = $accs->filter(fn($a) => $a->cls == 5 && in_array($a->account_type, self::COST_OF_SALES));
        $exp     = $accs->filter(fn($a) => $a->cls == 5 && !in_array($a->account_type, self::COST_OF_SALES));

        $tot = fn($list, $s) => $list->sum(fn($a) => $amt($a, $s));
        $netSales = $tot($sales, $cur) + $tot($returns, $cur);     // returns are debit balances → negative here
        $netSalesP = $tot($sales, $prev) + $tot($returns, $prev);
        $pct = fn($v) => abs($netSales) > 0.005 ? round($v / $netSales * 100, 2) : null;

        $rows = [];
        $line = function ($a, $sign = 1) use (&$rows, $amt, $cur, $prev, $pct, $f) {
            $c = $sign * $amt($a, $cur); $p = $sign * $amt($a, $prev);
            if (abs($c) < 0.005 && abs($p) < 0.005) return;
            $rows[] = ['code' => $a->account_code, 'item' => '    ' . $a->name, 'amount' => $c, 'prev' => $p, 'pct' => $pct($c),
                'item_link' => $this->link('general_ledger', ['account_id' => $a->id, 'from' => $f['from'], 'to' => $f['to']])];
        };
        $heading = function ($t) use (&$rows) { $rows[] = ['code' => '', 'item' => $t, '_style' => 'head']; };
        $sub = function ($t, $c, $p, $style = 'sub') use (&$rows, $pct) { $rows[] = ['code' => '', 'item' => $t, 'amount' => $c, 'prev' => $p, 'pct' => $pct($c), '_style' => $style]; };

        $heading('SALES / REVENUE');
        foreach ($sales as $a) $line($a);
        if ($returns->isNotEmpty()) {
            $rows[] = ['code' => '', 'item' => '  Less: Sales returns & discounts', '_style' => 'sub-head'];
            foreach ($returns as $a) $line($a);
        }
        $sub('Net Sales', $netSales, $netSalesP, 'total');

        $heading('COST OF SALES');
        foreach ($cos as $a) $line($a);
        $cosC = $tot($cos, $cur); $cosP = $tot($cos, $prev);
        $sub('Total Cost of Sales', $cosC, $cosP);
        $sub('GROSS PROFIT', $netSales - $cosC, $netSalesP - $cosP, 'total');

        $heading('OPERATING EXPENSES');
        foreach ($exp->groupBy('sub_head') as $sh => $list) {
            if ($list->every(fn($a) => abs($amt($a, $cur)) < 0.005 && abs($amt($a, $prev)) < 0.005)) continue;
            $rows[] = ['code' => '', 'item' => '  ' . $sh, '_style' => 'sub-head'];
            foreach ($list as $a) $line($a);
        }
        $expC = $tot($exp, $cur); $expP = $tot($exp, $prev);
        $sub('Total Operating Expenses', $expC, $expP);
        $sub('OPERATING PROFIT', $netSales - $cosC - $expC, $netSalesP - $cosP - $expP, 'total');

        $oC = $tot($other, $cur); $oP = $tot($other, $prev);
        if ($other->isNotEmpty()) {
            $heading('OTHER INCOME / (EXPENSE)');
            foreach ($other as $a) $line($a);
            $sub('Total Other Income', $oC, $oP);
        }
        $net = $netSales - $cosC - $expC + $oC; $netP = $netSalesP - $cosP - $expP + $oP;
        $sub($net >= 0 ? 'NET PROFIT' : 'NET LOSS', $net, $netP, 'grand');

        foreach ($rows as &$r) $r['_nototal'] = true;
        return [
            'columns' => [self::col('code', 'Code'), self::col('item', 'Particulars', 'link'), self::col('amount', 'This period', 'money'),
                self::col('prev', 'Previous period', 'money'), self::col('pct', '% of net sales', 'rate')],
            'rows' => $rows,
            'notes' => ['This period ' . $this->period($f) . '; previous period ' . date('d-M-Y', strtotime($pFrom)) . ' to ' . date('d-M-Y', strtotime($pTo)) . '.',
                'Cost of sales = accounts of type Cost of Goods Sold and Service Cost; other income = accounts of type Other Income.'],
        ];
    }

    // ── Balance sheet ───────────────────────────────────────────────

    private function balanceSheet(array $f): array
    {
        $asof = $f['asof'];
        $s = $this->sums(null, $asof);
        $bal = fn($a) => $this->coaOpening($a, $asof) + ($s[$a->id][0] ?? 0) - ($s[$a->id][1] ?? 0); // debit-positive
        $accs = $this->accounts();
        $rows = []; $totals = [];

        foreach ([1 => 1, 2 => -1, 3 => -1] as $hoa => $sign) {
            $rows[] = ['code' => '', 'item' => strtoupper(self::HEADS[$hoa]), '_style' => 'head'];
            $total = 0.0;
            foreach ($accs->where('cls', $hoa)->groupBy('sub_head') as $sh => $list) {
                $lines = [];
                foreach ($list as $a) {
                    $v = $sign * $bal($a);
                    if (abs($v) < 0.005) continue;
                    $lines[] = ['code' => $a->account_code, 'item' => '    ' . $a->name, 'amount' => $v,
                        'item_link' => $this->link('general_ledger', ['account_id' => $a->id, 'from' => date('Y-01-01', strtotime($asof)), 'to' => $asof])];
                }
                if (!$lines) continue;
                $rows[] = ['code' => '', 'item' => '  ' . $sh, '_style' => 'sub-head'];
                array_push($rows, ...$lines);
                $sum = array_sum(array_column($lines, 'amount'));
                $rows[] = ['code' => '', 'item' => '  Total ' . $sh, 'amount' => $sum, '_style' => 'sub'];
                $total += $sum;
            }
            if ($hoa === 3) {
                // revenue − expenses to date (incl. their opening balances) is the profit not yet closed to equity
                $pl = -$accs->whereIn('cls', [4, 5])->sum(fn($a) => $bal($a));
                $rows[] = ['code' => '', 'item' => '    Profit / (loss) to date', 'amount' => $pl,
                    'item_link' => $this->link('profit_loss', ['from' => date('Y-01-01', strtotime($asof)), 'to' => $asof])];
                $total += $pl;
            }
            $totals[$hoa] = $total;
            $rows[] = ['code' => '', 'item' => 'TOTAL ' . strtoupper(self::HEADS[$hoa]), 'amount' => $total, '_style' => 'total'];
        }
        $rows[] = ['code' => '', 'item' => 'TOTAL LIABILITIES & EQUITY', 'amount' => $totals[2] + $totals[3], '_style' => 'grand'];
        $diff = round($totals[1] - $totals[2] - $totals[3], 2);
        $notes = ['As on ' . date('d-M-Y', strtotime($asof)) . '. Liabilities and equity are shown as positive when they are credit balances.'];
        if (abs($diff) >= 0.01) {
            $rows[] = ['code' => '', 'item' => 'Difference (opening balances not balanced)', 'amount' => $diff, '_style' => 'sub'];
            $notes[] = 'Assets and liabilities + equity differ by ' . number_format($diff, 2)
                . ' — the opening balances in the Chart of Accounts do not balance. Enter the matching owner\'s equity / opening balance.';
        }
        foreach ($rows as &$r) $r['_nototal'] = true;
        return ['columns' => [self::col('code', 'Code'), self::col('item', 'Particulars', 'link'), self::col('amount', 'Amount', 'money')],
            'rows' => $rows, 'notes' => $notes];
    }

    // ── General ledger / cash book ──────────────────────────────────

    private function ledgerColumns(bool $withContra = true): array
    {
        return array_values(array_filter([
            self::col('date', 'Date', 'date'), self::col('voucher', 'Voucher'), self::col('vtype', 'Type'), self::col('document', 'Document'),
            $withContra ? self::col('against', 'Against Account') : null, self::col('party', 'Party'), self::col('ref_no', 'Ref No.'),
            self::col('narration', 'Narration / Remarks'), self::col('debit', 'Debit', 'money', true), self::col('credit', 'Credit', 'money', true),
            self::col('balance', 'Balance', 'money'), self::col('side', 'Dr/Cr'),
        ]));
    }

    /** Ledger lines of accounts for a period; one block per account (opening, entries, closing). */
    private function ledger(array $f, $accountId, bool $cashOnly): array
    {
        $accs = $this->accounts()->keyBy('id');
        $ids = $accountId ? [(int) $accountId] : null;
        if ($cashOnly && !$ids) $ids = $accs->filter(fn($a) => in_array($a->account_type, ['cash', 'bank']))->keys()->all();

        $lines = $this->entries()
            ->leftJoin('customers as cu', fn($j) => $j->on('cu.id', '=', 'e.party_id')->where('e.party_type', 'customer'))
            ->leftJoin('vendors as ve', fn($j) => $j->on('ve.id', '=', 'e.party_id')->where('e.party_type', 'vendor'))
            ->whereBetween('v.voucher_date', [$f['from'], $f['to']])
            ->when($ids, fn($q) => $q->whereIn('e.account_id', $ids))
            ->orderBy('v.voucher_date')->orderBy('v.id')->orderBy('e.id')
            ->get(['e.id', 'e.account_id', 'e.debit', 'e.credit', 'e.narration as remarks', 'e.ref_no', 'e.party_type', 'e.party_id',
                   'v.id as voucher_id', 'v.voucher_no', 'v.type', 'v.voucher_date', 'v.narration', 'v.reference_type', 'v.reference_id',
                   DB::raw('COALESCE(cu.name, ve.name) as party_name')]);

        // the other side of each voucher (for "Against Account")
        $other = $this->entries()->whereIn('e.voucher_id', $lines->pluck('voucher_id')->unique()->values()->all() ?: [0])
            ->get(['e.voucher_id', 'e.account_id', 'e.debit', 'e.credit'])->groupBy('voucher_id');
        $docs = []; $st = app(StatementService::class);

        $before = $this->sums($f['from'], null, true);
        $blockIds = $ids ?? $lines->pluck('account_id')->unique()->sort(fn($a, $b) => strcmp($accs[$a]->account_code ?? '', $accs[$b]->account_code ?? ''))->values()->all();
        $rows = [];
        foreach ($blockIds as $aid) {
            $a = $accs[$aid] ?? null;
            if (!$a) continue;
            $mine = $lines->where('account_id', $aid);
            $open = $this->coaOpening($a, $f['to']) + ($before[$aid][0] ?? 0) - ($before[$aid][1] ?? 0);
            if (!$accountId && $mine->isEmpty() && abs($open) < 0.005) continue;
            if (!$accountId) $rows[] = ['date' => null, 'voucher' => $a->account_code . ' — ' . $a->name, '_style' => 'head', '_nototal' => true];
            $rows[] = ['date' => $f['from'], 'narration' => 'Opening balance', 'balance' => abs($open), 'side' => self::side($open), '_style' => 'sub', '_nototal' => true];
            $run = $open; $d = 0; $c = 0;
            foreach ($mine as $l) {
                $run += (float) $l->debit - (float) $l->credit; $d += (float) $l->debit; $c += (float) $l->credit;
                $mineSide = (float) $l->debit > 0 ? 'debit' : 'credit';
                $against = collect($other[$l->voucher_id] ?? [])->filter(fn($o) => $o->account_id != $aid && (float) $o->{$mineSide === 'debit' ? 'credit' : 'debit'} > 0)
                    ->pluck('account_id')->unique()->map(fn($id) => $accs[$id]->name ?? '')->implode(', ');
                $key = $l->reference_type . '#' . $l->reference_id;
                $docs[$key] ??= $l->reference_type ? ($st->documentNo($l->reference_type, $l->reference_id) ?? $l->reference_type) : '';
                $rows[] = ['date' => $l->voucher_date, 'voucher' => $l->voucher_no, 'vtype' => ucfirst($l->type), 'document' => $docs[$key],
                    'against' => $against, 'party' => $l->party_name, 'ref_no' => $l->ref_no,
                    'narration' => trim(implode(' — ', array_filter([$l->narration, $l->remarks]))),
                    'debit' => (float) $l->debit ?: null, 'credit' => (float) $l->credit ?: null, 'balance' => abs($run), 'side' => self::side($run)];
            }
            $rows[] = ['date' => $f['to'], 'narration' => 'Closing balance (period totals)', 'debit' => $d, 'credit' => $c,
                'balance' => abs($run), 'side' => self::side($run), '_style' => 'total', '_nototal' => true];
        }

        $notes = ['Period ' . $this->period($f) . '.'];
        if ($accountId && isset($accs[$accountId])) array_unshift($notes, 'Account: ' . $accs[$accountId]->account_code . ' — ' . $accs[$accountId]->name
            . ' (' . ($accs[$accountId]->sub_head ?? '') . ')');
        elseif (!$cashOnly) $notes[] = 'All accounts with activity. Pick an account above to see only that one.';
        return ['columns' => $this->ledgerColumns(), 'rows' => $rows, 'notes' => $notes];
    }

    private function cashBankBook(array $f): array
    {
        if (!empty($f['account_id'])) return $this->ledger($f, $f['account_id'], true);

        $accs = $this->accounts()->filter(fn($a) => in_array($a->account_type, ['cash', 'bank']));
        $before = $this->sums($f['from'], null, true); $during = $this->sums($f['from'], $f['to']);
        $rows = [];
        foreach ($accs as $a) {
            $open = $this->coaOpening($a, $f['to']) + ($before[$a->id][0] ?? 0) - ($before[$a->id][1] ?? 0);
            [$d, $c] = $during[$a->id] ?? [0.0, 0.0];
            $rows[] = ['code' => $a->account_code, 'account' => $a->name, 'type' => ucfirst($a->account_type), 'opening' => $open,
                'receipts' => $d, 'payments' => $c, 'closing' => $open + $d - $c,
                'account_link' => $this->link('cash_bank_book', ['account_id' => $a->id, 'from' => $f['from'], 'to' => $f['to']])];
        }
        return ['columns' => [self::col('code', 'Code'), self::col('account', 'Account', 'link'), self::col('type', 'Type'),
                self::col('opening', 'Opening', 'money', true), self::col('receipts', 'Receipts (Dr)', 'money', true),
                self::col('payments', 'Payments (Cr)', 'money', true), self::col('closing', 'Closing', 'money', true)],
            'rows' => $rows, 'notes' => ['Period ' . $this->period($f) . '. Click an account (or pick it above) for its day-by-day book. Negative = overdrawn / credit.']];
    }

    // ── Day book ────────────────────────────────────────────────────

    private function dayBook(array $f): array
    {
        $lines = $this->entries()
            ->join('chart_of_accounts as a', 'a.id', '=', 'e.account_id')
            ->leftJoin('customers as cu', fn($j) => $j->on('cu.id', '=', 'e.party_id')->where('e.party_type', 'customer'))
            ->leftJoin('vendors as ve', fn($j) => $j->on('ve.id', '=', 'e.party_id')->where('e.party_type', 'vendor'))
            ->whereBetween('v.voucher_date', [$f['from'], $f['to']])
            ->when($f['voucher_type'] ?? null, fn($q, $t) => $q->where('v.type', $t))
            ->orderBy('v.voucher_date')->orderBy('v.id')->orderByDesc('e.debit')->orderBy('e.id')
            ->get(['v.id as vid', 'v.voucher_date', 'v.voucher_no', 'v.type', 'v.narration', 'v.reference_type', 'v.reference_id',
                   'a.account_code', 'a.name as account', 'e.debit', 'e.credit', 'e.narration as remarks', 'e.ref_no', DB::raw('COALESCE(cu.name, ve.name) as party')]);
        $st = app(StatementService::class); $docs = []; $rows = []; $last = null;
        foreach ($lines as $l) {
            $first = $l->vid !== $last; $last = $l->vid;
            $key = $l->reference_type . '#' . $l->reference_id;
            $docs[$key] ??= $l->reference_type ? ($st->documentNo($l->reference_type, $l->reference_id) ?? $l->reference_type) : '';
            $rows[] = ['date' => $first ? $l->voucher_date : null, 'voucher' => $first ? $l->voucher_no : '', 'vtype' => $first ? ucfirst($l->type) : '',
                'document' => $first ? $docs[$key] : '', 'account' => $l->account_code . ' — ' . $l->account, 'party' => $l->party, 'ref_no' => $l->ref_no,
                'narration' => trim(implode(' — ', array_filter([$first ? $l->narration : null, $l->remarks]))),
                'debit' => (float) $l->debit ?: null, 'credit' => (float) $l->credit ?: null];
        }
        return ['columns' => [self::col('date', 'Date', 'date'), self::col('voucher', 'Voucher'), self::col('vtype', 'Type'), self::col('document', 'Document'),
                self::col('account', 'Account'), self::col('party', 'Party'), self::col('ref_no', 'Ref No.'), self::col('narration', 'Narration / Remarks'),
                self::col('debit', 'Debit', 'money', true), self::col('credit', 'Credit', 'money', true)],
            'rows' => $rows, 'notes' => ['Period ' . $this->period($f) . ' · ' . $lines->pluck('vid')->unique()->count() . ' voucher(s).']];
    }

    // ── Parties ─────────────────────────────────────────────────────

    public static function partyModel(string $type)
    {
        return match ($type) { 'customer' => Customer::class, 'vendor' => Vendor::class, 'broker' => Broker::class, default => null };
    }

    private function partyOpening($party): float
    {
        return $party && isset($party->opening_balance) && method_exists($party, 'getOpeningBalanceSignedAttribute') ? (float) $party->opening_balance_signed : 0.0;
    }

    private function partyLedger(array $f): array
    {
        $cols = [self::col('date', 'Date', 'date'), self::col('voucher', 'Voucher'), self::col('vtype', 'Type'), self::col('document', 'Document'),
            self::col('account', 'Account'), self::col('ref_no', 'Ref No.'), self::col('narration', 'Narration / Remarks'),
            self::col('debit', 'Debit', 'money', true), self::col('credit', 'Credit', 'money', true), self::col('balance', 'Balance', 'money'), self::col('side', 'Dr/Cr')];
        [$type, $id] = array_pad(explode(':', (string) ($f['party'] ?? '')), 2, null);
        $job = !empty($f['job_id']) ? \App\Models\Job::find($f['job_id']) : null;
        if ($job && (!$type || $type === 'customer')) { $type = 'customer'; $id = $job->customer_id; }   // a job belongs to one customer
        elseif ($job) $job = null;                                                                          // jobs are for customers only
        $model = $type ? self::partyModel($type) : null;
        $party = $model && $id ? $model::find($id) : null;
        if (!$party) return ['columns' => $cols, 'rows' => [], 'notes' => ['Pick a customer, vendor or broker (or a job) above.']];
        if ($job) return $this->jobLedger($f, $cols, $party, $job);

        $base = fn() => $this->entries()->where('e.party_type', $type)->where('e.party_id', $party->id);
        $open = $this->partyOpening($party) + (float) $base()->where('v.voucher_date', '<', $f['from'])->selectRaw('COALESCE(SUM(e.debit) - SUM(e.credit), 0) b')->value('b');
        $lines = $base()->join('chart_of_accounts as a', 'a.id', '=', 'e.account_id')->whereBetween('v.voucher_date', [$f['from'], $f['to']])
            ->orderBy('v.voucher_date')->orderBy('v.id')->orderBy('e.id')
            ->get(['v.voucher_date', 'v.voucher_no', 'v.type', 'v.narration', 'v.reference_type', 'v.reference_id', 'a.name as account',
                   'e.debit', 'e.credit', 'e.narration as remarks', 'e.ref_no']);
        $st = app(StatementService::class);
        $rows = [['date' => $f['from'], 'narration' => 'Opening balance', 'balance' => abs($open), 'side' => self::side($open), '_style' => 'sub', '_nototal' => true]];
        $run = $open;
        foreach ($lines as $l) {
            $run += (float) $l->debit - (float) $l->credit;
            $rows[] = ['date' => $l->voucher_date, 'voucher' => $l->voucher_no, 'vtype' => ucfirst($l->type),
                'document' => $l->reference_type ? ($st->documentNo($l->reference_type, $l->reference_id) ?? $l->reference_type) : '',
                'account' => $l->account, 'ref_no' => $l->ref_no, 'narration' => trim(implode(' — ', array_filter([$l->narration, $l->remarks]))),
                'debit' => (float) $l->debit ?: null, 'credit' => (float) $l->credit ?: null, 'balance' => abs($run), 'side' => self::side($run)];
        }
        $rows[] = ['date' => $f['to'], 'narration' => 'Closing balance', 'balance' => abs($run), 'side' => self::side($run), '_style' => 'total', '_nototal' => true];
        $who = $type === 'customer' ? ($run >= 0 ? 'receivable from the customer' : 'advance from the customer') : ($run <= 0 ? 'payable to the ' . $type : 'advance paid to the ' . $type);
        return ['columns' => $cols, 'rows' => $rows,
            'notes' => [ucfirst($type) . ': ' . $party->name . '. Period ' . $this->period($f) . '. Closing ' . number_format(abs($run), 2) . ' ' . self::side($run) . " ({$who})."]];
    }

    /** One customer order's own lines: its invoices, credit notes on them and the receipt amounts set against them. */
    private function jobLedger(array $f, array $cols, $customer, $job): array
    {
        $inv = DB::table('customer_invoices')->where('job_id', $job->id)->pluck('id')->all() ?: [0];
        $notes = DB::table('customer_credit_notes')->whereIn('customer_invoice_id', $inv)->pluck('id')->all() ?: [0];
        $ar = fn($refType, $ids) => $this->entries()->join('chart_of_accounts as a', 'a.id', '=', 'e.account_id')
            ->where('v.reference_type', $refType)->whereIn('v.reference_id', $ids)->where('e.party_type', 'customer')->where('e.party_id', $customer->id)
            ->get(['v.voucher_date', 'v.voucher_no', 'v.type', 'v.narration', 'v.reference_type', 'v.reference_id', 'a.name as account', 'e.debit', 'e.credit', 'e.narration as remarks', 'e.ref_no']);
        $lines = $ar('CustomerInvoice', $inv)->concat($ar('CustomerCreditNote', $notes));
        // receipts: only the part allocated to this job's invoices, at the invoice's booked rate (what it cleared from the receivable)
        $alloc = DB::table('customer_receipt_allocations as al')->join('customer_receipts as r', 'r.id', '=', 'al.customer_receipt_id')
            ->join('customer_invoices as i', 'i.id', '=', 'al.customer_invoice_id')->whereIn('al.customer_invoice_id', $inv)
            ->get(['r.id', 'r.receipt_no', 'r.receipt_date', 'r.reference', 'r.amount_pkr', 'i.invoice_no', DB::raw('al.amount * i.exchange_rate as pkr')]);
        $rv = $this->entries()->where('v.reference_type', 'CustomerReceipt')->whereIn('v.reference_id', $alloc->pluck('id')->all() ?: [0])->pluck('v.voucher_no', 'v.reference_id');
        foreach ($alloc as $a) {
            $lines->push((object) ['voucher_date' => $a->receipt_date, 'voucher_no' => $rv[$a->id] ?? $a->receipt_no, 'type' => 'receipt', 'narration' => "Receipt {$a->receipt_no} against {$a->invoice_no}",
                'reference_type' => null, 'reference_id' => null, 'account' => 'Receipt allocation', 'debit' => 0, 'credit' => round((float) $a->pkr, 2), 'remarks' => null, 'ref_no' => $a->reference]);
        }
        $rank = ['CustomerInvoice' => 0, 'CustomerCreditNote' => 1];
        $lines = $lines->sortBy(fn($l) => $l->voucher_date . '|' . ($rank[$l->reference_type] ?? 2) . '|' . $l->voucher_no)->values();
        $st = app(StatementService::class);
        $open = $lines->filter(fn($l) => $l->voucher_date < $f['from'])->sum(fn($l) => (float) $l->debit - (float) $l->credit);
        $rows = [['date' => $f['from'], 'narration' => 'Opening balance of this job', 'balance' => abs($open), 'side' => self::side($open), '_style' => 'sub', '_nototal' => true]];
        $run = $open;
        foreach ($lines->filter(fn($l) => $l->voucher_date >= $f['from'] && $l->voucher_date <= $f['to']) as $l) {
            $run += (float) $l->debit - (float) $l->credit;
            $rows[] = ['date' => $l->voucher_date, 'voucher' => $l->voucher_no, 'vtype' => ucfirst($l->type),
                'document' => $l->reference_type ? ($st->documentNo($l->reference_type, $l->reference_id) ?? $l->reference_type) : '',
                'account' => $l->account, 'ref_no' => $l->ref_no, 'narration' => trim(implode(' — ', array_filter([$l->narration, $l->remarks]))),
                'debit' => (float) $l->debit ?: null, 'credit' => (float) $l->credit ?: null, 'balance' => abs($run), 'side' => self::side($run)];
        }
        $rows[] = ['date' => $f['to'], 'narration' => 'Closing balance of this job', 'balance' => abs($run), 'side' => self::side($run), '_style' => 'total', '_nototal' => true];
        return ['columns' => $cols, 'rows' => $rows, 'notes' => ["Customer: {$customer->name} · Job {$job->job_no}" . ($job->customer_po_number ? " (PO {$job->customer_po_number})" : '')
            . '. Period ' . $this->period($f) . '. Receipts show only the amount set against this job\'s invoices; advances not yet allocated are not shown here.']];
    }

    private function partyBalances(array $f, string $type): array
    {
        $model = self::partyModel($type);
        $sums = $this->entries()->where('e.party_type', $type)->where('v.voucher_date', '<=', $f['asof'])->groupBy('e.party_id')
            ->selectRaw('e.party_id, SUM(e.debit) d, SUM(e.credit) c, MAX(v.voucher_date) last_date')->get()->keyBy('party_id');
        $sign = $type === 'customer' ? 1 : -1; // show what is due as positive
        $rows = [];
        foreach ($model::orderBy('name')->get() as $p) {
            $s = $sums[$p->id] ?? null;
            $open = $this->partyOpening($p);
            $bal = $open + (float) ($s->d ?? 0) - (float) ($s->c ?? 0);
            if (abs($bal) < 0.005 && !$s) continue;
            $rows[] = ['party' => $p->name, 'party_link' => $this->link('party_ledger', ['party' => "{$type}:{$p->id}", 'from' => date('Y-01-01', strtotime($f['asof'])), 'to' => $f['asof']]),
                'contact' => $p->contact_no ?? $p->phone ?? null, 'opening' => $sign * $open, 'debit' => (float) ($s->d ?? 0), 'credit' => (float) ($s->c ?? 0),
                'balance' => $sign * $bal, 'status' => abs($bal) < 0.005 ? 'Settled' : ($sign * $bal > 0 ? ($type === 'customer' ? 'Receivable' : 'Payable') : 'Advance'),
                'last_date' => $s->last_date ?? null];
        }
        usort($rows, fn($a, $b) => $b['balance'] <=> $a['balance']);
        return ['columns' => [self::col('party', $type === 'customer' ? 'Customer' : 'Vendor', 'link'), self::col('contact', 'Contact'),
                self::col('opening', 'Opening', 'money', true), self::col('debit', 'Total Debit', 'money', true), self::col('credit', 'Total Credit', 'money', true),
                self::col('balance', $type === 'customer' ? 'Receivable' : 'Payable', 'money', true), self::col('status', 'Status'), self::col('last_date', 'Last Activity', 'date')],
            'rows' => $rows, 'notes' => ['As on ' . date('d-M-Y', strtotime($f['asof'])) . '. Negative = advance (' . ($type === 'customer' ? 'customer paid more than billed' : 'we paid more than billed') . '). Click a name for its ledger.']];
    }

    /** FIFO aging: items on the due side, settlements knock off the oldest items first. */
    private function aging(array $f, string $type): array
    {
        $model = self::partyModel($type);
        $asof = strtotime($f['asof']);
        $sign = $type === 'customer' ? 1 : -1;
        $buckets = ['b30' => '0–30 days', 'b60' => '31–60', 'b90' => '61–90', 'b180' => '91–180', 'bover' => 'Over 180'];
        $all = $this->entries()->where('e.party_type', $type)->where('v.voucher_date', '<=', $f['asof'])
            ->orderBy('v.voucher_date')->orderBy('v.id')->get(['e.party_id', 'e.debit', 'e.credit', 'v.voucher_date'])->groupBy('party_id');
        $rows = [];
        foreach ($model::orderBy('name')->get() as $p) {
            $items = []; $settle = 0.0;
            $open = $sign * $this->partyOpening($p);
            if ($open > 0) $items[] = ['date' => $p->created_at ? $p->created_at->toDateString() : $f['asof'], 'amt' => $open];
            elseif ($open < 0) $settle += -$open;
            foreach ($all[$p->id] ?? [] as $l) {
                $v = $sign * ((float) $l->debit - (float) $l->credit);
                if ($v > 0) $items[] = ['date' => $l->voucher_date, 'amt' => $v]; else $settle += -$v;
            }
            foreach ($items as &$it) { $take = min($it['amt'], $settle); $it['amt'] -= $take; $settle -= $take; }
            unset($it);
            $row = array_fill_keys(array_keys($buckets), 0.0); $oldest = null;
            foreach ($items as $it) {
                if ($it['amt'] < 0.005) continue;
                $age = (int) floor(($asof - strtotime($it['date'])) / 86400);
                $oldest = max($oldest ?? 0, $age);
                $k = $age <= 30 ? 'b30' : ($age <= 60 ? 'b60' : ($age <= 90 ? 'b90' : ($age <= 180 ? 'b180' : 'bover')));
                $row[$k] += $it['amt'];
            }
            $due = array_sum($row);
            if ($due < 0.005 && $settle < 0.005) continue;
            $rows[] = ['party' => $p->name, 'party_link' => $this->link('party_ledger', ['party' => "{$type}:{$p->id}", 'from' => date('Y-01-01', strtotime($f['asof'])), 'to' => $f['asof']])]
                + $row + ['advance' => $settle > 0.005 ? -$settle : null, 'total' => $due - $settle, 'oldest' => $oldest];
        }
        usort($rows, fn($a, $b) => $b['total'] <=> $a['total']);
        $cols = [self::col('party', $type === 'customer' ? 'Customer' : 'Vendor', 'link')];
        foreach ($buckets as $k => $l) $cols[] = self::col($k, $l, 'money', true);
        $cols[] = self::col('advance', 'Unapplied advance', 'money', true);
        $cols[] = self::col('total', 'Net balance', 'money', true);
        $cols[] = self::col('oldest', 'Oldest (days)', 'qty');
        return ['columns' => $cols, 'rows' => $rows, 'notes' => ['As on ' . date('d-M-Y', strtotime($f['asof'])) . '. Age is counted from the voucher date; '
            . ($type === 'customer' ? 'receipts and credit notes' : 'payments and debit notes') . ' are set against the oldest amounts first.']];
    }

    // ── Month by month ──────────────────────────────────────────────

    private function monthly(array $f): array
    {
        $months = [];
        for ($m = strtotime(date('Y-m-01', strtotime($f['from']))); $m <= strtotime($f['to']); $m = strtotime('+1 month', $m)) $months[date('Y-m', $m)] = date('M Y', $m);
        $cut = count($months) > 24;
        if ($cut) { $months = array_slice($months, -24, null, true); $f['from'] = array_key_first($months) . '-01'; }
        $accs = $this->accounts()->whereIn('cls', [4, 5]);
        $data = $this->entries()->whereIn('e.account_id', $accs->pluck('id')->all() ?: [0])->whereBetween('v.voucher_date', [$f['from'], $f['to']])
            ->groupBy('e.account_id', DB::raw("DATE_FORMAT(v.voucher_date, '%Y-%m')"))
            ->selectRaw("e.account_id, DATE_FORMAT(v.voucher_date, '%Y-%m') ym, SUM(e.debit) d, SUM(e.credit) c")->get()->groupBy('account_id');
        $rows = []; $tot = [4 => [], 5 => []];
        foreach ([4 => 'REVENUE', 5 => 'EXPENSES'] as $hoa => $title) {
            $rows[] = ['account' => $title, '_style' => 'head'];
            foreach ($accs->where('cls', $hoa) as $a) {
                if (!isset($data[$a->id])) continue;
                $r = ['account' => '    ' . $a->account_code . ' — ' . $a->name, 'total' => 0.0];
                foreach ($data[$a->id] as $x) {
                    if (!isset($months[$x->ym])) continue;
                    $v = $hoa == 4 ? (float) $x->c - (float) $x->d : (float) $x->d - (float) $x->c;
                    $r['m' . $x->ym] = $v; $r['total'] += $v; $tot[$hoa]['m' . $x->ym] = ($tot[$hoa]['m' . $x->ym] ?? 0) + $v;
                }
                $rows[] = $r;
            }
            $tot[$hoa]['total'] = array_sum($tot[$hoa]);
            $rows[] = ['account' => 'Total ' . strtolower($title)] + $tot[$hoa] + ['_style' => 'sub'];
        }
        $net = ['account' => 'NET PROFIT / (LOSS)', '_style' => 'grand'];
        foreach (array_merge(array_map(fn($k) => 'm' . $k, array_keys($months)), ['total']) as $k) $net[$k] = ($tot[4][$k] ?? 0) - ($tot[5][$k] ?? 0);
        $rows[] = $net;
        foreach ($rows as &$r) $r['_nototal'] = true;
        $cols = [self::col('account', 'Account')];
        foreach ($months as $k => $l) $cols[] = self::col('m' . $k, $l, 'money');
        $cols[] = self::col('total', 'Total', 'money');
        return ['columns' => $cols, 'rows' => $rows, 'notes' => ['Period ' . $this->period($f) . ($cut ? ' (last 24 months shown).' : '.')]];
    }
}
