<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** In-house remedy of fabric sent from QC. On hold → In process → Done (fabric goes back to QC). */
class ProductionRemedy extends Model
{
    public const STATUSES = ['On hold' => 'warning', 'In process' => 'info', 'Done' => 'success'];

    protected $fillable = ['job_production_id', 'production_qc_id', 'remedy_no', 'remedy_type_id', 'location_id', 'product_id', 'lot_no',
        'quality', 'quantity', 'status', 'started_at', 'completed_at', 'remarks', 'created_by'];
    protected $casts = ['quantity' => 'float', 'started_at' => 'datetime', 'completed_at' => 'datetime'];

    public function production() { return $this->belongsTo(JobProduction::class, 'job_production_id'); }
    public function qc()         { return $this->belongsTo(ProductionQc::class, 'production_qc_id'); }
    public function remedyType() { return $this->belongsTo(ProductionMaster::class, 'remedy_type_id'); }
    public function product()    { return $this->belongsTo(Product::class); }
    public function logs()       { return $this->hasMany(ProductionRemedyLog::class)->latest('id'); }

    public function isDone(): bool { return $this->status === 'Done'; }
    public function getStatusBadgeAttribute(): string { return self::STATUSES[$this->status] ?? 'secondary'; }
}
