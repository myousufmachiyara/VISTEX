<?php

namespace App\Support\Mobile\Modules;

use App\Models\{Customer, CustomerSkuRate, Product, ProductCategory};
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** Agreed SKU rates per customer (web: Customer SKU Rates — pick a customer, see each SKU's current rate). */
class CustomerSkuRates extends Module
{
    public string $key = 'customer_sku_rates';
    public string $title = 'Customer SKU Rates';
    public string $icon = 'price';
    public string $group = 'Catalog';
    public int $order = 50;
    public ?string $perm = 'customer_sku_rates.index';
    public ?string $indexRoute = 'customer_sku_rates.index';

    public function filters(array $data, Request $r): array
    {
        return [Ui::select('customer_id', 'Customer', Ui::options($data['customers'] ?? []))];
    }

    public function items(array $data, Request $r): iterable
    {
        if (empty($data['selectedCustomerId'])) {
            foreach ($data['customers'] ?? [] as $c) yield (object) ['kind' => 'customer', 'c' => $c];
            return;
        }
        foreach ($data['rates'] ?? [] as $row) yield (object) ['kind' => 'rate', 'p' => $row['product'], 'rate' => $row['rate'], 'cid' => $data['selectedCustomerId']];
    }

    public function row($i): array
    {
        if ($i->kind === 'customer') return ['id' => null, 'title' => $i->c->name, 'subtitle' => 'Pick this customer in the filter above to see its rates'];
        $r = $i->rate;
        return ['id' => null, 'title' => $i->p->name, 'subtitle' => $i->p->sku, 'amount' => $r !== null ? Ui::money($r) : 'No rate'];
    }

    public function createForms(): array { return [['form' => 'create', 'label' => 'Set a rate']]; }

    public function forms(): array
    {
        $sku = fn() => Product::active()->whereIn('category_id', ProductCategory::where('code', 'sku')->pluck('id'))->orderBy('name')->get();
        return ['create' => ['title' => 'Set SKU rate', 'route' => 'customer_sku_rates.store',
            'fields' => fn($s, $c) => [
                Ui::req(Ui::select('customer_id', 'Customer', Ui::options(Customer::active()->orderBy('name')->get()))),
                Ui::req(Ui::select('product_id', 'SKU', Ui::options($sku(), 'id', fn($p) => $p->name . ' (' . $p->sku . ')'))),
                Ui::req(Ui::input('rate', 'Rate', 'number')), Ui::req(Ui::input('effective_date', 'Effective from', 'date')),
                Ui::input('remarks', 'Remarks', 'textarea')],
            'values' => fn($s, $c) => ['effective_date' => now()->toDateString(), 'customer_id' => $c['customer_id'] ?? null]]];
    }
}
