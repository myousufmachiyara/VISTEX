<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Packaging material used for a packing list (actual quantities, as in the client's consumption sheet). */
class PackingListConsumption extends Model
{
    protected $fillable = ['packing_list_id', 'product_id', 'quantity', 'amount'];
    protected $casts = ['quantity' => 'float', 'amount' => 'float'];

    public function product() { return $this->belongsTo(Product::class); }
}
