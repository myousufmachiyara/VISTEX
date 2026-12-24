<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Mobile\{Ui, WebBridge};
use Illuminate\Http\Request;

/** The web Reports centre for the app: same reports, same filters, same figures (runs the web report action). */
class MobileReportController extends Controller
{
    private const FMT_NUM = ['money', 'rate', 'rate4', 'weight', 'qty'];

    // GET /api/m/reports
    public function index()
    {
        $res = WebBridge::call('reports.index');
        $families = $res['view'] ? $res['view']->getData()['families'] : collect();
        $out = [];
        foreach ($families as $group => $fam) {
            $reports = [];
            foreach ($fam['reports'] as $key => $r) $reports[] = ['key' => $key, 'title' => $r['title'], 'desc' => $r['desc'] ?? '', 'filter' => $r['filter'] ?? 'none'];
            $out[] = ['group' => $group, 'title' => $fam['title'], 'reports' => $reports];
        }
        return response()->json(['families' => $out]);
    }

    // GET /api/m/reports/{group}/{key}?from=&to=&asof=&vendor_id=...
    public function show(Request $request, string $group, string $key)
    {
        $res = WebBridge::call('reports.show', ['group' => $group, 'key' => $key], $request->only([
            'from', 'to', 'asof', 'vendor_id', 'product_id', 'location_id', 'category_id', 'days', 'location_scope', 'account_id', 'party', 'voucher_type', 'job_id']));
        abort_unless($res['view'], $res['status'] >= 400 ? $res['status'] : 404, $res['message'] ?: 'Report not available.');
        $d = $res['view']->getData();
        $result = $d['result']; $meta = $d['meta']; $f = $d['f']; $opt = $d['options'];

        $cols = $result['columns'];
        $rows = []; $totals = [];
        foreach ($result['rows'] as $row) {
            $cells = [];
            foreach ($cols as $c) {
                $v = $row[$c['key']] ?? null;
                if (empty($row['_nototal']) && $c['total'] && is_numeric($v)) $totals[$c['key']] = ($totals[$c['key']] ?? 0) + (float) $v;
                $cells[] = $this->fmt($v, $c['type']);
            }
            $rows[] = $cells;
        }
        $footer = null;
        if ($totals) {
            $footer = [];
            foreach ($cols as $i => $c) $footer[] = $i === 0 ? 'Total' : ($c['total'] ? $this->fmt($totals[$c['key']] ?? 0, $c['type']) : '');
        }

        // filter inputs, as on the web report page
        $filters = [];
        $filter = $meta['filter'] ?? 'none';
        if ($filter === 'range') { $filters[] = Ui::input('from', 'From', 'date'); $filters[] = Ui::input('to', 'To', 'date'); }
        if ($filter === 'asof') $filters[] = Ui::input('asof', 'As on', 'date');
        if ($filter === 'days') $filters[] = Ui::input('days', 'Idle over (days)', 'number');
        if (count($opt['vendors'] ?? [])) $filters[] = Ui::select('vendor_id', 'Vendor', Ui::options($opt['vendors']));
        if (count($opt['products'] ?? [])) $filters[] = Ui::select('product_id', 'Product', Ui::options($opt['products']));
        if (count($opt['categories'] ?? [])) $filters[] = Ui::select('category_id', 'Category', Ui::options($opt['categories']));
        $locs = collect($opt['locations'] ?? [])->concat($opt['mills'] ?? []);
        if ($locs->count()) $filters[] = Ui::select('location_id', 'Location', Ui::options($locs));
        $inputs = $meta['inputs'] ?? [];
        if (in_array('account', $inputs)) $filters[] = Ui::select('account_id', 'Account', Ui::options($opt['accounts'] ?? []));
        if (in_array('cash_account', $inputs)) $filters[] = Ui::select('account_id', 'Cash / bank account', Ui::options(collect($opt['accounts'] ?? [])->whereIn('type', ['cash', 'bank'])));
        if (in_array('party', $inputs)) $filters[] = Ui::select('party', 'Customer / vendor / broker', Ui::options($opt['parties'] ?? []));
        if (in_array('job', $inputs)) $filters[] = Ui::select('job_id', 'Job / customer PO', Ui::options($opt['jobs'] ?? []));
        if (in_array('voucher_type', $inputs)) $filters[] = Ui::select('voucher_type', 'Voucher type', Ui::pairs(['' => 'All', 'receipt' => 'Receipt', 'payment' => 'Payment', 'journal' => 'Journal', 'contra' => 'Contra', 'system' => 'System']));
        if (in_array('location_scope', array_keys($opt)) || $group === 'yarn') {
            $filters[] = Ui::select('location_scope', 'Where', Ui::pairs(['own' => 'Our warehouses', 'mills' => 'At mills', 'all' => 'All']));
        }

        return response()->json([
            'title' => $meta['title'], 'desc' => $meta['desc'] ?? '', 'family' => $d['familyTitle'] ?? '',
            'filters' => $filters, 'values' => array_filter($f, fn($v) => $v !== null && $v !== ''),
            'columns' => array_map(fn($c) => ['label' => $c['label'], 'align' => in_array($c['type'], self::FMT_NUM) ? 'right' : 'left'], $cols),
            'rows' => $rows, 'footer' => $footer, 'notes' => array_values($result['notes'] ?? []), 'count' => count($rows),
            'csv' => ['route' => 'reports.show', 'params' => array_merge(['group' => $group, 'key' => $key, 'export' => 'csv'], array_map('strval', array_filter($f, fn($v) => $v !== null && $v !== '')))],
        ]);
    }

    private function fmt($v, string $type): string
    {
        if ($v === null || $v === '') return '';
        return match ($type) {
            'date' => Ui::date($v),
            'money', 'rate' => number_format((float) $v, 2),
            'rate4' => number_format((float) $v, 4),
            'weight' => number_format((float) $v, 3),
            'qty' => rtrim(rtrim(number_format((float) $v, 3), '0'), '.'),
            default => is_array($v) ? implode(', ', $v) : (string) $v,
        };
    }
}
