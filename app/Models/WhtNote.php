<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class WhtNote extends Model
{
    use SoftDeletes;

    protected $fillable = ['wht_no', 'party_type', 'party_id', 'reference_type', 'reference_id', 'note_date', 'currency', 'exchange_rate',
        'base_amount', 'rate', 'amount', 'amount_pkr', 'account_id', 'certificate_no', 'remarks', 'voucher_id', 'customer_credit_note_id', 'pdc_reduced', 'created_by'];
    protected $casts = ['note_date' => 'date', 'amount' => 'decimal:2', 'amount_pkr' => 'decimal:2', 'base_amount' => 'decimal:2'];

    public function account() { return $this->belongsTo(ChartOfAccounts::class); }
    public function voucher() { return $this->belongsTo(Voucher::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function party()   { return $this->party_type === 'customer' ? $this->belongsTo(Customer::class, 'party_id') : $this->belongsTo(Vendor::class, 'party_id'); }

    public function getPartyNameAttribute(): ?string
    {
        return ($this->party_type === 'customer' ? Customer::find($this->party_id) : Vendor::find($this->party_id))?->name;
    }

    public function getDocumentNoAttribute(): ?string
    {
        return $this->reference_type ? app(\App\Services\StatementService::class)->documentNo($this->reference_type, $this->reference_id) : null;
    }

    public static function forDocument(string $type, int $id)
    {
        return static::with('creator')->where('reference_type', $type)->where('reference_id', $id)->orderBy('id')->get();
    }
}
