<?php

namespace App\Support\Mobile\Modules;

use App\Models\Issuance;
use App\Support\Mobile\{Module, Ui};

/** A yarn issuance as the gatekeeper sees it at the gate (needs only the gate permission): check the yarn and let it out. */
class GateYarn extends Module
{
    public string $key = 'gate_yarn';
    public string $title = 'Yarn at the Gate';
    public string $icon = 'door_front';
    public string $group = 'Production';
    public ?string $perm = 'stock_movements.gate';
    public bool $inMenu = false;

    public function detailWithoutRoute(): bool { return true; }

    private function issuance(int $id): Issuance
    {
        $i = Issuance::with('items.product.measurementUnit', 'purchaseOrder.vendor', 'sourceLocation', 'gateOutUser')->findOrFail($id);
        abort_unless($i->needsGatePass(), 404, 'Only yarn issuances go through the gate.');
        return $i;
    }

    public function detail(array $data, int $id): array
    {
        $i = $this->issuance($id);
        $s = [Ui::fields(null, ['Weaving PO' => $i->purchaseOrder->order_no ?? null, 'To (weaver)' => $i->purchaseOrder->vendor->name ?? null, 'From' => $i->sourceLocation->name ?? null,
            'Issue date' => Ui::date($i->issue_date), 'Vehicle' => $i->vehicle_no, 'Driver' => trim(($i->driver_name ?? '') . ' ' . ($i->driver_contact ?? '')) ?: null,
            'Total bags' => $i->no_of_bags !== null ? Ui::qty($i->no_of_bags, 2) : null, 'Prepared by' => $i->prepared_by_name,
            'Left the gate' => $i->gate_out_at ? $i->gate_out_at->format('d-M-Y H:i') . ($i->gateOutUser ? ' · ' . $i->gateOutUser->name : ' · issued before the gate check') . ($i->gate_remarks ? ' · ' . $i->gate_remarks : '') : null,
            'Remarks' => $i->remarks])];
        $s[] = Ui::table('Yarn to check', ['Yarn', 'Lot', ['label' => 'Qty', 'align' => 'right'], ['label' => 'Bags', 'align' => 'right']],
            $i->items->map(fn($it) => [$it->product->name ?? '', $it->lot_no, Ui::qty($it->quantity, 3) . ' ' . ($it->product->measurementUnit->shortcode ?? ''), $it->bags !== null ? Ui::qty($it->bags, 2) : ''])->all(),
            ['Total', '', Ui::qty($i->total_quantity, 3), $i->no_of_bags !== null ? Ui::qty($i->no_of_bags, 2) : '']);
        return ['title' => $i->issue_no, 'subtitle' => 'Yarn issuance · gate pass', 'status' => $i->gate_out_at ? 'Left' : 'Waiting at the gate', 'sections' => $s];
    }

    public function actions(array $data, int $id): array
    {
        $i = $this->issuance($id);
        $a = [];
        if ($i->awaitsGate()) $a[] = $this->formAct('Check & let out', 'gate_out', ['id' => $id], ['style' => 'primary']);
        if ($this->can('issuances.print')) $a[] = ['label' => 'Print gate pass', 'print' => 'issuances.print', 'params' => ['id' => $id]];
        return $a;
    }

    public function forms(): array
    {
        return ['gate_out' => ['title' => 'Gate out — yarn', 'route' => 'issuances.gate_out', 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
            'notes' => 'Count the bags against the issuance before letting the vehicle out.',
            'fields' => fn() => [Ui::input('vehicle_no', 'Vehicle no'), Ui::input('driver_name', 'Driver name'), Ui::input('driver_contact', 'Driver contact', 'phone'), Ui::input('gate_remarks', 'Gate remarks', 'textarea')],
            'values' => function ($src, $ctx) { $i = Issuance::find($ctx['id'] ?? 0); return ['vehicle_no' => $i->vehicle_no ?? '', 'driver_name' => $i->driver_name ?? '', 'driver_contact' => $i->driver_contact ?? '']; },
            'confirm' => 'Let this yarn out through the gate?']];
    }
}
