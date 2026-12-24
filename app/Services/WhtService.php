<?php

namespace App\Services;

use App\Models\{CustomerCreditApplication, CustomerCreditNote, CustomerInvoice, MillBill, Pdc, PurchaseReceiving, WhtNote};
use Illuminate\Support\Facades\DB;

/**
 * Withholding tax credit notes, for vendors (we withhold on payment) and customers (they withhold on paying us).
 * Can be made on the document (GRN / mill bill / sale invoice) or later when paying / receiving, also on account.
 */
class WhtService
{
    public function __construct(private VoucherService $vouchers, private AccountMappingService $mapping, private DocumentNumberService $numbers) {}

    /** The document a note can be made against: [model, party_type, party_id, currency, rate, gross amount] */
    public function document(string $type, int $id): array
    {
        return match ($type) {
            'PurchaseReceiving' => (function () use ($id) {
                $g = PurchaseReceiving::with('purchaseOrder')->findOrFail($id);
                if ($g->status !== 'Approved') throw new \Exception('WHT can be deducted on an approved GRN only.');
                return [$g, 'vendor', (int) $g->purchaseOrder->vendor_id, 'PKR', 1.0, (float) $g->amount, $g->receiving_no];
            })(),
            'MillBill' => (function () use ($id) {
                $b = MillBill::findOrFail($id);
                return [$b, 'vendor', (int) $b->vendor_id, 'PKR', 1.0, (float) $b->total, $b->bill_no];
            })(),
            'CustomerInvoice' => (function () use ($id) {
                $i = CustomerInvoice::findOrFail($id);
                if ($i->status === 'Cancelled') throw new \Exception('The invoice is cancelled.');
                return [$i, 'customer', (int) $i->customer_id, $i->currency ?: 'PKR', (float) ($i->exchange_rate ?: 1), (float) $i->total, $i->invoice_no];
            })(),
            default => throw new \Exception('Unknown document.'),
        };
    }

