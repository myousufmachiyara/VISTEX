<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionCuttingWastage extends Model
{
    protected $fillable = ['production_cutting_id', 'wastage_category_id', 'category_name', 'is_waste', 'yards'];
    protected $casts = ['is_waste' => 'boolean', 'yards' => 'float'];

    public function cutting() { return $this->belongsTo(ProductionCutting::class, 'production_cutting_id'); }
}
