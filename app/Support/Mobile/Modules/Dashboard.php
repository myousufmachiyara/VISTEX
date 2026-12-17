<?php

namespace App\Support\Mobile\Modules;

use App\Services\DashboardService;
use App\Support\Mobile\{Module, Registry, Ui, WebBridge};

/** The web home page: what is waiting for you, money, production this month, open customer orders, stock value. Opened as record 0. */
class Dashboard extends Module
{
    public string $key = 'dashboard';
    public string $title = 'Dashboard';
    public string $icon = 'bar_chart';
    public string $group = 'System';
    public bool $inMenu = false;

    public function detailWithoutRoute(): bool { return true; }

    /** A web URL (e.g. purchase-orders?status=Pending) as an app link: the module's list with the same filters. */
    private function linkFor(string $url, string $label, $n): ?array
    {
        $t = WebBridge::targetOf($url);
        $target = $t ? Registry::targetFor($t['route'], $t['params']) : null;
        if (!$target) return null;
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        if ($t['route'] === 'challans.pending') return ['module' => 'challan_review', 'id' => 0, 'label' => $label, 'subtitle' => (string) $n, 'native' => 'challan_review'];
        return ['module' => $target['module'], 'id' => (int) ($target['id'] ?? 0), 'label' => $label, 'subtitle' => is_numeric($n) ? number_format((float) $n, $n == (int) $n ? 0 : 1) : (string) $n,
            'filters' => (object) array_map('strval', $q)];
    }

    public function detail(array $data, int $id): array
    {
        $d = app(DashboardService::class)->build(auth()->user());
        $s = [];
        $links = array_values(array_filter(array_map(fn($q) => $this->linkFor($q['url'], $q['label'], $q['n']), $d['queues'] ?? [])));
        $s[] = $links ? Ui::links('Waiting on you', $links) : Ui::text('Waiting on you', 'Nothing is waiting for you.');
        if ($m = $d['money']) {
            $s[] = Ui::fields('Money (PKR)', ['Sales this month' => Ui::money($m['sales_month'], 0), 'Received this month' => Ui::money($m['received_month'], 0),
                'Receivable' => Ui::money($m['receivable'], 0), 'Overdue' => Ui::money($m['overdue'], 0) . ' (' . $m['overdue_count'] . ' invoices)',
                'Payable to vendors' => Ui::money($m['payable'], 0), 'PDCs due within 7 days' => Ui::money($m['pdc_week'], 0)]);
        }
        if ($p = $d['production']) {
            $s[] = Ui::fields('Production this month', ['Processed fabric received' => Ui::qty($p['received_m'], 1) . ' m', 'Cut' => Ui::qty($p['cut_m'], 1) . ' m',
                'Packed' => number_format($p['packed_pcs']) . ' pcs', 'Dispatched' => number_format($p['dispatched_pcs']) . ' pcs',
                'Greige at mills' => Ui::qty($p['greige_at_mills'], 1) . ' m', 'Reprocess at mills' => Ui::qty($p['reprocess_at_mills'], 1) . ' m']);
        }
        if (!empty($d['orders'])) {
            $s[] = Ui::links('Open customer orders', array_map(fn($o) => Ui::link('jobs', $o['id'], $o['job_no'] . ' · ' . $o['customer'],
                ($o['due'] ? 'Due ' . Ui::date($o['due']) . ($o['late'] ? ' (late)' : '') : 'No due date') . ' · ' . $o['pct'] . '% sent · ' . number_format($o['packed_pcs']) . ' pcs packed'), $d['orders']));
        }
        if (!empty($d['trend'])) {
            $s[] = Ui::table('Last 6 months (PKR)', ['Month', ['label' => 'Sales', 'align' => 'right'], ['label' => 'Cost of sales', 'align' => 'right']],
                array_map(fn($t) => [$t['label'], Ui::money($t['sales'], 0), Ui::money($t['cogs'], 0)], $d['trend']));
        }
        if (!empty($d['stock'])) {
            $rows = array_map(fn($r) => [$r['category'], Ui::money($r['own'], 0), Ui::money($r['mills'], 0), Ui::money($r['transit'], 0)], $d['stock']);
            $s[] = Ui::table('Stock value (PKR)', ['Category', ['label' => 'Our stores', 'align' => 'right'], ['label' => 'At mills', 'align' => 'right'], ['label' => 'In transit', 'align' => 'right']], $rows);
        }
        return ['title' => 'Dashboard', 'subtitle' => now()->format('l, d M Y'), 'sections' => $s];
    }
}
