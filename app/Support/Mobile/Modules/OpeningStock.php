<?php

namespace App\Support\Mobile\Modules;

use App\Models\OpeningStock as Doc;
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** Opening stock at go-live — own warehouses and greige lying at the mills; draft → approve posts stock. */
class OpeningStock extends Module
{
    public string $key = 'opening_stock';
    public string $title = 'Opening Stock';
    public string $icon = 'inventory_2';
    public string $group = 'Production';
    public int $order = 10;
    public ?string $perm = 'opening_stock.index';
    public ?string $indexRoute = 'opening_stock.index';
    public ?string $showRoute = 'opening_stock.show';
    public array $targetRoutes = ['opening_stock.edit'];

    public function items(array $data, Request $r): iterable { return $data['docs'] ?? []; }
    public function row($d): array
    {
        return ['id' => $d->id, 'title' => $d->doc_no, 'subtitle' => $d->remarks, 'meta' => $d->items_count . ' lines · ' . Ui::qty($d->total_quantity, 3),
            'status' => $d->status, 'amount' => Ui::money($d->total_amount), 'date' => Ui::date($d->posting_date)];
    }
    public function filters(array $data, Request $r): array { return [Ui::select('status', 'Status', Ui::pairs(['Draft' => 'Draft', 'Approved' => 'Approved']))]; }

    public function detail(array $data, int $id): array
    {
        $d = $data['doc'];
        $s = [Ui::fields(null, ['Posting date' => Ui::date($d->posting_date), 'Lines' => $d->items->count(), 'Total qty' => Ui::qty($d->total_quantity, 3),
            'Total amount' => Ui::money($d->total_amount), 'Created by' => $d->creator->name ?? null, 'Approved by' => $d->approver ? $d->approver->name . ' · ' . Ui::date($d->approved_at) : null,
            'Remarks' => $d->remarks])];
        $s[] = Ui::table('Lines', ['Location', 'Product', 'Lot', ['label' => 'Bags', 'align' => 'right'], ['label' => 'Qty', 'align' => 'right'], ['label' => 'Rate', 'align' => 'right'], ['label' => 'Amount', 'align' => 'right'], 'Supplier'],
            $d->items->map(fn($i) => [($i->location->name ?? '') . ($i->location?->vendor ? ' (' . $i->location->vendor->name . ')' : ''), $i->product->name ?? '', $i->lot_no,
                Ui::qty($i->bags, 2), Ui::qty($i->quantity, 3) . ' ' . ($i->product->measurementUnit->shortcode ?? ''), Ui::qty($i->rate, 4), Ui::money($i->amount), $i->supplier_name])->all());
        if ($data['voucher'] ?? null) {
            $v = $data['voucher'];
            $s[] = Ui::table('Voucher ' . $v->voucher_no, ['Account', ['label' => 'Debit', 'align' => 'right'], ['label' => 'Credit', 'align' => 'right']],
                $v->entries->map(fn($e) => [$e->account->name ?? '', Ui::money($e->debit), Ui::money($e->credit)])->all());
        }
        return ['title' => $d->doc_no, 'subtitle' => Ui::date($d->posting_date), 'status' => $d->status, 'sections' => $s];
    }

    public function actions(array $data, int $id): array
    {
        $d = $data['doc'];
        if (!$d->isDraft()) return [];
        return [
            $this->formAct('Edit', 'edit', ['id' => $id]),
            $this->act('Approve & post stock', 'opening_stock.approve', ['id' => $id], ['style' => 'primary', 'confirm' => 'Approve ' . $d->doc_no . '? The stock is posted and the document is locked.']),
            $this->act('Delete draft', 'opening_stock.destroy', ['id' => $id], ['style' => 'danger', 'confirm' => 'Delete draft ' . $d->doc_no . '?']),
        ];
    }

    public function forms(): array
    {
        $fields = fn($src) => [
            Ui::req(Ui::input('posting_date', 'Posting date', 'date')),
            Ui::input('remarks', 'Remarks', 'text', ['help' => 'e.g. Greige at process mills as per stock report']),
            ['type' => 'lines', 'name' => 'items', 'label' => 'Stock lines', 'min' => 1, 'help' => 'Excel import is on the web page.', 'fields' => [
                Ui::req(Ui::select('location_id', 'Location', Ui::options($src['locations'] ?? [], 'id', fn($l) => $l->name . ($l->vendor ? ' (' . $l->vendor->name . ' — mill)' : '')))),
                Ui::req(Ui::select('product_id', 'Product', array_map(fn($p) => ['value' => (string) $p['id'], 'label' => $p['name'] . ' · ' . $p['category'] . ($p['unit'] ? ' (' . $p['unit'] . ')' : '')],
                    collect($src['products'] ?? [])->all()))),
                Ui::input('lot_no', 'Lot #', 'text', ['help' => 'Blank = auto']), Ui::input('bags', 'Bags', 'number'),
                Ui::req(Ui::input('quantity', 'Quantity', 'number')), Ui::input('rate', 'Rate', 'number'),
                Ui::input('supplier_name', 'Supplier / weaver'), Ui::input('remarks', 'Remarks')]],
        ];
        $clean = function ($in) {
            foreach ($in['items'] ?? [] as $i => $l) foreach ($l as $k => $v) if ($v === '') $in['items'][$i][$k] = null;
            return $in;
        };
        return [
            'create' => ['title' => 'New opening stock', 'route' => 'opening_stock.store', 'source' => 'opening_stock.create', 'fields' => $fields,
                'values' => fn() => ['posting_date' => now()->toDateString()], 'transform' => $clean, 'submit_label' => 'Save as Draft'],
            'edit' => ['title' => fn($src) => 'Edit ' . $src['doc']->doc_no, 'route' => 'opening_stock.update', 'method' => 'PUT', 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
                'source' => 'opening_stock.edit', 'source_params' => fn($ctx) => ['id' => $ctx['id'] ?? 0], 'fields' => $fields, 'transform' => $clean,
                'values' => fn($src) => ['posting_date' => Ui::ymd($src['doc']->posting_date), 'remarks' => $src['doc']->remarks,
                    'items' => array_map(function ($l) {
                        foreach (['bags', 'quantity', 'rate'] as $k) if (isset($l[$k]) && $l[$k] !== '') $l[$k] = (string) (float) $l[$k];
                        return array_merge($l, ['location_id' => (string) $l['location_id'], 'product_id' => (string) $l['product_id']]);
                    }, $src['lines'] ?? [])]],
        ];
    }
}
