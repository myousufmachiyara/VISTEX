<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerInvoice extends Model
{
    public const STATUSES = ['Unpaid' => 'Unpaid', 'PartiallyPaid' => 'Partially Paid', 'Paid' => 'Paid', 'Cancelled' => 'Cancelled'];

    protected $fillable = ['invoice_no', 'customer_id', 'invoice_date', 'due_date', 'currency', 'exchange_rate', 'subtotal', 'tax_amount',
        'total', 'total_pkr', 'paid_amount', 'status', 'remarks', 'created_by', 'brokerage_amount', 'credited_amount',
        'format', 'job_id', 'customer_po_numbers', 'consignee_name', 'consignee_address', 'container_no', 'shipping_method', 'fi_number',
        'country_of_origin', 'shipped_from', 'destination', 'payment_terms', 'hs_code', 'collection', 'total_packages'];
    protected $casts = ['invoice_date' => 'date', 'due_date' => 'date', 'exchange_rate' => 'float', 'subtotal' => 'float',
        'tax_amount' => 'float', 'total' => 'float', 'total_pkr' => 'float', 'paid_amount' => 'float'];

    public function items()       { return $this->hasMany(CustomerInvoiceItem::class); }
    public function customer()    { return $this->belongsTo(Customer::class); }
    public function creator()     { return $this->belongsTo(User::class, 'created_by'); }
    public function allocations() { return $this->hasMany(CustomerReceiptAllocation::class); }
    public function creditApplications() { return $this->hasMany(CustomerCreditApplication::class); }
    public function creditNotes() { return $this->hasMany(CustomerCreditNote::class); }
    public function job()         { return $this->belongsTo(Job::class); }
    public function packingLists() { return $this->hasMany(PackingList::class); }

    public function isCommercial(): bool { return $this->format === 'commercial'; }

    public function getBalanceAttribute(): float { return round($this->total - $this->paid_amount, 2); }
    public function getStatusLabelAttribute(): string { return self::STATUSES[$this->status] ?? $this->status; }
    public function getStatusBadgeAttribute(): string
    {
        return match ($this->status) { 'Paid' => 'success', 'PartiallyPaid' => 'primary', 'Cancelled' => 'secondary', default => 'warning text-dark' };
    }
    public function isOverdue(): bool { return $this->balance > 0.004 && $this->due_date && $this->due_date->isPast() && $this->status !== 'Cancelled'; }
}
