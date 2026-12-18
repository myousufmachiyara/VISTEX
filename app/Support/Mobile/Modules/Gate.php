<?php

namespace App\Support\Mobile\Modules;

use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** Gatekeeper: gate passes waiting to leave, and today's exits. Each opens the stock movement. */
class Gate extends Module
{
    public string $key = 'gate';
    public string $title = 'Gate Out';
    public string $icon = 'door_front';
    public string $group = 'Production';
    public int $order = 45;
    public ?string $perm = 'stock_movements.gate';
    public ?string $indexRoute = 'stock_movements.gate';

    public function detailWithoutRoute(): bool { return true; }
    public function items(array $data, Request $r): iterable
    {
        return collect($data['waiting'] ?? [])->map(fn($m) => ['m' => $m, 'w' => true])
            ->concat(collect($data['yarnWaiting'] ?? [])->map(fn($i) => ['i' => $i, 'w' => true]))
            ->concat(collect($data['today'] ?? [])->map(fn($m) => ['m' => $m, 'w' => false]))
            ->concat(collect($data['yarnToday'] ?? [])->map(fn($i) => ['i' => $i, 'w' => false]));
    }
    public function row($x): array
    {
        if (isset($x['i'])) { // yarn issuance: yarn leaving for the weaver
            $i = $x['i'];
            return ['id' => $i->id, 'module' => 'gate_yarn', 'title' => $i->issue_no . ' · Yarn', 'subtitle' => ($i->sourceLocation->name ?? '') . ' → ' . ($i->purchaseOrder->vendor->name ?? 'weaver'),
                'meta' => $x['w'] ? 'Yarn issuance waiting at the gate · ' . ($i->purchaseOrder->order_no ?? '') : 'Left ' . $i->gate_out_at?->format('H:i') . ($i->gateOutUser ? ' · ' . $i->gateOutUser->name : ' · issued before the gate check'),
                'status' => $x['w'] ? 'Waiting' : 'Left', 'date' => Ui::date($i->issue_date)];
        }
        $m = $x['m'];
        return ['id' => $m->id, 'module' => 'stock_movements', 'title' => $m->movement_no, 'subtitle' => ($m->fromLocation->name ?? '') . ' → ' . $m->destination_name,
            'meta' => $x['w'] ? 'Waiting at the gate · approved ' . $m->approved_at?->format('d-M H:i') : 'Left ' . $m->dispatched_at?->format('H:i') . ' · ' . ($m->dispatcher->name ?? ''),
            'status' => $x['w'] ? 'Waiting' : $m->status_label, 'date' => Ui::date($m->movement_date)];
    }
}
