<?php

namespace App\Services;

use App\Models\{Location, LocationStockLedger, Product, StockMovement, StockMovementItem};
use Illuminate\Support\Facades\DB;

/**
 * Stock transfer with gate pass.
 *   create   → Pending
 *   approve  → Approved (gate pass issued); vendor → warehouse is dispatched at once
 *   dispatch → Dispatched: gate verified the exit; stock leaves the source (oldest lot first) and is in transit
 *   receive  → Received: destination in-charge confirms; a mill destination gives its own lot #
 */
class StockMovementService
{
    public function __construct(
        private DocumentNumberService $numberService,
        private NotificationService $notifications,
    ) {}

    public function create(array $data, array $items, ?int $userId = null): StockMovement
    {
        return DB::transaction(function () use ($data, $items, $userId) {
            $items = array_values(array_filter($items, fn($i) => (float) ($i['quantity'] ?? 0) > 0 && !empty($i['product_id'])));
            if (empty($items)) throw new \Exception('Enter at least one item to move.');

            $type = $data['movement_type'];
            $from = Location::findOrFail($data['from_location_id']);
            if ($type === StockMovement::SALE) {
                // Sale delivery: from our warehouse to a customer (no destination location)
                if ($from->vendor_id) throw new \Exception('Sale deliveries leave from one of our warehouses.');
                if (empty($data['customer_id'])) throw new \Exception('A sale delivery needs a customer.');
                $to = null;
            } else {
                $to = Location::findOrFail($data['to_location_id']);
                $this->assertLocations($type, $from, $to);
            }

            $this->checkStock($from, $items);

            $movement = StockMovement::create([
                'movement_no'       => $this->numberService->next('stock_movement', 'stock_movements', 'movement_no', 'SM'),
                'movement_type'     => $type,
                'from_location_id'  => $from->id,
                'to_location_id'    => $to?->id,
                'purchase_order_id' => $data['purchase_order_id'] ?? null,
                'sale_order_id'     => $data['sale_order_id'] ?? null,
                'job_id'            => $data['job_id'] ?? null,
                'packing_list_id'   => $data['packing_list_id'] ?? null,
                'customer_id'       => $data['customer_id'] ?? null,
                'movement_date'     => $data['movement_date'],
                'status'            => StockMovement::PENDING,
                'remarks'           => $data['remarks'] ?? null,
                'attachments'       => $data['attachments'] ?? null,
                'created_by'        => $userId,
                'updated_by'        => $userId,
            ]);

            foreach ($items as $item) {
                StockMovementItem::create([
                    'stock_movement_id' => $movement->id,
                    'product_id'        => $item['product_id'],
                    'source_lot_no'     => ($item['source_lot_no'] ?? '') !== '' ? $item['source_lot_no'] : null,
                    'source_status'     => $this->sourceStatus($item),
                    'source_grade'      => $this->sourceGrade($item),
                    'sale_order_item_id' => $item['sale_order_item_id'] ?? null,
                    'job_item_id'        => $item['job_item_id'] ?? null,
                    'cutting_program_line_id' => $item['cutting_program_line_id'] ?? null,
                    'quantity'          => round((float) $item['quantity'], 3),
                    'amount'            => 0, // valued at dispatch
                ]);
            }

            $this->notifyLocation($from, 'stock_movement_pending', $type === StockMovement::SALE ? 'Sale Delivery to Approve' : 'Stock Movement to Approve',
                "{$movement->movement_no}: {$from->name} → {$movement->destination_name} needs your approval.", $movement->id);

            return $movement->load('items.product', 'fromLocation', 'toLocation', 'customer');
        });
    }

