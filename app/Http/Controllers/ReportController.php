<?php

namespace App\Http\Controllers;

use App\Models\{Location, Product, ProductCategory, Vendor};
use App\Services\Reports\{AccountsReports, GreigeReports, PackagingReports, ProcessingReports, YarnReports};
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    private const FAMILIES = [
        'yarn'      => YarnReports::class,
        'greige'    => GreigeReports::class,
        'packaging' => PackagingReports::class,
        'processing' => ProcessingReports::class,
        'accounts'  => AccountsReports::class,
    ];

    /** reports.{group}; accounting reports are also open to superadmins and to whoever keeps the accounts (Chart of Accounts / Vouchers). */
    public static function allowed(string $group): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        if ($u->can("reports.{$group}")) return true;
        return $group === 'accounts' && ($u->hasRole('superadmin') || $u->can('coa.index') || $u->can('vouchers.index'));
    }

    public function index()
    {
        $families = collect(self::FAMILIES)
            ->filter(fn($c, $g) => self::allowed($g))
            ->map(fn($c, $g) => ['title' => $c::title(), 'reports' => $c::catalog()]);

        abort_if($families->isEmpty(), 403, 'You do not have access to any reports.');
        return view('reports.index', compact('families'));
    }

    public function show(Request $request, string $group, string $key)
    {
        $class = self::FAMILIES[$group] ?? abort(404);
        abort_unless(self::allowed($group), 403, 'You do not have access to these reports.');
        $catalog = $class::catalog();
        $meta = $catalog[$key] ?? abort(404);

        $request->validate([
            'from' => 'nullable|date', 'to' => 'nullable|date', 'asof' => 'nullable|date',
            'vendor_id' => 'nullable|integer', 'product_id' => 'nullable|integer', 'location_id' => 'nullable|integer',
            'category_id' => 'nullable|integer', 'days' => 'nullable|integer|min:1|max:3650',
            'location_scope' => 'nullable|in:own,mills,all',
            'account_id' => 'nullable|integer', 'party' => ['nullable', 'regex:/^(customer|vendor|broker):\d+$/'],
            'voucher_type' => 'nullable|in:journal,payment,receipt,contra,system', 'job_id' => 'nullable|integer',
        ]);

        $today = now()->toDateString();
        $f = [
            'from'           => $request->input('from', $today),
            'to'             => $request->input('to', $request->input('from', $today)),
            'asof'           => $request->input('asof', $today),
            'vendor_id'      => $request->integer('vendor_id') ?: null,
            'product_id'     => $request->integer('product_id') ?: null,
            'location_id'    => $request->integer('location_id') ?: null,
            'category_id'    => $request->integer('category_id') ?: null,
            'days'           => $request->integer('days') ?: 90,
            'location_scope' => $request->input('location_scope', 'own'),
            'account_id'     => $request->integer('account_id') ?: null,
            'party'          => $request->input('party') ?: null,
            'voucher_type'   => $request->input('voucher_type') ?: null,
            'job_id'         => $request->integer('job_id') ?: null,
        ];
        // accounting periods open on the 1st of the month rather than on today
        if ($group === 'accounts' && !$request->filled('from')) $f['from'] = now()->startOfMonth()->toDateString();
        if ($f['from'] > $f['to']) [$f['from'], $f['to']] = [$f['to'], $f['from']];

        $result = (new $class)->run($key, $f);

        if ($request->input('export') === 'csv') {
            return $this->csv($meta['title'], $result, $f, $meta['filter']);
        }

        $options = $this->filterOptions($group, $f);
        return view('reports.show', compact('group', 'key', 'meta', 'catalog', 'result', 'f', 'options') + ['familyTitle' => $class::title()]);
    }

    private function filterOptions(string $group, array $f): array
    {
        if ($group === 'accounts') {
            $none = collect();
            $accounts = \App\Models\ChartOfAccounts::orderBy('account_code')->get(['id', 'account_code', 'name', 'account_type']);
            $parties = collect();
            foreach (['customer' => 'Customer', 'vendor' => 'Vendor', 'broker' => 'Broker'] as $t => $l) {
                $m = AccountsReports::partyModel($t);
                foreach ($m::orderBy('name')->get(['id', 'name']) as $p) $parties->push((object) ['id' => "{$t}:{$p->id}", 'name' => "{$l} · {$p->name}", 'type' => $l]);
            }
            return ['vendors' => $none, 'products' => $none, 'locations' => $none, 'mills' => $none, 'categories' => $none,
                'accounts' => $accounts->map(fn($a) => (object) ['id' => $a->id, 'name' => $a->account_code . ' — ' . $a->name, 'type' => $a->account_type]),
                'parties' => $parties,
                'jobs' => \App\Models\Job::with('customer:id,name')->orderByDesc('id')->get(['id', 'job_no', 'customer_po_number', 'customer_id'])
                    ->map(fn($j) => (object) ['id' => $j->id, 'name' => $j->job_no . ($j->customer_po_number ? ' · PO ' . $j->customer_po_number : '') . ' · ' . ($j->customer->name ?? ''), 'customer' => 'customer:' . $j->customer_id])];
        }
        // processing reports cover both the greige sent to mills and the processed fabric that comes back
        $catCode = match ($group) { 'yarn' => ['yarn'], 'greige' => ['greige'], 'processing' => ['processed', 'greige'], default => null };
        $catIds = $catCode
            ? ProductCategory::whereIn('code', $catCode)->pluck('id')
            : collect([$f['category_id'] ?: ProductCategory::where('code', 'packaging')->value('id')]);

        return [
            'vendors'    => $group === 'packaging' ? collect() : Vendor::orderBy('name')->get(['id', 'name']),
            'products'   => Product::whereIn('category_id', $catIds)->orderBy('name')->get(['id', 'name']),
            'locations'  => Location::whereNull('vendor_id')->orderBy('name')->get(['id', 'name']),
            'mills'      => $group === 'greige' ? Location::whereNotNull('vendor_id')->orderBy('name')->get(['id', 'name']) : collect(),
            'categories' => $group === 'packaging' ? ProductCategory::orderBy('name')->get(['id', 'name', 'code']) : collect(),
        ];
    }

    // Excel-friendly CSV (UTF-8 BOM so Excel shows symbols correctly)
    private function csv(string $title, array $result, array $f, string $filter): StreamedResponse
    {
        $period = match ($filter) {
            'range' => date('d-M-Y', strtotime($f['from'])) . ' to ' . date('d-M-Y', strtotime($f['to'])),
            'asof'  => 'As on ' . date('d-M-Y', strtotime($f['asof'])),
            'days'  => "Idle over {$f['days']} days",
            default => 'As on ' . now()->format('d-M-Y'),
        };
        $filename = str_replace([' ', '/'], ['_', '-'], $title) . '_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($title, $result, $period) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [$title]);
            fputcsv($out, [$period]);
            fputcsv($out, []);
            fputcsv($out, array_column($result['columns'], 'label'));
            $totals = [];
            foreach ($result['rows'] as $row) {
                $line = [];
                $skip = !empty($row['_nototal']);
                foreach ($result['columns'] as $c) {
                    $v = $row[$c['key']] ?? '';
                    if ($c['type'] === 'date' && $v) $v = date('d-M-Y', strtotime($v));
                    $line[] = $v;
                    if (!$skip && $c['total'] && is_numeric($row[$c['key']] ?? null)) $totals[$c['key']] = ($totals[$c['key']] ?? 0) + $row[$c['key']];
                }
                fputcsv($out, $line);
            }
            if ($result['rows'] && $totals) {
                fputcsv($out, array_map(fn($c, $i) => $i === 0 ? 'Total' : ($c['total'] ? round($totals[$c['key']] ?? 0, 3) : ''),
                    $result['columns'], array_keys($result['columns'])));
            }
            if (!empty($result['pending'])) fputcsv($out, [$result['pending']]);
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
