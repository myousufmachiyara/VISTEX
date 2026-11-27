<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Kanta: packs of one quality opened and measured. Moves stock fresh (unopened) → opened. */
class ProductionKanta extends Model
{
    public const QUALITIES = ['A', 'B', 'C'];

    protected $fillable = ['job_production_id', 'kanta_no', 'kanta_date', 'location_id', 'product_id', 'lot_no', 'quality',
        'packs', 'rolls', 'meters', 'amount', 'remarks', 'created_by'];
    protected $casts = ['kanta_date' => 'date', 'meters' => 'float', 'amount' => 'float'];

    public function production() { return $this->belongsTo(JobProduction::class, 'job_production_id'); }
    public function product()    { return $this->belongsTo(Product::class); }
    public function location()   { return $this->belongsTo(Location::class); }
    public function creator()    { return $this->belongsTo(User::class, 'created_by'); }
}
