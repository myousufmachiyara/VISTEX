<?php

namespace App\Support\Mobile\Modules;

use App\Models\{ChartOfAccounts as Coa, SubHeadOfAccounts};
use App\Support\Mobile\{ResourceModule, Ui};
use Illuminate\Http\Request;

class ChartOfAccounts extends ResourceModule
{
    public string $key = 'coa';
    public string $title = 'Chart of Accounts';
    public string $icon = 'account_tree';
    public string $group = 'Accounts';
    public int $order = 10;
    public string $routePrefix = 'coa';
    public string $collection = 'heads';
    public string $model = Coa::class;

    public const TYPES = ['customer' => 'Customer', 'vendor' => 'Vendor', 'cash' => 'Cash', 'bank' => 'Bank', 'inventory' => 'Inventory / Stock',
        'receivable' => 'Receivable (Loan Given)', 'liability' => 'Liability', 'payable' => 'Payable (Loan Taken)', 'equity' => 'Equity',
        'revenue' => 'Revenue', 'cogs' => 'Cost of Goods Sold', 'expenses' => 'Expenses', 'service_cost' => 'Service Cost',
        'freight' => 'Freight / Logistics', 'sampling' => 'Sampling Expense', 'packaging' => 'Packaging Expense', 'staff' => 'Staff / Employee'];

    public function items(array $data, Request $r): iterable
    {
        foreach ($data['heads'] ?? [] as $h) foreach ($h->subHeads as $s) foreach ($s->accounts as $a) {
            if ($r->filled('head') && (string) $h->id !== (string) $r->query('head')) continue;
            $a->head_name = $h->name; $a->sub_name = $s->name;
            yield $a;
        }
    }
    public function indexQuery(Request $r): array { return []; }
    public function filters(array $data, Request $r): array
    {
        return [Ui::select('head', 'Head', Ui::options($data['heads'] ?? []))];
    }
    public function row($a): array
    {
        return ['id' => $a->id, 'title' => $a->account_code . ' — ' . $a->name, 'subtitle' => $a->head_name . ' › ' . $a->sub_name,
            'meta' => self::TYPES[$a->account_type] ?? $a->account_type, 'amount' => Ui::money($a->computed_balance ?? 0), 'status' => $a->is_active ? null : 'Inactive'];
    }
    protected function singular(): string { return 'Account'; }
    protected function recordTitle($a): string { return $a->account_code . ' — ' . $a->name; }
    protected function recordFields($a): array
    {
        return ['Sub head' => $a->subHead->name ?? null, 'Type' => self::TYPES[$a->account_type] ?? $a->account_type, 'Balance' => Ui::money($a->balance),
            'Opening balance' => Ui::money($a->opening_balance), 'Opening date' => Ui::date($a->opening_date)];
    }
    protected function formFields(?object $a): array
    {
        return [Ui::input('account_code', 'Account code', 'text', ['help' => $a ? 'Leave as is to keep it' : 'Leave blank — the next code of the sub head is given']), Ui::req(Ui::input('name', 'Account name')),
            Ui::req(Ui::select('account_type', 'Account type', Ui::pairs(self::TYPES + \App\Models\ChartOfAccounts::withTrashed()->distinct()->pluck('account_type')->filter()->mapWithKeys(fn($t) => [$t => ucwords(str_replace('_', ' ', $t))])->all()))),
            Ui::req(Ui::select('shoa_id', 'Sub head', Ui::options(SubHeadOfAccounts::orderBy('name')->get()))),
            Ui::input('opening_balance', 'Opening balance', 'number'), Ui::input('opening_date', 'Opening date', 'date'), Ui::input('is_active', 'Active', 'checkbox')];
    }
    protected function defaults(): array { return ['opening_balance' => 0, 'is_active' => '1', 'opening_date' => now()->toDateString()]; }
}
