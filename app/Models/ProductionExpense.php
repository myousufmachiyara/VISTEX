<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductionExpense extends Model
{
    use SoftDeletes;

    protected $fillable = ['expense_no', 'job_production_id', 'expense_date', 'expense_account_id', 'payable_account_id', 'vendor_id',
        'staff_account_id', 'amount', 'ref_no', 'description', 'attachments', 'voucher_id', 'created_by', 'updated_by'];
    protected $casts = ['expense_date' => 'date', 'amount' => 'decimal:2', 'attachments' => 'array'];

    public function production()      { return $this->belongsTo(JobProduction::class, 'job_production_id'); }
    public function expenseAccount()  { return $this->belongsTo(ChartOfAccounts::class, 'expense_account_id'); }
    public function payableAccount()  { return $this->belongsTo(ChartOfAccounts::class, 'payable_account_id'); }
    public function staffAccount()    { return $this->belongsTo(ChartOfAccounts::class, 'staff_account_id'); }
    public function vendor()          { return $this->belongsTo(Vendor::class); }
    public function voucher()         { return $this->belongsTo(Voucher::class); }
    public function creator()         { return $this->belongsTo(User::class, 'created_by'); }

    /** Accounts an expense can be charged to (expense / cost-of-sales types and the Expenses head). */
    public static function expenseAccounts()
    {
        return ChartOfAccounts::with('subHead')->where(fn($q) => $q->whereIn('account_type', ['expenses', 'expense', 'cogs', 'service_cost', 'freight', 'sampling', 'packaging'])
            ->orWhereHas('subHead', fn($s) => $s->where('hoa_id', 5)))->orderBy('account_code')->get();
    }

    /** Accounts that pay or owe the expense. */
    public static function payableAccounts()
    {
        return ChartOfAccounts::whereIn('account_type', ['payable', 'vendor', 'liability', 'cash', 'bank', 'staff', 'advance', 'loan'])
            ->orWhere(fn($q) => $q->whereHas('subHead', fn($s) => $s->where('hoa_id', 2)))->orderBy('account_code')->get();
    }

    /** Staff accounts: type Staff, or under a sub-head / name mentioning staff, employee, salary or advance. */
    public static function staffAccounts()
    {
        return ChartOfAccounts::where(fn($q) => $q->where('account_type', 'staff')
            ->orWhere('name', 'like', '%staff%')->orWhere('name', 'like', '%employee%')
            ->orWhereHas('subHead', fn($s) => $s->where('name', 'like', '%staff%')->orWhere('name', 'like', '%employee%')->orWhere('name', 'like', '%salar%')->orWhere('name', 'like', '%advance%')))
            ->orderBy('name')->get();
    }
}
