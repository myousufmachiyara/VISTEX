<?php

namespace App\Support\Mobile\Modules;

use App\Models\ProductionOrder;
use App\Services\ProductionService;
use App\Support\Mobile\{Module, Ui, WebBridge};
use Illuminate\Http\Request;

/** Cutting & Packing (older screen, for fabric issued to cutting before production orders) + the packaging list per put-up. */
class CuttingPacking extends Module
{
    public string $key = 'production';
    public string $title = 'Cutting & Packing';
    public string $icon = 'cut';
    public string $group = 'Production';
    public int $order = 50;
    public ?string $perm = 'production_orders.index';
    public ?string $indexRoute = 'production.index';
    public ?string $showRoute = 'production.show';

    public function items(array $data, Request $r): iterable { return $data['orders'] ?? []; }
    public function row($o): array
    {
        return ['id' => $o->id, 'title' => $o->order_no, 'subtitle' => (ProductionOrder::TYPES[$o->type] ?? $o->type) . ' · ' . ($o->location->name ?? ''),
            'meta' => ($o->job->job_no ?? '') . ' · ' . $o->lines->map(fn($l) => ($l->outputProduct->name ?? '') . ' ' . Ui::qty($l->output_qty))->implode(', '),
            'date' => Ui::date($o->order_date)];
    }
    public function filters(array $data, Request $r): array { return [Ui::select('type', 'Type', Ui::pairs(ProductionOrder::TYPES))]; }
    public function createForms(): array
    {
        return [['form' => 'create', 'label' => 'Cutting', 'ctx' => ['type' => 'cutting']], ['form' => 'create', 'label' => 'Packing', 'ctx' => ['type' => 'packing']],
            ['form' => 'bom', 'label' => 'Packaging list per put-up']];
    }

    public function detail(array $data, int $id): array
    {
        $o = $data['order'];
        $s = [Ui::fields(null, ['Type' => ProductionOrder::TYPES[$o->type] ?? $o->type, 'Warehouse' => $o->location->name ?? null, 'Date' => Ui::date($o->order_date),
            'Customer order' => $o->job ? $o->job->job_no . ' · ' . ($o->job->customer->name ?? '') : null, 'By' => $o->creator->name ?? null, 'Remarks' => $o->remarks,
            'Packed on' => $data['packedFrom']->order_no ?? null])];
        $s[] = Ui::table('Lines', ['Input', 'Lot', ['label' => 'Input qty', 'align' => 'right'], 'Output', ['label' => 'Output', 'align' => 'right'],
            ['label' => 'Leftover', 'align' => 'right'], ['label' => 'Rejected', 'align' => 'right'], ['label' => 'Amount', 'align' => 'right']],
            $o->lines->map(fn($l) => [$l->inputProduct->name ?? '', trim($l->lot_no . ' ' . $l->grade), Ui::qty($l->input_qty, 3), ($l->outputProduct->name ?? '') . ($l->jobItem ? ' · ' . $l->jobItem->pattern_code : ''),
                Ui::qty($l->output_qty, 3), Ui::qty($l->leftover_qty, 3), Ui::qty($l->rejected_qty, 3), Ui::money($l->output_amount)])->all());
        $cons = $o->lines->flatMap(fn($l) => $l->consumptions);
        if ($cons->isNotEmpty()) $s[] = Ui::table('Packaging used', ['Item', ['label' => 'Qty', 'align' => 'right'], ['label' => 'Amount', 'align' => 'right']],
            $cons->map(fn($c) => [$c->product->name ?? '', Ui::qty($c->quantity, 3), Ui::money($c->amount)])->all());
        if ($o->job) $s[] = Ui::links(null, [Ui::link('jobs', $o->job_id, $o->job->job_no, 'Customer order')]);
        return ['title' => $o->order_no, 'subtitle' => ProductionOrder::TYPES[$o->type] ?? '', 'sections' => $s];
    }

