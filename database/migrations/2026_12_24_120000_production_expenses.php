<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Expenses booked against a production order (labour, freight, stitching, misc.), with the account that pays / owes them
// and the staff member (staff account in the Chart of Accounts) responsible.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('production_expenses')) return;
        Schema::create('production_expenses', function (Blueprint $t) {
            $t->id();
            $t->string('expense_no', 30)->unique();
            $t->unsignedBigInteger('job_production_id')->index();
            $t->date('expense_date');
            $t->unsignedBigInteger('expense_account_id');          // debit
            $t->unsignedBigInteger('payable_account_id');          // credit: vendor payable, cash, bank, accrued, staff …
            $t->unsignedBigInteger('vendor_id')->nullable();       // when the payable account is a vendor control account
            $t->unsignedBigInteger('staff_account_id')->nullable()->index(); // staff reference (COA account)
            $t->decimal('amount', 15, 2);
            $t->string('ref_no', 100)->nullable();
            $t->string('description', 500)->nullable();
            $t->json('attachments')->nullable();
            $t->unsignedBigInteger('voucher_id')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
    }

    public function down(): void { Schema::dropIfExists('production_expenses'); }
};
