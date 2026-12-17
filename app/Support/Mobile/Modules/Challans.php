<?php

namespace App\Support\Mobile\Modules;

use App\Support\Mobile\{Module, Ui};

/** Challans keep the app's own screens (photos, voice notes, direction picker); other records link here read-only. */
class Challans extends Module
{
    public string $key = 'challans';
    public string $title = 'Challans';
    public string $icon = 'shipping';
    public string $group = 'Purchase';
    public int $order = 20;
    public ?string $perm = 'challans.index';
    public ?string $native = 'challans';
    public ?string $showRoute = 'challans.show';
    public array $fileRoutes = ['challans.print'];

    public function detail(array $data, int $id): array
    {
        $c = $data['challan'];
        $po = $c->purchaseOrder;
        $s = [Ui::fields(null, ['PO' => $po->order_no ?? null, 'Vendor' => $po->vendor->name ?? ($c->vendor->name ?? $c->direct_vendor_name), 'Category' => $po->category->name ?? ($c->category->name ?? null),
            "Vendor's challan #" => $c->vendor_challan_no, 'Received' => Ui::date($c->received_date), 'Received by' => $c->receivedBy->name ?? null,
            'Vehicle' => $c->vehicle_no, 'Driver' => trim(($c->driver_name ?? '') . ' ' . ($c->driver_contact ?? '')) ?: null,
            'Decision' => $c->decision ? ucfirst(str_replace('_', ' ', $c->decision)) . ($c->decision_remarks ? ' — ' . $c->decision_remarks : '') : null,
            'Reviewed by' => $c->reviewedBy->name ?? null, 'Objection' => $c->has_objection ? $c->objection_remarks : null, 'Remarks' => $c->remarks])];
        $s[] = Ui::table('Items', ['Item', ['label' => 'Expected', 'align' => 'right'], ['label' => 'Received', 'align' => 'right'], ['label' => 'Accepted', 'align' => 'right'], ['label' => 'Rejected', 'align' => 'right']],
            $c->items->map(fn($i) => [$i->product->name ?? ($i->description ?? ''), Ui::qty($i->expected_qty, 3), Ui::qty($i->received_qty, 3), Ui::qty($i->accepted_qty, 3), Ui::qty($i->rejected_qty, 3)])->all());
        $links = [];
        if ($po) $links[] = Ui::link('purchase_orders', $po->id, $po->order_no, 'Purchase order');
        if ($c->receiving) $links[] = Ui::link('purchase_receivings', $c->receiving->id, $c->receiving->receiving_no, 'GRN');
        if ($links) $s[] = Ui::links('Related', $links);
        return ['title' => $c->challan_no, 'subtitle' => $po->vendor->name ?? '', 'status' => $c->status, 'sections' => $s];
    }

    public function actions(array $data, int $id): array { return [['label' => 'Print', 'print' => 'challans.print', 'params' => ['id' => $id]]]; }
}
