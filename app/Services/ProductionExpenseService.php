<?php

namespace App\Services;

use App\Models\{ChartOfAccounts, JobProduction, ProductionExpense, Vendor};
use Illuminate\Support\Facades\DB;

/** Expenses against a production order: each one posts a journal (Dr expense, Cr the paying / owing account). */
class ProductionExpenseService
{
    public function __construct(private VoucherService $vouchers, private DocumentNumberService $numbers) {}

    public function save(?ProductionExpense $e, array $d, int $userId): ProductionExpense
    {
        return DB::transaction(function () use ($e, $d, $userId) {
            $p = JobProduction::with('job')->findOrFail($d['job_production_id']);
            $amount = round((float) $d['amount'], 2);
            if ($amount <= 0) throw new \Exception('Enter the amount.');
            $exp = ChartOfAccounts::findOrFail($d['expense_account_id']);
            $staff = !empty($d['staff_account_id']) ? ChartOfAccounts::findOrFail($d['staff_account_id']) : null;
            $payId = !empty($d['payable_account_id']) ? (int) $d['payable_account_id'] : $staff?->id;   // staff's own account when nothing else is chosen
            if (!$payId) throw new \Exception('Choose the payable account (who pays / is owed), or a staff account.');
            $pay = ChartOfAccounts::findOrFail($payId);
            if ($pay->id === $exp->id) throw new \Exception('The expense account and the payable account must be different.');
            $vendor = !empty($d['vendor_id']) ? Vendor::findOrFail($d['vendor_id']) : null;

            $fields = ['job_production_id' => $p->id, 'expense_date' => $d['expense_date'], 'expense_account_id' => $exp->id, 'payable_account_id' => $pay->id,
                'vendor_id' => $vendor?->id, 'staff_account_id' => $staff?->id, 'amount' => $amount, 'ref_no' => trim((string) ($d['ref_no'] ?? '')) ?: null,
                'description' => trim((string) ($d['description'] ?? '')) ?: null, 'updated_by' => $userId];
            if ($e) {
                $e->update($fields);
                $this->vouchers->deleteByReference('ProductionExpense', $e->id);
            } else {
                $e = ProductionExpense::create($fields + ['created_by' => $userId,
                    'expense_no' => $this->numbers->next('production_expense', 'production_expenses', 'expense_no', 'PEX')]);
            }

            $what = trim(($e->description ?: $exp->name) . ($staff ? " · staff: {$staff->name}" : ''));
            $v = $this->vouchers->post('journal', $e->expense_date->format('Y-m-d'), [
                ['account_id' => $exp->id, 'debit' => $amount, 'credit' => 0, 'ref_no' => $e->ref_no, 'narration' => $what],
                ['account_id' => $pay->id, 'debit' => 0, 'credit' => $amount, 'ref_no' => $e->ref_no,
                    'party_type' => $vendor ? 'vendor' : null, 'party_id' => $vendor?->id, 'narration' => $staff && $staff->id !== $pay->id ? "staff: {$staff->name}" : null],
            ], "Production expense {$e->expense_no} — {$p->production_no}" . ($p->job ? " / {$p->job->job_no}" : '') . " — {$what}", 'ProductionExpense', $e->id, $userId);
            $e->update(['voucher_id' => $v->id]);
            return $e->fresh();
        });
    }

    public function delete(ProductionExpense $e, int $userId): void
    {
        DB::transaction(function () use ($e, $userId) {
            $this->vouchers->deleteByReference('ProductionExpense', $e->id);
            $e->update(['updated_by' => $userId, 'voucher_id' => null]);
            $e->delete();
        });
    }

    /** Total booked against a production order (for the job closing report and lists). */
    public static function totalFor(int $productionId): float
    {
        return (float) ProductionExpense::where('job_production_id', $productionId)->sum('amount');
    }
}
