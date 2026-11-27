<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MillBillItem extends Model
{
    protected $fillable = ['mill_bill_id', 'purchase_receiving_id', 'purchase_order_id', 'meters', 'rate', 'charge_amount', 'gst_rate', 'gst_amount'];
    protected $casts = ['meters' => 'float', 'rate' => 'float', 'charge_amount' => 'float', 'gst_rate' => 'float', 'gst_amount' => 'float'];

    public function bill()          { return $this->belongsTo(MillBill::class, 'mill_bill_id'); }
    public function receiving()     { return $this->belongsTo(PurchaseReceiving::class, 'purchase_receiving_id'); }
    public function purchaseOrder() { return $this->belongsTo(PurchaseOrder::class); }
}