    /** Stock check: what's at the source minus what other open movements already hold (switch: config/stock.php). */
    private function checkStock(Location $from, array $items, ?int $exceptId = null): void
    {
        // Stock check: what's at the source minus what other open movements already hold
        $want = [];
        foreach ($items as $i) {
            $k = implode('|', [$i['product_id'], $i['source_lot_no'] ?? '', $this->sourceStatus($i), $this->sourceGrade($i) ?? '']);
            $want[$k] = ($want[$k] ?? 0) + (float) $i['quantity'];
        }
        // (temporarily switched off in config/stock.php — check_movement_availability)
        foreach (config('stock.check_movement_availability', true) ? $want : [] as $k => $qty) {
            [$productId, $lot, $status, $grade] = explode('|', $k);
            $lot = $lot === '' ? null : $lot; $grade = $grade === '' ? null : $grade;
            $free = LocationStockLedger::balance($from->id, (int) $productId, $status, $lot, $grade) - $this->held($from->id, (int) $productId, $lot, $exceptId, $status, $grade);
            if ($qty > $free + 0.001) {
                $name = Product::find($productId)->name ?? 'item';
                $what = ($status === 'reprocess' ? ' on reprocess hold' : ($status === 'packed' ? ' packed' : '')) . ($grade ? " grade {$grade}" : '');
                throw new \Exception("Not enough {$name}{$what} at {$from->name}" . ($lot ? " (lot {$lot})" : '') . ' — free stock ' . round(max(0, $free), 3) . ", requested {$qty}.");
            }
        }
    }

    /** Correct a movement still waiting for approval: header and items are replaced. */
    public function update(StockMovement $movement, array $data, array $items, int $userId): StockMovement
    {
        return DB::transaction(function () use ($movement, $data, $items, $userId) {
            $movement = StockMovement::lockForUpdate()->findOrFail($movement->id);
            if ($movement->status !== StockMovement::PENDING) throw new \Exception("Only a Pending movement can be edited — this one is {$movement->status_label}.");
            if ($movement->isSale() || $movement->packing_list_id) throw new \Exception('Dispatches made from a packing list / sale cannot be edited here.');
            $items = array_values(array_filter($items, fn($i) => (float) ($i['quantity'] ?? 0) > 0 && !empty($i['product_id'])));
            if (empty($items)) throw new \Exception('Enter at least one item to move.');

            $type = $data['movement_type'];
            $from = Location::findOrFail($data['from_location_id']);
            $to = Location::findOrFail($data['to_location_id']);
            $this->assertLocations($type, $from, $to);
            $this->checkStock($from, $items, $movement->id);

            $movement->update([
                'movement_type' => $type, 'from_location_id' => $from->id, 'to_location_id' => $to->id,
                'purchase_order_id' => $type === 'warehouse_to_vendor' ? ($data['purchase_order_id'] ?? null) : null,
                'movement_date' => $data['movement_date'], 'remarks' => $data['remarks'] ?? null,
                'attachments' => array_merge($movement->attachments ?? [], $data['attachments'] ?? []) ?: null,
                'rejection_reason' => null, 'updated_by' => $userId,
            ]);
            $movement->items()->delete();
            foreach ($items as $item) {
                StockMovementItem::create([
                    'stock_movement_id' => $movement->id, 'product_id' => $item['product_id'],
                    'source_lot_no' => ($item['source_lot_no'] ?? '') !== '' ? $item['source_lot_no'] : null,
                    'source_status' => $this->sourceStatus($item), 'source_grade' => $this->sourceGrade($item),
                    'quantity' => round((float) $item['quantity'], 3), 'amount' => 0,
                ]);
            }
            $this->notifyLocation($from, 'stock_movement_pending', 'Stock Movement to Approve',
                "{$movement->movement_no} was corrected: {$from->name} → {$movement->fresh()->destination_name} needs your approval.", $movement->id);
            return $movement->fresh('items.product');
        });
    }

    /** Approved by mistake: back to Pending (gate pass withdrawn) — only while the goods have not left the gate. */
    public function revertApproval(StockMovement $movement, int $userId, string $reason): StockMovement
    {
        return DB::transaction(function () use ($movement, $userId, $reason) {
            $movement = StockMovement::lockForUpdate()->findOrFail($movement->id);
            if ($movement->status !== StockMovement::APPROVED) {
                throw new \Exception($movement->status === StockMovement::PENDING ? 'This movement is not approved yet.' : "Goods have already left — this movement is {$movement->status_label}.");
            }
            $by = \App\Models\User::find($userId)?->name;
            $movement->update(['status' => StockMovement::PENDING, 'approved_by' => null, 'approved_at' => null, 'updated_by' => $userId,
                'rejection_reason' => 'Approval reverted' . ($by ? ' by ' . $by : '') . ' on ' . now()->format('d-M-Y') . ': ' . $reason]);
            if ($movement->created_by && (int) $movement->created_by !== $userId) {
                $this->notifications->notifyUsers([$movement->created_by], 'stock_movement_reverted', 'Gate Pass Withdrawn',
                    "{$movement->movement_no} is back to Pending: {$reason}", 'stock_movement', $movement->id);
            }
            return $movement->fresh();
        });
    }

