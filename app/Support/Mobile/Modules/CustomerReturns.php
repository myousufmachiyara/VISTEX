<?php

namespace App\Support\Mobile\Modules;

use App\Services\CustomerReturnService;
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** Customer returns: delivered goods back into a warehouse (fresh or rejected); invoiced goods raise credit notes. */
class CustomerReturns extends Module
{
    public string $key = 'customer_returns';
    public string $title = 'Customer Returns';
    public string $icon = 'assignment_return';
    public string $group = 'Sales';
    public int $order = 50;
    public ?string $perm = 'customer_returns.index';
    public ?string $indexRoute = 'customer_returns.index';
    public ?string $showRoute = 'customer_returns.show';

    public function items(array $data, Request $r): iterable { return $data['returns'] ?? []; }
    public function row($x): array
    {
        return ['id' => $x->id, 'title' => $x->return_no, 'subtitle' => $x->customer->name ?? '', 'meta' => ($x->location->name ?? '') . ' · ' . Ui::qty($x->items->sum('quantity'), 3)
            . ($x->creditNotes->isNotEmpty() ? ' · ' . $x->creditNotes->pluck('credit_no')->implode(', ') : '') . ($x->reason ? ' · ' . $x->reason : ''), 'date' => Ui::date($x->return_date)];
    }
    public function createForms(): array { return [['form' => 'create', 'label' => 'New return']]; }

    public function detail(array $data, int $id): array
    {
        $x = $data['return'];
        $s = [Ui::fields(null, ['Customer' => $x->customer->name ?? null, 'Date' => Ui::date($x->return_date), 'Into' => $x->location->name ?? null, 'Reason' => $x->reason,
            'Cost' => Ui::money($x->cost_amount), 'By' => $x->creator->name ?? null, 'Remarks' => $x->remarks])];
        $s[] = Ui::table('Items', ['Item', 'Delivery', 'Lot', 'Condition', ['label' => 'Qty', 'align' => 'right']], $x->items->map(fn($i) => [$i->product->name ?? '',
            $i->stockMovementItem->stockMovement->movement_no ?? '', trim($i->lot_no . ' ' . $i->grade), ucfirst($i->condition), Ui::qty($i->quantity, 3)])->all());
        if ($x->creditNotes->isNotEmpty()) $s[] = Ui::links('Credit notes', $x->creditNotes->map(fn($n) => Ui::link('credit_notes', $n->id, $n->credit_no,
            'on ' . ($n->invoice->invoice_no ?? '') . ' · ' . $n->currency . ' ' . Ui::money($n->total)))->all());
        return ['title' => $x->return_no, 'subtitle' => $x->customer->name ?? '', 'sections' => $s];
    }

    public function forms(): array
    {
        return ['create' => [
            'title' => 'New customer return', 'route' => 'customer_returns.store', 'source' => 'customer_returns.create',
            'source_query' => fn($ctx) => ['customer_id' => $ctx['customer_id'] ?? null],
            'fields' => function ($src, $ctx) {
                $f = [Ui::req(Ui::select('customer_id', 'Customer', Ui::options($src['customers'] ?? []), ['reload' => true]))];
                if (empty($ctx['customer_id']) && empty($src['preset'])) return $f;
                return array_merge($f, [Ui::req(Ui::select('location_id', 'Return into', Ui::options($src['warehouses'] ?? []))), Ui::req(Ui::input('return_date', 'Date', 'date')),
                    Ui::input('reason', 'Reason'),
                    ['type' => 'lines', 'name' => 'lines', 'label' => 'Delivered goods', 'add' => false, 'title_field' => '_name', 'help' => 'Enter the quantity coming back; leave others blank.', 'fields' => [
                        Ui::input('stock_movement_item_id', '', 'hidden'), Ui::input('_info', 'Delivered / returned / invoiced', 'info'),
                        Ui::input('quantity', 'Return qty', 'number'), Ui::select('condition', 'Condition', Ui::pairs(['fresh' => 'Fresh (back to stock)', 'rejected' => 'Rejected']))]],
                    Ui::input('remarks', 'Remarks', 'textarea')]);
            },
            'values' => function ($src, $ctx) {
                $first = empty($ctx['_changed']);
                $v = $first ? ['return_date' => now()->toDateString(), 'customer_id' => (string) ($src['preset'] ?? ''), 'location_id' => (string) (collect($src['warehouses'] ?? [])->first()->id ?? '')] : [];
                $cust = (int) ($ctx['customer_id'] ?? ($v['customer_id'] ?? 0));
                if ($cust && ($first || $ctx['_changed'] === 'customer_id')) {
                    $v['lines'] = array_map(fn($l) => ['stock_movement_item_id' => $l['stock_movement_item_id'], '_name' => $l['product'] . ' · ' . $l['delivery_no'] . ' · ' . $l['date'],
                        '_info' => $l['order'] . ' · ' . Ui::qty($l['delivered'], 3) . ' / ' . Ui::qty($l['returned'], 3) . ' / ' . Ui::qty($l['invoiced'], 3) . ' ' . $l['unit'] . ' · can return ' . Ui::qty($l['can_return'], 3),
                        'quantity' => '', 'condition' => 'fresh'], app(CustomerReturnService::class)->returnable($cust));
                }
                return $v;
            },
            'transform' => function ($in) { $in['lines'] = array_values(array_filter($in['lines'] ?? [], fn($l) => (float) ($l['quantity'] ?? 0) > 0)); return $in; },
        ]];
    }
}