    public function forms(): array
    {
        return [
            'create' => [
                'title' => fn($src) => 'New ' . strtolower(ProductionOrder::TYPES[$src['type']] ?? ''), 'route' => 'production.store',
                'params' => fn($ctx) => ['type' => $ctx['type'] ?? 'cutting'], 'source' => 'production.create', 'source_params' => fn($ctx) => ['type' => $ctx['type'] ?? 'cutting'],
                'fields' => function ($src, $ctx) {
                    $cut = ($ctx['type'] ?? 'cutting') === 'cutting';
                    $jobItems = [];
                    if (!empty($ctx['job_id'])) {
                        $res = WebBridge::call('production.job_items', ['jobId' => $ctx['job_id']]);
                        $jobItems = $res['response'] instanceof \Illuminate\Http\JsonResponse ? $res['response']->getData(true) : [];
                    }
                    $jobOpts = array_merge([['value' => '', 'label' => '—']], array_map(fn($i) => ['value' => (string) $i['id'], 'label' => $i['label'] . ($i['pieces'] ? ' · ' . $i['packed'] . '/' . $i['pieces'] . ' pcs' : '')], $jobItems));
                    $f = [Ui::req(Ui::select('location_id', 'Warehouse', Ui::options($src['warehouses'] ?? []), ['reload' => true])),
                        Ui::req(Ui::input('order_date', 'Date', 'date')),
                        Ui::select('job_id', 'Customer order', Ui::options($src['jobs'] ?? [], 'id', fn($j) => $j->job_no . ' · ' . ($j->customer->name ?? '')), ['reload' => true])];
                    if ($cut) $f[] = Ui::input('pack_now', 'Pack the cut pieces now', 'checkbox');
                    $lineFields = [Ui::input('product_id', '', 'hidden'), Ui::input('lot_no', '', 'hidden'), Ui::input('grade', '', 'hidden'), Ui::input('_avail', 'Available', 'info')];
                    if ($cut) $lineFields[] = Ui::select('put_up_product_id', 'Put-up', Ui::options($src['putUps'] ?? []));
                    $lineFields[] = Ui::input('pieces', 'Pieces', 'number');
                    if ($cut) { $lineFields[] = Ui::input('leftover_yd', 'Leftover (yd)', 'number'); $lineFields[] = Ui::input('rejected_yd', 'Rejected (yd)', 'number'); }
                    else { $lineFields[] = Ui::input('leftover_qty', 'Leftover pcs', 'number'); $lineFields[] = Ui::input('rejected_qty', 'Rejected pcs', 'number'); }
                    $lineFields[] = Ui::select('job_item_id', 'Order line', $jobOpts);
                    $f[] = ['type' => 'lines', 'name' => 'lines', 'label' => $cut ? 'Fabric to cut' : 'Cut pieces to pack', 'add' => false, 'title_field' => '_name', 'fields' => $lineFields];
                    $f[] = Ui::input('remarks', 'Remarks');
                    return $f;
                },
                'values' => function ($src, $ctx) {
                    $v = empty($ctx['_changed']) ? ['order_date' => now()->toDateString()] : [];
                    if (($ctx['_changed'] ?? '') !== 'location_id' || empty($ctx['location_id'])) return $v;
                    $svc = app(ProductionService::class);
                    $cut = ($ctx['type'] ?? 'cutting') === 'cutting';
                    $rows = $cut ? $svc->cuttable((int) $ctx['location_id']) : $svc->packable((int) $ctx['location_id']);
                    $v['lines'] = array_map(fn($r) => ['product_id' => $r['product_id'], 'lot_no' => $r['lot_no'], 'grade' => $r['grade'],
                        '_name' => $r['product'] . ' · lot ' . ($r['lot_no'] ?? '—') . ' ' . ($r['grade'] ?? '') . (!empty($r['pattern']) ? ' · ' . $r['pattern'] : ''),
                        '_avail' => $cut ? Ui::qty($r['qty_yd'], 2) . ' yd' : Ui::qty($r['qty'], 0) . ' pcs' . (!empty($r['put_up']) ? ' · ' . $r['put_up'] : ''),
                        'put_up_product_id' => '', 'pieces' => ''], $rows);
                    return $v;
                },
                'transform' => function ($in) {
                    $in['lines'] = array_values(array_map(fn($l) => array_map(fn($x) => $x === '' ? null : $x, $l),
                        array_filter($in['lines'] ?? [], fn($l) => (float) ($l['pieces'] ?? 0) > 0 || (float) ($l['leftover_yd'] ?? 0) > 0 || (float) ($l['rejected_yd'] ?? 0) > 0)));
                    return $in;
                },
            ],
            'bom' => [
                'title' => 'Packaging list per put-up', 'route' => 'production.bom.save', 'source' => 'production.bom',
                'source_query' => fn($ctx) => ['put_up' => $ctx['put_up_product_id'] ?? null], 'perm' => 'production_orders.edit',
                'notes' => 'Packaging material used per piece of each put-up; packing deducts it.',
                'fields' => fn($src, $ctx) => array_merge([Ui::req(Ui::select('put_up_product_id', 'Put-up', Ui::options($src['putUps'] ?? [], 'id', fn($p) => $p->name . ' (' . ($src['counts'][$p->id] ?? 0) . ' items)'), ['reload' => true]))],
                    empty($ctx['put_up_product_id']) ? [] : [['type' => 'lines', 'name' => 'rows', 'label' => 'Materials per piece', 'fields' => [
                        Ui::select('material_product_id', 'Material', Ui::options($src['materials'] ?? [], 'id', fn($m) => $m->name . ($m->sku ? ' (' . $m->sku . ')' : ''))),
                        Ui::input('qty_per_piece', 'Qty per piece', 'number')]]]),
                'values' => fn($src, $ctx) => empty($ctx['put_up_product_id']) ? [] : ['rows' => array_map(fn($r) => ['material_product_id' => (string) $r['product_id'],
                    'qty_per_piece' => $r['qty_per_piece']], $src['rows'] ?? [])],
            ],
        ];
    }
}
