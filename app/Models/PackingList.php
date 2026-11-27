<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Packing list (= dispatch sheet) of a production order, in the client's Bolting or Rolling layout. */
class PackingList extends Model
{
    public const LAYOUTS = ['bolting' => 'Bolting', 'rolling' => 'Rolling'];
    public const DRAFT = 'Draft';
    public const FINAL = 'Final';

    protected $fillable = ['job_production_id', 'packing_no', 'packing_date', 'layout', 'location_id', 'ship_to', 'collection', 'status',
        'total_packages', 'total_bolts', 'total_yards', 'packaging_amount', 'finalized_at', 'finalized_by', 'remarks', 'created_by', 'customer_invoice_id'];
    protected $casts = ['packing_date' => 'date', 'finalized_at' => 'datetime', 'total_bolts' => 'float', 'total_yards' => 'float', 'packaging_amount' => 'float'];

    public function production()   { return $this->belongsTo(JobProduction::class, 'job_production_id'); }
    public function rows()         { return $this->hasMany(PackingListRow::class)->orderBy('sort')->orderBy('package_no'); }
    public function sources()      { return $this->hasMany(PackingListSource::class); }
    public function consumptions() { return $this->hasMany(PackingListConsumption::class); }
    public function location()     { return $this->belongsTo(Location::class); }
    public function creator()      { return $this->belongsTo(User::class, 'created_by'); }
    public function finalizer()    { return $this->belongsTo(User::class, 'finalized_by'); }
    public function invoice()      { return $this->belongsTo(CustomerInvoice::class, 'customer_invoice_id'); }
    public function dispatches()   { return $this->hasMany(StockMovement::class, 'packing_list_id'); }

    /** The gate pass this list is going / went out on (a rejected one does not count). */
    public function activeDispatch(): ?StockMovement
    {
        return $this->dispatches()->where('status', '!=', StockMovement::REJECTED)->latest('id')->first();
    }

    /** Dispatch state: '' (not dispatched), 'pending' (gate pass open) or 'delivered'. */
    public function getDispatchStateAttribute(): string
    {
        $m = $this->activeDispatch();
        return !$m ? '' : ($m->status === StockMovement::RECEIVED ? 'delivered' : 'pending');
    }

    public function isDraft(): bool { return $this->status === self::DRAFT; }
    public function isBolting(): bool { return $this->layout === 'bolting'; }
    public function getPackageLabelAttribute(): string { return $this->isBolting() ? 'Cartons' : 'Rolls'; }
}
