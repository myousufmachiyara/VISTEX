<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cutting against a cutting program line, from QC-passed fabric. Yards. */
class ProductionCutting extends Model
{
    public const METERS_PER_YARD = 0.9144;

    protected $fillable = ['job_production_id', 'cutting_program_line_id', 'cutting_no', 'cutting_date', 'location_id', 'product_id', 'lot_no',
        'grade', 'units', 'yards_per_unit', 'cut_yards', 'wastage_yards', 'leftover_yards', 'taken_yards', 'taken_meters', 'rate', 'amount',
        'remarks', 'created_by'];
    protected $casts = ['cutting_date' => 'date', 'units' => 'float', 'yards_per_unit' => 'float', 'cut_yards' => 'float', 'wastage_yards' => 'float',
        'leftover_yards' => 'float', 'taken_yards' => 'float', 'taken_meters' => 'float', 'rate' => 'float', 'amount' => 'float'];

    public function production()  { return $this->belongsTo(JobProduction::class, 'job_production_id'); }
    public function programLine() { return $this->belongsTo(CuttingProgramLine::class, 'cutting_program_line_id'); }
    public function product()     { return $this->belongsTo(Product::class); }
    public function location()    { return $this->belongsTo(Location::class); }
    public function wastages()    { return $this->hasMany(ProductionCuttingWastage::class); }
    public function creator()     { return $this->belongsTo(User::class, 'created_by'); }

    public static function toMeters(float $yards): float { return round($yards * self::METERS_PER_YARD, 3); }
}
