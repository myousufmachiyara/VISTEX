<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BankStatement extends Model
{
    protected $fillable = ['import_no', 'bank_account_id', 'file_name', 'from_date', 'to_date', 'lines_count', 'posted_count', 'total_in', 'total_out', 'created_by'];
    protected $casts = ['from_date' => 'date', 'to_date' => 'date'];

    public function bankAccount() { return $this->belongsTo(ChartOfAccounts::class, 'bank_account_id'); }
    public function lines()       { return $this->hasMany(BankStatementLine::class)->orderBy('line_date')->orderBy('id'); }
    public function creator()     { return $this->belongsTo(User::class, 'created_by'); }
}
