<?php

namespace App\Support\Mobile\Modules;

use App\Models\{MillBill, Vendor};
use App\Services\MillBillService;
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** Mill bills — the mill's processing bill matched to its unbilled GRNs. */
class MillBills extends Module
{
    public string $key = 'mill_bills';
    public string $title = 'Mill Bills';
    public string $icon = 'receipt';
    public string $group = 'Purchase';
    public int $order = 50;
    public ?string $perm = 'mill_bills.index';
    public ?string $indexRoute = 'mill_bills.index';
    public ?string $showRoute = 'mill_bills.show';
    public array $fileRoutes = ['mill_bills.print'];

    public function items(array $data, Request $r): iterable { return $data['bills'] ?? []; }
    public function row($b): array
    {
        return ['id' => $b->id, 'title' => $b->bill_no, 'subtitle' => $b->vendor->name ?? '', 'meta' => 'Mill bill # ' . $b->vendor_bill_no . ' · ' . Ui::qty($b->meters, 3) . ' m',
            'status' => $b->status, 'amount' => Ui::money($b->total), 'date' => Ui::date($b->bill_date)];
    }
    public function filters(array $data, Request $r): array
    {
        return [Ui::select('vendor_id', 'Mill', Ui::options($data['vendors'] ?? [])), Ui::select('status', 'Status', Ui::pairs(['Posted' => 'Posted', 'Cancelled' => 'Cancelled']))];
    }
    public function createForms(): array { return [['form' => 'create', 'label' => 'Enter mill bill']]; }

    public function detail(array $data, int $id): array
    {
        $b = $data['bill'];
        $s = [Ui::fields(null, ['Mill' => $b->vendor->name ?? null, "Mill's bill #" => $b->vendor_bill_no, 'Bill date' => Ui::date($b->bill_date), 'Due' => Ui::date($b->due_date),
            'Meters' => Ui::qty($b->meters, 3), 'Charge' => Ui::money($b->charge_amount), 'GST' => Ui::money($b->gst_amount), 'Total' => Ui::money($b->total),
            "Mill's amount" => Ui::money($b->vendor_bill_amount), 'Payment' => $data['pdc'] ? $data['pdc']->pdc_no . ', due ' . Ui::date($data['pdc']->due_date) : null,
            'Entered by' => $b->creator->name ?? null, 'Remarks' => $b->remarks])];
        $s[] = Ui::table('GRNs', ['GRN', 'PO', ['label' => 'Meters', 'align' => 'right'], ['label' => 'Rate', 'align' => 'right'], ['label' => 'Charge', 'align' => 'right'], ['label' => 'GST', 'align' => 'right']],
            $b->items->map(fn($i) => [$i->receiving->receiving_no ?? '', $i->purchaseOrder->order_no ?? '', Ui::qty($i->meters, 3), Ui::qty($i->rate, 4), Ui::money($i->charge_amount), Ui::money($i->gst_amount)])->all());
        $s[] = Ui::links(null, $b->items->map(fn($i) => Ui::link('purchase_receivings', $i->purchase_receiving_id, $i->receiving->receiving_no ?? '', 'GRN'))->all());
        return ['title' => $b->bill_no, 'subtitle' => $b->vendor->name ?? '', 'status' => $b->status, 'sections' => $s];
    }

    public function actions(array $data, int $id): array
    {
        $a = [['label' => 'Print', 'print' => 'mill_bills.print', 'params' => ['id' => $id]]];
        if (!$data['bill']->isCancelled()) $a[] = $this->act('Cancel bill', 'mill_bills.cancel', ['id' => $id],
            ['style' => 'danger', 'confirm' => 'Cancel ' . $data['bill']->bill_no . '? The payable is reversed and its GRNs can be billed again.']);
        return $a;
    }

    public function forms(): array
    {
        return ['create' => [
            'title' => 'Enter mill bill', 'route' => 'mill_bills.store', 'source' => 'mill_bills.create',
            'fields' => function ($src, $ctx) {
                $f = [Ui::req(Ui::select('vendor_id', 'Mill', Ui::options($src['vendors'] ?? [], 'id', fn($v) => $v->name . ' (' . ($src['waiting'][$v->id] ?? 0) . ' GRNs)'), ['reload' => true]))];
                if (empty($ctx['vendor_id'])) return $f;
                $lines = app(MillBillService::class)->unbilled((int) $ctx['vendor_id']);
                $f[] = Ui::req(Ui::input('receivings', 'GRNs on this bill', 'multiselect', ['options' => $lines->map(fn($l) => ['value' => (string) $l['receiving']->id,
                    'label' => $l['receiving']->receiving_no . ' · ' . ($l['po']->order_no ?? '') . ' · ' . Ui::qty($l['meters'], 3) . ' m · ' . Ui::money($l['total'])])->values()->all()]));
                $f[] = Ui::req(Ui::input('vendor_bill_no', "Mill's bill number"));
                $f[] = Ui::req(Ui::input('bill_date', 'Bill date', 'date'));
                $f[] = Ui::req(Ui::input('vendor_bill_amount', "Mill's bill amount", 'number'));
                $f[] = Ui::input('remarks', 'Remarks', 'textarea');
                return $f;
            },
            'values' => fn($src, $ctx) => ['bill_date' => now()->toDateString()],
            'preview' => function ($v) {
                $ids = array_map('intval', (array) ($v['receivings'] ?? []));
                if (!$ids || empty($v['vendor_id'])) return ['sections' => [Ui::text(null, 'Pick the mill and its GRNs.')]];
                $lines = app(MillBillService::class)->unbilled((int) $v['vendor_id'], $ids);
                $tot = $lines->sum('total');
                return ['title' => 'Bill check', 'sections' => [
                    Ui::table(null, ['GRN', ['label' => 'Meters', 'align' => 'right'], ['label' => 'Charge', 'align' => 'right'], ['label' => 'GST', 'align' => 'right'], ['label' => 'Total', 'align' => 'right']],
                        $lines->map(fn($l) => [$l['receiving']->receiving_no, Ui::qty($l['meters'], 3), Ui::money($l['charge']), Ui::money($l['gst']), Ui::money($l['total'])])->all(),
                        ['Total', Ui::qty($lines->sum('meters'), 3), Ui::money($lines->sum('charge')), Ui::money($lines->sum('gst')), Ui::money($tot)]),
                    Ui::fields(null, ["Mill's amount" => Ui::money($v['vendor_bill_amount'] ?? 0), 'Difference' => Ui::money((float) ($v['vendor_bill_amount'] ?? 0) - $tot)]),
                ]];
            },
        ]];
    }
}
