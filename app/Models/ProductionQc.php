<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** QC of opened fabric: passed A / B / C (ready for cutting), reprocess at mill, or in-house remedy. */
class ProductionQc extends Model
{
    protected $fillable = ['job_production_id', 'qc_no', 'qc_date', 'location_id', 'product_id', 'lot_no', 'quality', 'qty_checked',
        'rolls', 'width_inch', 'gsm', 'gross_kg', 'pass_a', 'pass_b', 'pass_c', 'reprocess_qty', 'remedy_qty', 'remedy_type_id',
        'defects', 'rate', 'remarks', 'created_by'];
    protected $casts = ['qc_date' => 'date', 'defects' => 'array', 'qty_checked' => 'float', 'width_inch' => 'float', 'gsm' => 'float',
        'gross_kg' => 'float', 'pass_a' => 'float', 'pass_b' => 'float', 'pass_c' => 'float', 'reprocess_qty' => 'float',
        'remedy_qty' => 'float', 'rate' => 'float'];

    public function production() { return $this->belongsTo(JobProduction::class, 'job_production_id'); }
    public function product()    { return $this->belongsTo(Product::class); }
    public function location()   { return $this->belongsTo(Location::class); }
    public function remedyType() { return $this->belongsTo(ProductionMaster::class, 'remedy_type_id'); }
    public function remedy()     { return $this->hasOne(ProductionRemedy::class); }
    public function creator()    { return $this->belongsTo(User::class, 'created_by'); }

    public function getDefectNamesAttribute(): string
    {
        $ids = (array) ($this->defects ?? []);
        return $ids ? ProductionMaster::whereIn('id', $ids)->orderBy('sort')->pluck('name')->implode(', ') : '';
    }
}
