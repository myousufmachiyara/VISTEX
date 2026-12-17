<?php

namespace App\Support\Mobile\Modules;

use App\Services\ReprocessService;
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** Reprocess — finished fabric sent back to a mill (FOC or billed), from QC hold or graded stock. */
class Reprocess extends Module
{
    public string $key = 'reprocess';
    public string $title = 'Reprocess';
    public string $icon = 'autorenew';
    public string $group = 'Purchase';
    public int $order = 45;
    public ?string $perm = 'purchase_orders.index';
    public ?string $indexRoute = 'reprocess.index';

    public function items(array $data, Request $r): iterable
    {
        $out = [];
        foreach ($data['hold'] ?? [] as $h) $out[] = ['hold' => $h];
        foreach ($data['orders'] ?? [] as $o) $out[] = ['order' => $o, 'mv' => ($data['movements'] ?? collect())[$o->id] ?? null];
        return $out;
    }
    public function row($x): array
    {
        if (isset($x['hold'])) {
            $h = $x['hold'];
            return ['id' => null, 'title' => 'On hold · Lot ' . $h['lot_no'], 'subtitle' => $h['product'], 'meta' => Ui::qty($h['qty'], 3) . ' m on hold · ' . Ui::qty($h['free'], 3) . ' m not on a gate pass',
                'status' => 'On hold'];
        }
        $o = $x['order'];
        return ['id' => $o->id, 'module' => 'purchase_orders', 'title' => $o->order_no, 'subtitle' => $o->vendor->name ?? '',
            'meta' => 'Lot ' . ($o->reprocess_lot_no ?? '') . ' · ' . Ui::qty($o->items->sum('quantity'), 3) . ' m · ' . ($o->is_foc ? 'FOC' : 'Billed') . ($x['mv'] ? ' · ' . $x['mv']->movement_no . ' ' . $x['mv']->status : ''),
            'status' => \App\Models\PurchaseOrder::STATUSES[$o->status] ?? $o->status, 'date' => Ui::date($o->order_date)];
    }
    public function createForms(): array { return [['form' => 'create', 'label' => 'Send for reprocess']]; }
    public function detailWithoutRoute(): bool { return true; }

    public function forms(): array
    {
        return ['create' => [
            'title' => 'Send fabric for reprocess', 'route' => 'reprocess.store', 'source' => 'reprocess.create',
            'fields' => function ($src, $ctx) {
                $f = [Ui::req(Ui::select('from_location_id', 'From warehouse', Ui::options($src['warehouses'] ?? []), ['reload' => true]))];
                $rows = !empty($ctx['from_location_id']) ? collect(app(ReprocessService::class)->available((int) $ctx['from_location_id'])) : collect();
                $f[] = Ui::req(Ui::select('lot_no', 'Lot', Ui::pairs($rows->pluck('lot_no')->unique()->mapWithKeys(fn($l) => [$l => $l])->all()), ['reload' => true,
                    'help' => empty($ctx['from_location_id']) ? 'Select a warehouse first' : null]));
                $f[] = Ui::req(Ui::select('mill_location_id', 'Mill', Ui::options($src['mills'] ?? [], 'id', fn($m) => ($m->vendor->name ?? '') . ' — ' . $m->name)));
                $f[] = Ui::input('is_foc', "Free of charge (mill's fault — no PO needed)", 'checkbox');
                $f[] = Ui::select('service_type_id', 'Service (billed reprocess)', Ui::options($src['services'] ?? []), ['show_if' => ['field' => 'is_foc', 'in' => ['0']], 'help' => 'Blank = same as the original PO']);
                $f[] = ['type' => 'lines', 'name' => 'lines', 'label' => 'Fabric to send', 'add' => false, 'title_field' => '_name', 'fields' => [
                    Ui::input('product_id', '', 'hidden'), Ui::input('source', '', 'hidden'), Ui::input('_free', 'Available', 'info'),
                    Ui::input('quantity', 'Send (m)', 'number'), Ui::input('rate', 'Rate / m', 'number', ['help' => 'Billed reprocess only'])]];
                $f[] = Ui::req(Ui::input('order_date', 'Date', 'date'));
                $f[] = Ui::input('expected_date', 'Expected back', 'date');
                $f[] = Ui::input('reason', 'Reason / defects');
                $f[] = Ui::input('remarks', 'Remarks');
                return $f;
            },
            'values' => function ($src, $ctx) {
                $v = ['order_date' => now()->toDateString(), 'is_foc' => '1'];
                if (in_array($ctx['_changed'] ?? '', ['lot_no', 'from_location_id'], true) && !empty($ctx['from_location_id'])) {
                    $rows = collect(app(ReprocessService::class)->available((int) $ctx['from_location_id']))->where('lot_no', $ctx['lot_no'] ?? '');
                    $v['lines'] = $rows->map(fn($r) => ['product_id' => $r['product_id'], 'source' => $r['source'], '_name' => $r['product'] . ' · ' . ($r['source'] === 'reprocess' ? 'Reprocess hold (from QC)' : 'Grade ' . $r['source']),
                        '_free' => Ui::qty($r['free'], 3) . ' m', 'quantity' => $r['source'] === 'reprocess' ? $r['free'] : 0, 'rate' => ''])->values()->all();
                }
                return $v;
            },
            // rates go per product: rates[product_id]
            'transform' => function ($in) {
                $in['rates'] = [];
                foreach ($in['lines'] ?? [] as $i => $l) {
                    if (($l['rate'] ?? '') !== '' && $l['rate'] !== null) $in['rates'][$l['product_id']] = $l['rate'];
                    unset($in['lines'][$i]['rate']);
                }
                return $in;
            },
        ]];
    }
}