    public function create(array $d, int $userId): WhtNote
    {
        return DB::transaction(function () use ($d, $userId) {
            $doc = null; $docNo = null;
            if (!empty($d['reference_type']) && !empty($d['reference_id'])) {
                [$doc, $partyType, $partyId, $currency, $rate, $gross, $docNo] = $this->document($d['reference_type'], (int) $d['reference_id']);
            } else {
                $partyType = $d['party_type']; $partyId = (int) $d['party_id'];
                $currency = 'PKR'; $rate = 1.0; $gross = (float) ($d['base_amount'] ?? 0);
            }
            $base = round((float) ($d['base_amount'] ?? 0) ?: $gross, 2);
            $pct = isset($d['rate']) && $d['rate'] !== '' ? (float) $d['rate'] : null;
            $amount = round(!empty($d['amount']) ? (float) $d['amount'] : ($pct !== null ? $base * $pct / 100 : 0), 2);
            if ($amount <= 0) throw new \Exception('Enter the WHT % or amount.');
            if ($doc && $amount > $gross + 0.004) throw new \Exception("WHT {$amount} is more than the document total {$gross}.");
            $already = $doc ? (float) WhtNote::where('reference_type', $d['reference_type'])->where('reference_id', $doc->id)->sum('amount') : 0;
            if ($doc && $already > 0.004 && empty($d['allow_more'])) {
                // a second deduction on the same document is allowed, but not above the document
                if ($already + $amount > $gross + 0.004) throw new \Exception("WHT already deducted on {$docNo}: {$already}. Together it would exceed the total.");
            }
            $amountPkr = round($amount * $rate, 2);
            $role = $partyType === 'customer' ? 'wht_receivable' : 'wht_payable';
            $whtAcc = !empty($d['account_id']) ? (int) $d['account_id'] : $this->mapping->accountId($role);
            $ar = $this->mapping->accountId($partyType === 'customer' ? 'accounts_receivable' : 'accounts_payable');
            if (!$whtAcc || !$ar) throw new \Exception('Withholding tax / receivable / payable account mapping is missing.');

            $note = WhtNote::create([
                'wht_no' => $this->numbers->next('wht_note', 'wht_notes', 'wht_no', 'WHT'),
                'party_type' => $partyType, 'party_id' => $partyId, 'reference_type' => $doc ? $d['reference_type'] : null, 'reference_id' => $doc?->id,
                'note_date' => $d['note_date'] ?? now()->toDateString(), 'currency' => $currency, 'exchange_rate' => $rate,
                'base_amount' => $base, 'rate' => $pct, 'amount' => $amount, 'amount_pkr' => $amountPkr, 'account_id' => $whtAcc,
                'certificate_no' => trim((string) ($d['certificate_no'] ?? '')) ?: null, 'remarks' => trim((string) ($d['remarks'] ?? '')) ?: null, 'created_by' => $userId,
            ]);
            $label = "WHT {$note->wht_no}" . ($pct !== null ? " @ {$pct}%" : '') . ($docNo ? " on {$docNo}" : ' (on account)') . ($note->certificate_no ? " — cert {$note->certificate_no}" : '');

            if ($partyType === 'customer') {
                // the customer pays less: a credit note settles that part of the invoice
                $cn = CustomerCreditNote::create([
                    'credit_no' => $this->numbers->next('customer_credit_note', 'customer_credit_notes', 'credit_no', 'CN'),
                    'customer_id' => $partyId, 'customer_invoice_id' => $doc?->id, 'credit_date' => $note->note_date, 'currency' => $currency, 'exchange_rate' => $rate,
                    'subtotal' => $amount, 'tax_amount' => 0, 'total' => $amount, 'total_pkr' => $amountPkr, 'unapplied' => $amount,
                    'reason' => $label, 'created_by' => $userId,
                ]);
                $v = $this->vouchers->post('journal', $note->note_date->format('Y-m-d'), [
                    ['account_id' => $whtAcc, 'debit' => $amountPkr, 'credit' => 0, 'ref_no' => $note->certificate_no],
                    ['account_id' => $ar, 'debit' => 0, 'credit' => $amountPkr, 'party_type' => 'customer', 'party_id' => $partyId, 'ref_no' => $note->certificate_no],
                ], $label, 'WhtNote', $note->id, $userId);
                if ($doc) {
                    $apply = round(min($amount, max(0, $doc->fresh()->balance)), 2);
                    if ($apply > 0) {
                        CustomerCreditApplication::create(['customer_credit_note_id' => $cn->id, 'customer_invoice_id' => $doc->id, 'amount' => $apply]);
                        $cn->update(['unapplied' => round($amount - $apply, 2)]);
                        CustomerInvoiceService::refreshStatus($doc->fresh());
                    }
                }
                $note->update(['voucher_id' => $v->id, 'customer_credit_note_id' => $cn->id]);
            } else {
                // we pay the vendor less: the payable goes down and the tax is owed to the government
                $v = $this->vouchers->post('journal', $note->note_date->format('Y-m-d'), [
                    ['account_id' => $ar, 'debit' => $amountPkr, 'credit' => 0, 'party_type' => 'vendor', 'party_id' => $partyId, 'ref_no' => $note->certificate_no],
                    ['account_id' => $whtAcc, 'debit' => 0, 'credit' => $amountPkr, 'ref_no' => $note->certificate_no],
                ], $label, 'WhtNote', $note->id, $userId);
                $reduced = 0.0;
                if ($doc && ($pdc = Pdc::where('reference_type', $d['reference_type'])->where('reference_id', $doc->id)->lockForUpdate()->first())) {
                    $reduced = round(min($amountPkr, max(0, $pdc->pending_amount)), 2);   // only what no cheque has been written for yet
                    if ($reduced > 0) $pdc->update(['amount' => round((float) $pdc->amount - $reduced, 2), 'remarks' => trim(($pdc->remarks ? $pdc->remarks . "\n" : '') . "Reduced by {$reduced} for {$note->wht_no}")]);
                }
                $note->update(['voucher_id' => $v->id, 'pdc_reduced' => $reduced]);
            }
            return $note->fresh();
        });
    }

    public function delete(WhtNote $note, int $userId): void
    {
        DB::transaction(function () use ($note) {
            $this->vouchers->deleteByReference('WhtNote', $note->id);
            if ($note->customer_credit_note_id && ($cn = CustomerCreditNote::find($note->customer_credit_note_id))) {
                $invIds = CustomerCreditApplication::where('customer_credit_note_id', $cn->id)->pluck('customer_invoice_id');
                CustomerCreditApplication::where('customer_credit_note_id', $cn->id)->delete();
                $cn->delete();
                foreach (CustomerInvoice::whereIn('id', $invIds)->get() as $inv) CustomerInvoiceService::refreshStatus($inv);
            }
            if ((float) $note->pdc_reduced > 0 && $note->reference_type
                && ($pdc = Pdc::where('reference_type', $note->reference_type)->where('reference_id', $note->reference_id)->first())) {
                $pdc->update(['amount' => round((float) $pdc->amount + (float) $note->pdc_reduced, 2)]);
            }
            $note->delete();
        });
    }
}
