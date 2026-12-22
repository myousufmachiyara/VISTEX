<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChartOfAccounts extends Model
{
    use SoftDeletes;

    protected $table = 'chart_of_accounts';

    protected $fillable = [
        'account_code', 'shoa_id', 'name', 'account_type',
        'receivables', 'payables', 'credit_limit',
        'opening_balance', 'opening_date',
        'remarks', 'address', 'contact_no',
        'is_active', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'receivables'      => 'decimal:2',
        'payables'         => 'decimal:2',
        'credit_limit'     => 'decimal:2',
        'opening_balance'  => 'decimal:2',
        'opening_date'     => 'date',
        'is_active'        => 'boolean',
    ];

    public function subHead() { return $this->belongsTo(SubHeadOfAccounts::class, 'shoa_id'); }

    public function scopeActive($q) { return $q->where('is_active', true); }

    /**
     * Next free account code for a sub-head, following the existing numbering (head digit + group + 3-digit serial,
     * e.g. 102001, 102002 for Bank Accounts). A sub-head with no accounts yet starts the next free group of its head.
     */
    public static function nextCode(int $shoaId): string
    {
        $sub = SubHeadOfAccounts::findOrFail($shoaId);
        $taken = fn(string $c) => static::withTrashed()->where('account_code', $c)->exists();
        $numeric = fn($q) => $q->whereRaw("account_code REGEXP '^[0-9]{6}$'");

        $last = $numeric(static::withTrashed()->where('shoa_id', $shoaId))->orderByDesc('account_code')->value('account_code');
        if ($last) {
            $code = (int) $last + 1;
        } else {
            $head = (int) $sub->hoa_id;
            $top = $numeric(static::withTrashed()->where('account_code', 'like', $head . '%'))->orderByDesc('account_code')->value('account_code');
            $code = $top ? ((intdiv((int) $top, 1000) + 1) * 1000 + 1) : ($head * 100000 + 1001);
        }
        while ($taken((string) $code)) $code++;
        return (string) $code;
    }

    // Running balance = opening + all posted voucher entries
    public function getBalanceAttribute(): float
    {
        $net = VoucherEntry::where('account_id', $this->id)
            ->selectRaw('COALESCE(SUM(debit),0) - COALESCE(SUM(credit),0) as net')
            ->value('net');

        return (float) $this->opening_balance + (float) $net;
    }
}