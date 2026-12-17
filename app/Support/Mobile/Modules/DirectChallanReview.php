<?php

namespace App\Support\Mobile\Modules;

use App\Models\{Challan, Product};
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/**
 * In-charge review of challans logged WITHOUT a PO (the app's own review screen handles PO challans):
 * link each line to stock or an expense, set who is owed, post — or reject. Same as the web "Review" page.
 */
class DirectChallanReview extends Module
{
    public string $key = 'direct_challan_review';
    public string $title = 'Review Without-PO Challans';
    public string $icon = 'fact_check';
    public string $group = 'Purchase';
    public int $order = 22;
    public ?string $perm = 'challans.index';

    public function visible(): bool
    {
        $u = auth()->user();
        return parent::visible() && ($u->hasRole('superadmin') || \App\Models\CategoryIncharge::where('user_id', $u->id)->exists());
    }
    public function detailWithoutRoute(): bool { return true; }

    public function items(array $data, Request $r): iterable
    {
        return Challan::awaitingInspection()->where('entry_type', 'direct')->with('category', 'receivedBy', 'directItems')
            ->forCategoryIncharge(auth()->user())->orderBy('received_date')->get();
    }
    public function row($c): array
    {
        return ['id' => $c->id, 'title' => $c->challan_no, 'subtitle' => $c->display_vendor_name, 'meta' => ($c->category->name ?? '') . ' · ' . $c->directItems->count() . ' items · by ' . ($c->receivedBy->name ?? ''),
            'status' => 'Awaiting review', 'amount' => Ui::money($c->directItems->sum('amount')), 'date' => Ui::date($c->received_date)];
    }

    private function challan(int $id): Challan
    {
        $c = Challan::with('directItems', 'category', 'receivedBy')->findOrFail($id);
        abort_unless($c->entry_type === 'direct', 404);
        abort_unless($c->canBeReviewedBy(auth()->user()), 403, 'Only the category incharge can review this challan.');
        return $c;
    }

    public function detail(array $data, int $id): array
    {
        $c = $this->challan($id);
        $s = [Ui::fields(null, ['Vendor (as written)' => $c->display_vendor_name, 'Category' => $c->category->name ?? null, "Vendor's challan #" => $c->vendor_challan_no,
            'Received' => Ui::date($c->received_date), 'Logged by' => $c->receivedBy->name ?? null, 'Vehicle' => $c->vehicle_no, 'Remarks' => $c->remarks,
            'Photos' => count($c->challan_images ?? []) ?: null])];
        $s[] = Ui::table('Items', ['Item', ['label' => 'Qty', 'align' => 'right'], ['label' => 'Rate', 'align' => 'right'], ['label' => 'Amount', 'align' => 'right']],
            $c->directItems->map(fn($i) => [$i->description, Ui::qty($i->quantity, 3) . ' ' . $i->unit, Ui::money($i->unit_price), Ui::money($i->amount)])->all(),
            ['Total', '', '', Ui::money($c->directItems->sum('amount'))]);
        if (!empty($c->challan_images)) {
            $s[] = Ui::links('Challan photos', array_map(fn($img, $n) => ['url' => \App\Support\Media::url($img), 'label' => 'Photo ' . ($n + 1), 'module' => '', 'id' => 0],
                $c->challan_images, array_keys($c->challan_images)));
        }
        return ['title' => $c->challan_no, 'subtitle' => $c->display_vendor_name, 'status' => $c->status === Challan::AWAITING ? 'Awaiting review' : $c->status, 'sections' => $s];
    }

    public function actions(array $data, int $id): array
    {
        $c = $this->challan($id);
        if ($c->status !== Challan::AWAITING) return [];
        return [
            $this->formAct('Review & post purchase', 'review', ['id' => $id], ['style' => 'primary']),
            $this->act('Reject', 'challans.reject_direct', ['id' => $id], ['style' => 'danger', 'prompt' => ['name' => 'reason', 'label' => 'Reason for rejecting', 'required' => true]]),
        ];
    }