    private function assertLocations(string $type, Location $from, Location $to): void
    {
        if ($from->id === $to->id) throw new \Exception('From and To locations must be different.');
        $fromVendor = (bool) $from->vendor_id; $toVendor = (bool) $to->vendor_id;
        $ok = match ($type) {
            'warehouse_to_warehouse' => !$fromVendor && !$toVendor,
            'warehouse_to_vendor'    => !$fromVendor && $toVendor,
            'vendor_to_warehouse'    => $fromVendor && !$toVendor,
            default                  => false,
        };
        if (!$ok) throw new \Exception('The selected locations do not match the movement type ' . (StockMovement::TYPES[$type] ?? $type) . '.');
    }

    // Quantity already promised to open (not yet dispatched) movements from this location
    // Packed = finished goods on a finalized packing list (production flow); dispatched by grade like fresh stock
    private function sourceStatus(array $i): string { return in_array($i['source_status'] ?? 'fresh', ['reprocess', 'packed'], true) ? $i['source_status'] : 'fresh'; }
    private function sourceGrade(array $i): ?string
    {
        $g = strtoupper(trim((string) ($i['source_grade'] ?? '')));
        return (in_array($this->sourceStatus($i), ['fresh', 'packed'], true) && in_array($g, ['A', 'B', 'C'], true)) ? $g : null;
    }

    private function held(int $locationId, int $productId, ?string $lot, ?int $exceptId = null, string $status = 'fresh', ?string $grade = null): float
    {
        return (float) StockMovementItem::where('product_id', $productId)->where('source_status', $status)
            ->when($grade, fn($q) => $q->where('source_grade', $grade))
            ->when($lot !== null, fn($q) => $q->where('source_lot_no', $lot))
            ->whereHas('stockMovement', fn($q) => $q->where('from_location_id', $locationId)
                ->whereIn('status', [StockMovement::PENDING, StockMovement::APPROVED])
                ->when($exceptId, fn($q2) => $q2->where('id', '!=', $exceptId)))
            ->sum('quantity');
    }

    public function approve(StockMovement $movement, int $userId): StockMovement
    {
        return DB::transaction(function () use ($movement, $userId) {
            $movement = StockMovement::lockForUpdate()->findOrFail($movement->id);
            if ($movement->status !== StockMovement::PENDING) throw new \Exception("This movement is already {$movement->status_label}.");

            $movement->update(['status' => StockMovement::APPROVED, 'approved_by' => $userId, 'approved_at' => now(), 'updated_by' => $userId]);

            // Leaving a vendor's premises: there is no gate of ours to pass, so it is on its way now
            if (!$movement->needsGateExit()) return $this->dispatch($movement, [], $userId);

            $this->notifications->notifyRole('gatekeeper', 'gate_pass_issued', 'Gate Pass Issued',
                "{$movement->movement_no}: {$movement->fromLocation->name} → {$movement->destination_name} may leave after gate check.", 'stock_movement', $movement->id);
            return $movement->fresh();
        });
    }

