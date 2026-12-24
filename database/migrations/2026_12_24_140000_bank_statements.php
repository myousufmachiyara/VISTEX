<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Bank statement import: each statement line becomes a receipt / payment voucher against the bank account.
// Rules remember which account (and party) a description was posted to, to suggest it next time.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('bank_statements')) {
            Schema::create('bank_statements', function (Blueprint $t) {
                $t->id();
                $t->string('import_no', 30)->unique();
                $t->unsignedBigInteger('bank_account_id')->index();
                $t->string('file_name', 191)->nullable();
                $t->date('from_date')->nullable();
                $t->date('to_date')->nullable();
                $t->unsignedInteger('lines_count')->default(0);
                $t->unsignedInteger('posted_count')->default(0);
                $t->decimal('total_in', 15, 2)->default(0);
                $t->decimal('total_out', 15, 2)->default(0);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('bank_statement_lines')) {
            Schema::create('bank_statement_lines', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('bank_statement_id')->index();
                $t->unsignedBigInteger('bank_account_id');
                $t->date('line_date');
                $t->string('description', 500)->nullable();
                $t->string('ref_no', 100)->nullable();
                $t->decimal('money_in', 15, 2)->default(0);   // deposit / credit on the statement
                $t->decimal('money_out', 15, 2)->default(0);  // withdrawal / debit on the statement
                $t->decimal('balance', 15, 2)->nullable();
                $t->string('hash', 64)->index();               // bank + date + amount + description + ref, to catch double imports
                $t->unsignedBigInteger('account_id')->nullable();
                $t->string('party_type', 20)->nullable();
                $t->unsignedBigInteger('party_id')->nullable();
                $t->unsignedBigInteger('voucher_id')->nullable();
                $t->timestamps();
                $t->index(['bank_account_id', 'hash']);
            });
        }
        if (!Schema::hasTable('bank_statement_rules')) {
            Schema::create('bank_statement_rules', function (Blueprint $t) {
                $t->id();
                $t->string('pattern', 120)->index();           // normalised start of the description
                $t->string('direction', 3);                    // in / out
                $t->unsignedBigInteger('account_id');
                $t->string('party_type', 20)->nullable();
                $t->unsignedBigInteger('party_id')->nullable();
                $t->unsignedInteger('hits')->default(1);
                $t->timestamps();
                $t->unique(['pattern', 'direction']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_statement_rules');
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('bank_statements');
    }
};
