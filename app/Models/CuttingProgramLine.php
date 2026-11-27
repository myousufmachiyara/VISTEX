<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of management's cutting program (imported from the client's Excel sheet). */
class CuttingProgramLine extends Model
{
    // Fields compared on re-import to decide whether a line changed
    public const DATA_FIELDS = ['planned_ship_date', 'customer_name', 'shipment_type', 'consignee', 'po_number', 'sku', 'design', 'width',
        'quality', 'article', 'put_up', 'put_up_yards', 'total_yards', 'total_units', 'allowance_pct', 'tp_allowed', 'bolt_tube_size', 'belly_band'];

    protected $fillable = ['line_key', 'planned_ship_date', 'customer_name', 'customer_id', 'shipment_type', 'consignee', 'po_number', 'sku',
        'design', 'width', 'quality', 'article', 'article_id', 'put_up', 'put_up_yards', 'total_yards', 'total_units', 'allowance_pct',
        'tp_allowed', 'bolt_tube_size', 'belly_band', 'sheet_row', 'in_latest_sheet', 'last_import_id'];
    protected $casts = ['planned_ship_date' => 'date', 'put_up_yards' => 'float', 'total_yards' => 'float', 'total_units' => 'float',
        'allowance_pct' => 'float', 'in_latest_sheet' => 'boolean'];

    public function customer() { return $this->belongsTo(Customer::class); }
    public function articleMaster() { return $this->belongsTo(ProductionMaster::class, 'article_id'); }

    /** The customer job with this PO number, if one exists (read-only lookup; jobs are not changed). */
    public function job() { return $this->belongsTo(Job::class, 'po_number', 'customer_po_number'); }

    public function getPutUpLabelAttribute(): string
    {
        if ($this->put_up_yards && is_numeric($this->put_up)) return rtrim(rtrim(number_format($this->put_up_yards, 3), '0'), '.') . ' yd';
        return $this->put_up ?: '—';
    }

    /** Yards allowed with the ± allowance: [min, max] */
    public function getYardsRangeAttribute(): array
    {
        $a = (float) ($this->allowance_pct ?? 0) / 100;
        return [round($this->total_yards * (1 - $a), 2), round($this->total_yards * (1 + $a), 2)];
    }
}
