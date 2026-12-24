<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Withholding tax (WHT) credit notes:
 *  - vendor: we deduct WHT from what we pay (Dr Accounts Payable, Cr WHT Payable) — against a GRN / mill bill or on account;
 *  - customer: the customer deducts WHT from what they pay us (Dr WHT Receivable, Cr Accounts Receivable) — against a sale invoice or on account.
 * Also creates the two WHT accounts and their account mappings if missing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('wht_notes')) {
            Schema::create('wht_notes', function (Blueprint $t) {
                $t->id();
                $t->string('wht_no', 30)->unique();
                $t->string('party_type', 20);                 // vendor / customer
                $t->unsignedBigInteger('party_id');
                $t->string('reference_type', 40)->nullable(); // PurchaseReceiving / MillBill / CustomerInvoice
                $t->unsignedBigInteger('reference_id')->nullable();
                $t->date('note_date');
                $t->string('currency', 3)->default('PKR');
                $t->decimal('exchange_rate', 15, 4)->default(1);
                $t->decimal('base_amount', 15, 2)->default(0);
                $t->decimal('rate', 6, 3)->nullable();         // %
                $t->decimal('amount', 15, 2);                  // in the document currency
                $t->decimal('amount_pkr', 15, 2);
                $t->unsignedBigInteger('account_id');          // WHT payable / receivable
                $t->string('certificate_no', 100)->nullable(); // CPR / challan / certificate
                $t->string('remarks', 500)->nullable();
                $t->unsignedBigInteger('voucher_id')->nullable();
                $t->unsignedBigInteger('customer_credit_note_id')->nullable();
                $t->decimal('pdc_reduced', 15, 2)->default(0); // vendor: how much the payment PDC was reduced
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
                $t->index(['party_type', 'party_id']);
                $t->index(['reference_type', 'reference_id']);
            });
        }
        $this->account('wht_payable', 'Withholding Tax Payable', 'tax_payable', 'sales_tax_payable', 2);
        $this->account('wht_receivable', 'Withholding Tax Receivable (deducted by customers)', 'tax_receivable', 'purchase_tax', 1);
    }

    private function account(string $role, string $name, string $type, string $nextTo, int $head): void
    {
        if (!Schema::hasTable('account_mappings') || DB::table('account_mappings')->where('role_key', $role)->exists()) return;
        $id = DB::table('chart_of_accounts')->whereNull('deleted_at')->where('name', 'like', '%withholding%')->where('account_type', $type)->value('id');
        if (!$id) {
            $near = DB::table('account_mappings')->where('role_key', $nextTo)->value('account_id');
            $shoa = $near ? DB::table('chart_of_accounts')->where('id', $near)->value('shoa_id') : null;
            $shoa ??= DB::table('sub_head_of_accounts')->where('hoa_id', $head)->orderBy('id')->value('id');
            if (!$shoa) return;
            $id = DB::table('chart_of_accounts')->insertGetId(['account_code' => \App\Models\ChartOfAccounts::nextCode($shoa), 'shoa_id' => $shoa, 'name' => $name,
                'account_type' => $type, 'receivables' => 0, 'payables' => 0, 'credit_limit' => 0, 'opening_balance' => 0, 'is_active' => 1,
                'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('account_mappings')->insert(['role_key' => $role, 'account_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void { Schema::dropIfExists('wht_notes'); }
};
