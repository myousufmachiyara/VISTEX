<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BankStatementLine extends Model
{
    protected $fillable = ['bank_statement_id', 'bank_account_id', 'line_date', 'description', 'ref_no', 'money_in', 'money_out', 'balance', 'hash',
        'account_id', 'party_type', 'party_id', 'voucher_id'];
    protected $casts = ['line_date' => 'date'];

    public function account() { return $this->belongsTo(ChartOfAccounts::class); }
    public function voucher() { return $this->belongsTo(Voucher::class); }

    public static function hashOf(int $bankId, string $date, float $in, float $out, ?string $desc, ?string $ref): string
    {
        return hash('sha256', implode('|', [$bankId, $date, number_format($in, 2, '.', ''), number_format($out, 2, '.', ''),
            mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $desc))), mb_strtolower(trim((string) $ref))]));
    }
}