    /** Gate check passed: stock leaves the source and is in transit to the destination. */
    public function dispatch(StockMovement $movement, array $gate, int $userId): StockMovement
    {
        return DB::transaction(function () use ($movement, $gate, $userId) {
            $movement = StockMovement::with('items.product', 'fromLocation', 'toLocation')->lockForUpdate()->findOrFail($movement->id);
            if ($movement->status !== StockMovement::APPROVED) {
                throw new \Exception($movement->status === StockMovement::PENDING ? 'This gate pass has not been approved yet.' : "This movement is already {$movement->status_label}.");
            }

            $this->postOut($movement);

            $clean = fn($v) => ($v = trim((string) $v)) === '' ? null : $v;
            $vehicle = $clean($gate['vehicle_no'] ?? null);
            $movement->update([
                'status'         => StockMovement::DISPATCHED,
                'vehicle_no'     => $vehicle ? strtoupper($vehicle) : null,
                'driver_name'    => $clean($gate['driver_name'] ?? null),
                'driver_contact' => $clean($gate['driver_contact'] ?? null),
                'gate_images'    => $gate['gate_images'] ?? null,
                'gate_remarks'   => $clean($gate['gate_remarks'] ?? null),
                'dispatched_by'  => $userId,
                'dispatched_at'  => now(),
                'updated_by'     => $userId,
            ]);

            // Sale delivery: handed over at our gate — delivered, cost of goods sold, sale order updated
            if ($movement->isSale()) {
                $movement->update(['status' => StockMovement::RECEIVED, 'received_by' => $userId, 'received_at' => now()]);
                app(SaleOrderService::class)->delivered($movement->fresh(array_filter(['items.product.category', $movement->sale_order_id ? 'saleOrder' : null, 'job'])), $userId);
                return $movement->fresh('items.product');
            }

            $this->notifyLocation($movement->toLocation, 'stock_movement_dispatched', 'Stock On The Way',
                "{$movement->movement_no} left {$movement->fromLocation->name}. Receive it when it arrives.", $movement->id);

            return $movement->fresh('items.product');
        });
    }

    /** Stock leaves the source (lot by lot, at each lot's cost) and is in transit at the destination. */
    private function postOut(StockMovement $movement): void
    {
        foreach ($movement->items as $item) {
            $avg = $item->product->weightedAverageCost($movement->from_location_id);
            $total = 0;
            $status = $item->source_status ?: 'fresh'; $grade = $item->source_grade;
            $allowShort = !config('stock.check_movement_availability', true); // stock check temporarily off: let the source go negative
            foreach (LocationStockLedger::allocate($movement->from_location_id, $item->product_id, (float) $item->quantity, $item->source_lot_no, $status, $grade, $allowShort) as $part) {
                // Each lot carries its own cost (a lot is one PO's price); unlotted stock uses the location average
                $rate = LocationStockLedger::lotRate($movement->from_location_id, $item->product_id, $part['lot_no'], $avg, $status, $grade);
                $amount = round($part['quantity'] * $rate, 2);
                $total += $amount;
                $this->post($movement, $movement->from_location_id, $item->product_id, $status, $part['lot_no'], -$part['quantity'], -$amount, $grade);
                if (!$movement->isSale()) $this->post($movement, $movement->to_location_id, $item->product_id, 'in_transit', $part['lot_no'], $part['quantity'], $amount);
            }
            $item->update(['amount' => round($total, 2)]);
        }
    }

    /** What the movement looked like, for its correction history. */
    private function snapshot(StockMovement $m): array
    {
        $m->loadMissing('items.product', 'fromLocation', 'toLocation');
        return ['from' => $m->fromLocation->name ?? null, 'to' => $m->toLocation->name ?? null, 'date' => $m->movement_date?->format('Y-m-d'),
            'items' => $m->items->map(fn($i) => ['product' => $i->product->name ?? ('#' . $i->product_id), 'lot' => $i->source_lot_no, 'qty' => (float) $i->quantity])->values()->all()];
    }

    private function logChange(StockMovement $m, array $entry): array
    {
        return array_merge($m->corrections ?? [], [$entry]);
    }

