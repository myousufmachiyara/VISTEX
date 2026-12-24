<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PurchaseReceiving extends Model
{
    use SoftDeletes;

    protected $table = 'purchase_receivings';

    protected $fillable = [
        'receiving_no', 'purchase_order_id', 'challan_id', 'receiving_date',
        'status', 'approved_by', 'approved_at', 'rejection_reason',
        'amount', 'remarks', 'created_by', 'updated_by',
        'is_final_receiving', 'yarn_consumed_meta', 'yarn_cost_amount', 'weaving_charge_amount',
        'greige_consumed_meta', 'greige_cost_amount', 'processing_charge_amount', 'qc_status', 'charge_accrued', 'mill_bill_id',
        'vendor_invoice_no', 'vendor_invoice_date', 'vendor_invoice_files', 'vendor_invoice_by', 'vendor_invoice_at',
    ];

    protected $casts = [
        'receiving_date'         => 'date',
        'approved_at'            => 'datetime',
        'amount'                 => 'decimal:2',
        'is_final_receiving'     => 'boolean',
        'yarn_consumed_meta'     => 'array',
        'yarn_cost_amount'       => 'decimal:2',
        'weaving_charge_amount'  => 'decimal:2',
        'greige_consumed_meta'   => 'array',
        'greige_cost_amount'     => 'decimal:2',
        'processing_charge_amount' => 'decimal:2',
        'vendor_invoice_date'    => 'date',
        'vendor_invoice_files'   => 'array',
        'vendor_invoice_at'      => 'datetime',
    ];

    /** Accounts can record the vendor's invoice once the GRN is approved. */
    public function canRecordInvoiceBy(?User $u): bool
    {
        return $u && $this->status === 'Approved' && ($u->can('purchase_receivings.edit') || $u->can('vouchers.create') || $u->hasRole('superadmin'));
    }

    public function invoiceRecorder() { return $this->belongsTo(User::class, 'vendor_invoice_by'); }

    public function purchaseOrder() { return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id'); }
    public function challan()       { return $this->belongsTo(Challan::class, 'challan_id'); }
    public function items()         { return $this->hasMany(PurchaseReceivingItem::class, 'purchase_receiving_id'); }
    public function qcInspection()  { return $this->hasOne(QcInspection::class, 'purchase_receiving_id'); }
    public function approver()      { return $this->belongsTo(User::class, 'approved_by'); }

    public function objections()    { return $this->hasMany(PurchaseOrderObjection::class, 'purchase_receiving_id'); }

    // Receiving is signed off by the PO category's incharge (or a superadmin)
    public function canBeApprovedBy(User $user): bool
    {
        return $this->purchaseOrder && $this->purchaseOrder->isInchargeOrAdmin($user);
    }
}