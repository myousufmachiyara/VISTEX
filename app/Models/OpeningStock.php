<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Opening stock at go-live (warehouses and mills). Draft → Approved; approval posts stock + the opening voucher. */
class OpeningStock extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 'Draft';
    public const STATUS_APPROVED = 'Approved';

    protected $fillable = ['doc_no', 'posting_date', 'status', 'remarks', 'total_quantity', 'total_amount', 'created_by', 'approved_by', 'approved_at'];
    protected $casts = ['posting_date' => 'date', 'approved_at' => 'datetime'];

    public function items()    { return $this->hasMany(OpeningStockItem::class); }
    public function creator()  { return $this->belongsTo(User::class, 'created_by'); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }

    public function isDraft(): bool { return $this->status === self::STATUS_DRAFT; }
}
