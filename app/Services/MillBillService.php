<?php

namespace App\Services;

use App\Models\{MillBill, MillBillItem, Pdc, PurchaseReceiving, QcInspection, Vendor};
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mill bill: matches the mill's bill to its processing GRNs and makes the mill a creditor.
 *   Each GRN is billed as is: accepted meters × PO rate (= the charge held in Unbilled Processing Charges), + GST per the PO.
 *   The amount on the mill's bill must agree with the matched total (within 1.00).
 *   Posting: Dr Unbilled Processing Charges, Dr Input Tax / Cr Accounts Payable (vendor). Payment due on the PO terms from the bill date,
 *   less QC shortage claims already closed on those GRNs.
 */
class MillBillService
{
    private const TOLERANCE = 1.00;

    public function __construct(
        private DocumentNumberService $numbers,
        private VoucherService $vouchers,
        private AccountMappingService $mapping,
        private PdcService $pdcs,
    ) {}

    /** Mills with GRNs waiting to be billed: [vendor_id => count]. */
    public function vendorsWithUnbilled(): Collection
    {
        return $this->unbilledQuery()->join('purchase_orders as po', 'po.id', '=', 'purchase_receivings.purchase_order_id')
            ->groupBy('po.vendor_id')->selectRaw('po.vendor_id, COUNT(*) n')->pluck('n', 'vendor_id');
    }

    /** Processing GRNs of a mill whose charge is accrued and not yet billed. */
    public function unbilled(int $vendorId, array $only = []): Collection
    {
        return $this->unbilledQuery()->whereHas('purchaseOrder', fn($q) => $q->where('vendor_id', $vendorId))
            ->when($only, fn($q) => $q->whereIn('purchase_receivings.id', $only))
            ->with('purchaseOrder.job', 'items')->orderBy('receiving_date')->orderBy('id')->get()
            ->map(fn(PurchaseReceiving $r) => $this->line($r));
    }

    private function unbilledQuery()
    {
        return PurchaseReceiving::where('purchase_receivings.status', 'Approved')->where('charge_accrued', true)->whereNull('mill_bill_id');
    }

    private function line(PurchaseReceiving $r): array
    {
        $po = $r->purchaseOrder;
        $meters = round($r->items->sum(fn($i) => (float) $i->qty_a + (float) $i->qty_b + (float) $i->qty_c), 3);
        $charge = round((float) $r->processing_charge_amount, 2);
        $gstRate = $po->gst_applicable ? (float) $po->gst_rate : 0;
        $gst = round($charge * $gstRate / 100, 2);
        return ['receiving' => $r, 'po' => $po, 'meters' => $meters, 'rate' => $meters > 0 ? round($charge / $meters, 4) : 0,
            'charge' => $charge, 'gst_rate' => $gstRate, 'gst' => $gst, 'total' => round($charge + $gst, 2)];
    }

