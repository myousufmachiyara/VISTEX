<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The mill's bill for processing charges, matched to processing GRNs (GRN meters × PO rate, billed as is). */
class MillBill extends Model
{
    protected $fillable = ['bill_no', 'vendor_bill_no', 'vendor_id', 'bill_date', 'due_date', 'meters', 'charge_amount', 'gst_amount', 'total',
        'vendor_bill_amount', 'status', 'remarks', 'created_by'];
    protected $casts = ['bill_date' => 'date', 'due_date' => 'date', 'meters' => 'float', 'charge_amount' => 'float', 'gst_amount' => 'float',
        'total' => 'float', 'vendor_bill_amount' => 'float'];

    public function items()   { return $this->hasMany(MillBillItem::class); }
    public function vendor()  { return $this->belongsTo(Vendor::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function isCancelled(): bool { return $this->status === 'Cancelled'; }
}