    /**
     * Typing mistake on a movement that has left the gate but not been received: items (even a different item), lots,
     * quantities, the From/To location, date and remarks are corrected. The stock entries of this movement are taken off
     * and posted again as corrected — as if it had left correctly. Status stays In Transit; the gate is not involved again.
     */
    public function correctInTransit(StockMovement $movement, array $data, array $items, int $userId, string $reason): StockMovement
    {
        return DB::transaction(function () use ($movement, $data, $items, $userId, $reason) {
            $movement = StockMovement::with('items.product', 'fromLocation', 'toLocation')->lockForUpdate()->findOrFail($movement->id);
            if ($movement->status !== StockMovement::DISPATCHED) throw new \Exception("Only a movement that is In Transit can be corrected — this one is {$movement->status_label}.");
            if ($movement->isSale()) throw new \Exception('A customer delivery cannot be corrected here.');
            $items = array_values(array_filter($items, fn($i) => (float) ($i['quantity'] ?? 0) > 0 && !empty($i['product_id'])));
            if (empty($items)) throw new \Exception('Enter at least one item.');

            $from = Location::findOrFail($data['from_location_id']);
            $to = Location::findOrFail($data['to_location_id']);
            $this->assertLocations($movement->movement_type, $from, $to);
            $before = $this->snapshot($movement);
            $oldTo = $movement->toLocation;

            // take this movement's stock entries off (nothing has been received, so these are only the gate-out entries)
            LocationStockLedger::where('reference_type', 'StockMovement')->where('reference_id', $movement->id)->delete();
            $this->checkStock($from, $items, $movement->id);

            $movement->update([
                'from_location_id' => $from->id, 'to_location_id' => $to->id, 'movement_date' => $data['movement_date'] ?? $movement->movement_date,
                'purchase_order_id' => $movement->movement_type === 'warehouse_to_vendor' ? ($data['purchase_order_id'] ?? $movement->purchase_order_id) : $movement->purchase_order_id,
                'remarks' => array_key_exists('remarks', $data) ? $data['remarks'] : $movement->remarks, 'updated_by' => $userId,
            ]);
            $movement->items()->delete();
            foreach ($items as $item) {
                StockMovementItem::create([
                    'stock_movement_id' => $movement->id, 'product_id' => $item['product_id'],
                    'source_lot_no' => ($item['source_lot_no'] ?? '') !== '' ? $item['source_lot_no'] : null,
                    'source_status' => $this->sourceStatus($item), 'source_grade' => $this->sourceGrade($item),
                    'quantity' => round((float) $item['quantity'], 3), 'amount' => 0,
                ]);
            }
            $movement = $movement->fresh(['items.product', 'fromLocation', 'toLocation']);
            $this->postOut($movement);

            $movement->update(['corrections' => $this->logChange($movement, ['action' => 'corrected', 'at' => now()->format('Y-m-d H:i'), 'by' => \App\Models\User::find($userId)?->name,
                'reason' => $reason, 'before' => $before, 'after' => $this->snapshot($movement->fresh(['items.product', 'fromLocation', 'toLocation']))])]);

            $msg = "{$movement->movement_no} (in transit) was corrected: {$reason}";
            $this->notifyLocation($movement->toLocation, 'stock_movement_corrected', 'Movement Corrected', $msg, $movement->id);
            if ($oldTo && $oldTo->id !== $movement->to_location_id) {
                $this->notifyLocation($oldTo, 'stock_movement_corrected', 'Movement Not Coming To You', "{$movement->movement_no} now goes to {$movement->toLocation->name}: {$reason}", $movement->id);
            }
            return $movement->fresh('items.product');
        });
    }

    /** The whole movement should never have happened: its stock goes back to the source, exactly as it left. */
    public function cancelInTransit(StockMovement $movement, int $userId, string $reason): StockMovement
    {
        return DB::transaction(function () use ($movement, $userId, $reason) {
            $movement = StockMovement::with('items.product', 'fromLocation', 'toLocation')->lockForUpdate()->findOrFail($movement->id);
            if ($movement->status !== StockMovement::DISPATCHED) throw new \Exception("Only a movement that is In Transit can be cancelled this way — this one is {$movement->status_label}.");
            if ($movement->isSale()) throw new \Exception('A customer delivery cannot be cancelled here.');

            LocationStockLedger::where('reference_type', 'StockMovement')->where('reference_id', $movement->id)->delete();
            $movement->items()->update(['amount' => 0]);
            $movement->update(['status' => StockMovement::CANCELLED, 'rejection_reason' => 'Cancelled in transit: ' . $reason, 'updated_by' => $userId,
                'corrections' => $this->logChange($movement, ['action' => 'cancelled', 'at' => now()->format('Y-m-d H:i'), 'by' => \App\Models\User::find($userId)?->name,
                    'reason' => $reason, 'before' => $this->snapshot($movement)])]);

            $this->notifyLocation($movement->toLocation, 'stock_movement_cancelled', 'Movement Cancelled', "{$movement->movement_no} is cancelled — nothing is coming: {$reason}", $movement->id);
            $this->notifyLocation($movement->fromLocation, 'stock_movement_cancelled', 'Movement Cancelled', "{$movement->movement_no} cancelled — its stock is back at {$movement->fromLocation->name}.", $movement->id);
            return $movement->fresh();
        });
    }

