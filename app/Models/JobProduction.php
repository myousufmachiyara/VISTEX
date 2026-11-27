<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Production order — exactly one per customer job. Holds the job's production stages:
 * kanta → QC → (reprocess at mill | in-house remedy) → cutting → packing list → dispatch → commercial invoice → closing.
 */
class JobProduction extends Model
{
    public const OPEN = 'Open';
    public const CLOSED = 'Closed';

    // Stock statuses this module moves fabric through (location_stock_ledger.status)
    public const STAGES = [
        'fresh'     => 'Unopened',
        'opened'    => 'Opened (awaiting QC)',
        'remedy'    => 'In remedy',
        'reprocess' => 'Reprocess (hold)',
        'qc_passed' => 'QC passed',
        'cut'       => 'Cut pieces',
        'leftover'  => 'Leftover',
        'remnant'   => 'Usable pieces (1-up / 2-up)',
        'wastage'   => 'Cutting wastage',
        'packed'    => 'Packed',
    ];

    protected $fillable = ['production_no', 'job_id', 'start_date', 'status', 'remarks', 'created_by', 'updated_by', 'closed_at', 'closed_by', 'closing_remarks'];
    protected $casts = ['start_date' => 'date', 'closed_at' => 'datetime'];

    public function job()      { return $this->belongsTo(Job::class); }
    public function kantas()   { return $this->hasMany(ProductionKanta::class)->latest('id'); }
    public function qcs()      { return $this->hasMany(ProductionQc::class)->latest('id'); }
    public function remedies() { return $this->hasMany(ProductionRemedy::class)->latest('id'); }
    public function cuttings() { return $this->hasMany(ProductionCutting::class)->latest('id'); }
    public function packingLists() { return $this->hasMany(PackingList::class)->latest('id'); }

    /** This job's cutting program lines (by customer PO number), current sheet only. */
    public function programLines()
    {
        return CuttingProgramLine::where('po_number', $this->job->customer_po_number ?? '__none__')->where('in_latest_sheet', true)
            ->orderBy('planned_ship_date')->orderBy('sheet_row');
    }
    public function creator()  { return $this->belongsTo(User::class, 'created_by'); }
    public function closer()   { return $this->belongsTo(User::class, 'closed_by'); }

    public function isOpen(): bool { return $this->status === self::OPEN; }

    /** The job's processing POs (originals, not reprocess orders) — their order # is the stock lot #. */
    public function processingOrders()
    {
        return PurchaseOrder::where('type', 'processing')->whereNull('reprocess_of_po_id')->where('job_id', $this->job_id)->orderBy('id');
    }

    public function lotNumbers(): array
    {
        return $this->processingOrders()->pluck('order_no')->all();
    }
}