    /** $data: vendor_bill_no, bill_date, vendor_bill_amount, remarks */
    public function create(int $vendorId, array $data, array $receivingIds, int $userId): MillBill
    {
        return DB::transaction(function () use ($vendorId, $data, $receivingIds, $userId) {
            $vendor = Vendor::findOrFail($vendorId);
            $ids = array_values(array_unique(array_map('intval', $receivingIds)));
            if (!$ids) throw new \Exception('Pick the GRNs this bill is for.');
            PurchaseReceiving::whereIn('id', $ids)->lockForUpdate()->get();
            $lines = $this->unbilled($vendor->id, $ids);
            if ($lines->count() !== count($ids)) throw new \Exception("A GRN picked is not an unbilled processing GRN of {$vendor->name} (already billed, or another mill's).");

            $vbn = trim((string) ($data['vendor_bill_no'] ?? ''));
            if ($vbn === '') throw new \Exception("Enter the mill's bill number.");
            if (MillBill::where('vendor_id', $vendor->id)->where('vendor_bill_no', $vbn)->where('status', '!=', 'Cancelled')->exists()) {
                throw new \Exception("{$vendor->name}'s bill {$vbn} is already entered.");
            }
            $charge = round($lines->sum('charge'), 2); $gst = round($lines->sum('gst'), 2); $total = round($charge + $gst, 2);
            $theirs = round((float) ($data['vendor_bill_amount'] ?? 0), 2);
            if (abs($theirs - $total) > self::TOLERANCE) {
                throw new \Exception('The mill\'s bill shows ' . number_format($theirs, 2) . ' but the GRNs picked come to ' . number_format($total, 2)
                    . ' (difference ' . number_format($theirs - $total, 2) . '). Check the GRNs picked — bills are paid as matched to GRN meters × PO rate.');
            }

            $date = $data['bill_date'] ?? now()->toDateString();
            // Payment terms: the longest credit period among the POs billed
            $pos = $lines->pluck('po')->unique('id');
            $termed = $pos->filter(fn($po) => in_array($po->payment_term_type, ['cash', 'credit', 'pdc']));
            $days = (int) $termed->filter(fn($po) => $po->payment_term_type !== 'cash')->max('payment_term_days');
            $due = Carbon::parse($date)->addDays($days)->toDateString();

            $bill = MillBill::create([
                'bill_no' => $this->numbers->next('mill_bill', 'mill_bills', 'bill_no', 'MB'), 'vendor_bill_no' => $vbn, 'vendor_id' => $vendor->id,
                'bill_date' => $date, 'due_date' => $due, 'meters' => round($lines->sum('meters'), 3), 'charge_amount' => $charge, 'gst_amount' => $gst,
                'total' => $total, 'vendor_bill_amount' => $theirs, 'status' => 'Posted', 'remarks' => trim((string) ($data['remarks'] ?? '')) ?: null, 'created_by' => $userId,
            ]);
            foreach ($lines as $l) {
                MillBillItem::create(['mill_bill_id' => $bill->id, 'purchase_receiving_id' => $l['receiving']->id, 'purchase_order_id' => $l['po']->id,
                    'meters' => $l['meters'], 'rate' => $l['rate'], 'charge_amount' => $l['charge'], 'gst_rate' => $l['gst_rate'], 'gst_amount' => $l['gst']]);
            }
            PurchaseReceiving::whereIn('id', $ids)->update(['mill_bill_id' => $bill->id]);

            $unbilled = $this->mapping->accountId('unbilled_processing'); $ap = $this->mapping->accountId('accounts_payable');
            $tax = $gst > 0 ? $this->mapping->accountId('purchase_tax') : null;
            if (!$unbilled || !$ap || ($gst > 0 && !$tax)) throw new \Exception('Unbilled Processing / Accounts Payable / Input Tax account mapping is missing.');
            $this->vouchers->post('system', $date, array_values(array_filter([
                ['account_id' => $unbilled, 'debit' => $charge, 'credit' => 0],
                $gst > 0 ? ['account_id' => $tax, 'debit' => $gst, 'credit' => 0] : null,
                ['account_id' => $ap, 'debit' => 0, 'credit' => $total, 'party_type' => 'vendor', 'party_id' => $vendor->id],
            ])), "Mill bill {$bill->bill_no} — {$vendor->name} bill {$vbn} (" . $lines->pluck('receiving.receiving_no')->implode(', ') . ')', 'MillBill', $bill->id, $userId);

            if ($termed->isNotEmpty() && $total > 0) {
                $pdc = $this->pdcs->createPending('vendor', $vendor->id, $total, $due, 'MillBill', $bill->id, $userId);
                // QC shortage claims already closed on these GRNs (debited to the mill) — pay the mill less
                $left = $total;
                foreach (QcInspection::whereIn('purchase_receiving_id', $ids)->where('status', QcInspection::CLOSED)->where('shortage_amount', '>', 0)
                             ->where('pdc_reduced_by', 0)->lockForUpdate()->get() as $qc) {
                    $cut = round(min((float) $qc->shortage_amount, $left), 2);
                    if ($cut <= 0) break;
                    $qc->update(['pdc_reduced_by' => $cut]);
                    $left = round($left - $cut, 2);
                }
                if ($left < $total) $pdc->update(['amount' => $left]);
            }
            return $bill->fresh('items');
        });
    }

    public function cancel(MillBill $bill, int $userId): MillBill
    {
        return DB::transaction(function () use ($bill) {
            $bill = MillBill::lockForUpdate()->findOrFail($bill->id);
            if ($bill->isCancelled()) throw new \Exception("{$bill->bill_no} is already cancelled.");
            $pdc = Pdc::where('reference_type', 'MillBill')->where('reference_id', $bill->id)->first();
            if ($pdc && $pdc->cheques()->exists()) throw new \Exception("Cheques are already prepared against {$pdc->pdc_no} for this bill — remove them first.");
            $this->vouchers->deleteByReference('MillBill', $bill->id);
            $pdc?->delete();
            // Claims applied to this bill's schedule go back to waiting for the next bill
            QcInspection::whereIn('purchase_receiving_id', PurchaseReceiving::where('mill_bill_id', $bill->id)->pluck('id'))->update(['pdc_reduced_by' => 0]);
            PurchaseReceiving::where('mill_bill_id', $bill->id)->update(['mill_bill_id' => null]);
            $bill->update(['status' => 'Cancelled']);
            return $bill;
        });
    }
}
