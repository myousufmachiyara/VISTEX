<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OpeningStockItem extends Model
{
    protected $fillable = ['opening_stock_id', 'location_id', 'product_id', 'lot_no', 'bags', 'quantity', 'rate', 'amount', 'supplier_name', 'remarks'];

    public function openingStock() { return $this->belongsTo(OpeningStock::class); }
    public function location()     { return $this->belongsTo(Location::class); }
    public function product()      { return $this->belongsTo(Product::class); }
}
