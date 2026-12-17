<?php

namespace App\Support\Mobile\Modules;

use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** Sale invoice start: customer POs with delivered packing lists not yet invoiced (each opens its production order to invoice). */
class SaleInvoice extends Module
{
    public string $key = 'sale_invoice';
    public string $title = 'Sale Invoice';
    public string $icon = 'point_of_sale';
    public string $group = 'Sales';
    public int $order = 25;
    public ?string $perm = 'customer_invoices.create';
    public ?string $indexRoute = 'customer_invoices.sale';

    public function detailWithoutRoute(): bool { return true; }
    public function items(array $data, Request $r): iterable
    {
        return collect($data['groups'] ?? [])->map(fn($g) => ['g' => $g])->concat(collect($data['atGate'] ?? [])->map(fn($pl) => ['pl' => $pl]));
    }
    public function row($x): array
    {
        if (isset($x['pl'])) {
            $pl = $x['pl'];
            return ['id' => $pl->id, 'module' => 'packing_lists', 'title' => $pl->packing_no . ' — not delivered yet', 'subtitle' => ($pl->production->job->job_no ?? '') . ' · ' . ($pl->production->job->customer_po_number ?? ''),
                'meta' => 'Waiting for the gate / delivery', 'status' => 'At gate'];
        }
        $p = $x['g']['p']; $lists = $x['g']['lists'];
        return ['id' => $p->id, 'module' => 'job_production', 'title' => ($p->job->customer->name ?? '') . ' · PO ' . $p->job->customer_po_number,
            'subtitle' => $p->production_no . ' · ' . $p->job->job_no, 'meta' => $lists->pluck('packing_no')->implode(', ') . ' · ' . Ui::qty($lists->sum('total_yards'), 2) . ' yd',
            'status' => 'To invoice'];
    }
}
