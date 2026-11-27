<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CuttingProgramImport extends Model
{
    protected $fillable = ['file_name', 'sheet', 'rows_total', 'added', 'updated', 'unchanged', 'not_in_sheet', 'warnings', 'imported_by'];
    protected $casts = ['warnings' => 'array'];

    public function user() { return $this->belongsTo(User::class, 'imported_by'); }
}