    public function forms(): array
    {
        return ['review' => [
            'title' => fn($src) => 'Review ' . $src['challan']->challan_no, 'route' => 'challans.review_direct', 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
            'source' => 'challans.review_direct_form', 'source_params' => fn($ctx) => ['id' => $ctx['id'] ?? 0], 'perm' => 'challans.index',
            'notes' => 'Stock In adds the quantity to stock (value = amount) and debits the category\'s stock account. Expense debits the chosen expense account. The total is credited to the payable.',
            'fields' => fn($src) => [
                Ui::input('_total', 'Total', 'info', ['value' => Ui::money($src['challan']->directItems->sum('amount')) . ' · ' . $src['challan']->display_vendor_name]),
                Ui::select('payable_vendor_id', 'Payable to — vendor', Ui::options($src['vendors'] ?? []), ['help' => "Hits the vendor's ledger (Accounts Payable)."]),
                Ui::select('payable_account_id', '…or payable account', Ui::options($src['accounts'] ?? []), ['show_if' => ['field' => 'payable_vendor_id', 'in' => ['']], 'help' => 'Used only if no vendor is selected.']),
                Ui::select('paid_from_account_id', 'Paid from (optional)', Ui::options($src['accounts'] ?? []), ['help' => 'Petty cash / bank / staff — settles the payable now.']),
                Ui::req(Ui::select('location_id', 'Stock location', Ui::options($src['locations'] ?? []))),
                ['type' => 'lines', 'name' => 'items', 'label' => 'Items', 'add' => false, 'remove' => false, 'title_field' => '_name', 'fields' => [
                    Ui::input('id', '', 'hidden'), Ui::input('_info', 'Qty · rate · amount', 'info'),
                    Ui::req(Ui::select('treatment', 'Treatment', Ui::pairs(['stock' => 'Stock In', 'expense' => 'Expense']))),
                    Ui::select('product_category_id', 'Product category', Ui::options($src['categories'] ?? []), ['show_if' => ['field' => 'treatment', 'in' => ['stock']]]),
                    Ui::select('product_id', 'Product', [], ['options_from' => '_products', 'show_if' => ['field' => 'treatment', 'in' => ['stock']]]),
                    Ui::select('measurement_unit_id', 'Unit (for a new item)', Ui::options($src['units'] ?? [], 'id', fn($u) => $u->name . ' (' . $u->shortcode . ')'), ['show_if' => ['field' => 'treatment', 'in' => ['stock']]]),
                    Ui::select('expense_account_id', 'Expense account', Ui::options(\App\Models\ChartOfAccounts::active()->whereIn('account_type', ['expenses', 'expense', 'freight', 'service_cost', 'sampling', 'packaging'])->orderBy('name')->get(['id', 'name'])), ['show_if' => ['field' => 'treatment', 'in' => ['expense']]]),
                ]],
            ],
            'values' => function ($src) {
                $c = $src['challan'];
                $vendor = collect($src['vendors'] ?? [])->first(fn($v) => strcasecmp(trim($v->name), trim((string) $c->display_vendor_name)) === 0);
                $products = Product::where('category_id', $c->category_id)->orderBy('name')->get(['id', 'name']);
                return ['payable_vendor_id' => (string) ($vendor->id ?? ''), 'location_id' => (string) (collect($src['locations'] ?? [])->first()->id ?? ''),
                    'items' => $c->directItems->map(function ($i) use ($c, $products, $src) {
                        $unit = collect($src['units'] ?? [])->first(fn($u) => strcasecmp($u->shortcode, (string) $i->unit) === 0 || strcasecmp($u->name, (string) $i->unit) === 0);
                        $match = $products->first(fn($p) => strcasecmp(trim($p->name), trim($i->description)) === 0);
                        return ['id' => $i->id, '_name' => $i->description, '_info' => Ui::qty($i->quantity, 3) . ' ' . $i->unit . ' · ' . Ui::money($i->unit_price) . ' · ' . Ui::money($i->amount),
                            'treatment' => 'stock', 'product_category_id' => (string) ($c->category_id ?? ''), 'product_id' => $match ? (string) $match->id : 'new',
                            '_products' => array_merge([['value' => 'new', 'label' => '➕ Create new item "' . $i->description . '"']], $products->map(fn($p) => ['value' => (string) $p->id, 'label' => $p->name])->all()),
                            'measurement_unit_id' => (string) ($unit->id ?? ''), 'expense_account_id' => ''];
                    })->all()];
            },
            'transform' => function ($in) {
                foreach (['payable_vendor_id', 'payable_account_id', 'paid_from_account_id'] as $k) if (($in[$k] ?? '') === '') $in[$k] = null;
                foreach ($in['items'] ?? [] as $n => $l) foreach ($l as $k => $v) if ($v === '' && $k !== 'product_id') $in['items'][$n][$k] = null;
                return $in;
            },
        ]];
    }
}
