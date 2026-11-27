<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PackingListSource extends Model
{
    protected $fillable = ['packing_list_id', 'cutting_program_line_id', 'product_id', 'lot_no', 'grade', 'meters', 'amount'];
    protected $casts = ['meters' => 'float', 'amount' => 'float'];
}
