<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionRemedyLog extends Model
{
    protected $fillable = ['production_remedy_id', 'from_status', 'to_status', 'remarks', 'changed_by'];

    public function remedy() { return $this->belongsTo(ProductionRemedy::class, 'production_remedy_id'); }
    public function user()   { return $this->belongsTo(User::class, 'changed_by'); }
}
