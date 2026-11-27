<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PackingListRow extends Model
{
    protected $fillable = ['packing_list_id', 'cutting_program_line_id', 'package_no', 'pallet_no', 'yards_per_bolt', 'bolts', 'yards', 'is_tp', 'sort'];
    protected $casts = ['yards_per_bolt' => 'float', 'bolts' => 'float', 'yards' => 'float', 'is_tp' => 'boolean'];

    public function packingList() { return $this->belongsTo(PackingList::class); }
    public function programLine() { return $this->belongsTo(CuttingProgramLine::class, 'cutting_program_line_id'); }
}