    /** Destination confirms arrival. A mill destination's lot # is required and tags the stock there. */
    public function receive(StockMovement $movement, array $data, int $userId): StockMovement
    {
        return DB::transaction(function () use ($movement, $data, $userId) {
            $movement = StockMovement::lockForUpdate()->findOrFail($movement->id);
            if ($movement->status !== StockMovement::DISPATCHED) {
                throw new \Exception($movement->status === StockMovement::RECEIVED ? 'This movement has already been received.' : 'Only goods that have left through the gate can be received.');
            }

            $millLot = trim((string) ($data['lot_no'] ?? ''));
            if ($movement->needsMillLot() && $millLot === '') throw new \Exception("Enter the mill's lot # for this delivery.");

            $transit = LocationStockLedger::where('reference_type', 'StockMovement')->where('reference_id', $movement->id)
                ->where('location_id', $movement->to_location_id)->where('status', 'in_transit')->get();

            // Fabric sent for reprocessing goes straight into process at the mill, under its own lot
            $reprocess = $movement->isReprocess();
            foreach ($transit as $row) {
                $lot = (!$reprocess && $millLot !== '') ? $millLot : $row->lot_no;
                $this->post($movement, $movement->to_location_id, $row->product_id, 'in_transit', $row->lot_no, -(float) $row->quantity, -(float) $row->amount);
                $this->post($movement, $movement->to_location_id, $row->product_id, $reprocess ? 'in_process' : 'fresh', $lot, (float) $row->quantity, (float) $row->amount);
            }
            if ($reprocess && $movement->purchaseOrder->status === 'Approved') $movement->purchaseOrder->update(['status' => 'Issued']);

            $movement->update([
                'status'          => StockMovement::RECEIVED,
                'lot_no'          => (!$reprocess && $millLot !== '') ? $millLot : ($reprocess ? $movement->purchaseOrder->stock_lot_no : $movement->lot_no),
                'received_by'     => $userId,
                'received_at'     => now(),
                'receive_remarks' => trim((string) ($data['remarks'] ?? '')) ?: null,
                'updated_by'      => $userId,
            ]);
            return $movement->fresh('items.product');
        });
    }

    public function reject(StockMovement $movement, int $userId, string $reason): StockMovement
    {
        if (!in_array($movement->status, [StockMovement::PENDING, StockMovement::APPROVED], true)) {
            throw new \Exception("Goods have already left — this movement is {$movement->status_label}.");
        }
        $movement->update(['status' => StockMovement::REJECTED, 'rejection_reason' => $reason, 'updated_by' => $userId]);
        return $movement->fresh();
    }

    private function post(StockMovement $m, int $locationId, int $productId, string $status, ?string $lot, float $qty, float $amount, ?string $grade = null): void
    {
        LocationStockLedger::create([
            'doc_no' => $m->movement_no, 'location_id' => $locationId, 'product_id' => $productId,
            'status' => $status, 'lot_no' => $lot, 'grade' => $grade, 'quantity' => round($qty, 3), 'amount' => round($amount, 2),
            'reference_type' => 'StockMovement', 'reference_id' => $m->id, 'entry_date' => $m->movement_date,
        ]);
    }

    private function notifyLocation(?Location $loc, string $type, string $title, string $body, int $id): void
    {
        if ($loc && $loc->in_charge_user_id) $this->notifications->notifyUsers([$loc->in_charge_user_id], $type, $title, $body, 'stock_movement', $id);
    }
}
