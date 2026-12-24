<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Accounts record the vendor's invoice against an approved GRN when it arrives. Safe to re-run.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_receivings', function (Blueprint $t) {
            if (!Schema::hasColumn('purchase_receivings', 'vendor_invoice_no'))    $t->string('vendor_invoice_no', 100)->nullable()->after('remarks');
            if (!Schema::hasColumn('purchase_receivings', 'vendor_invoice_date'))  $t->date('vendor_invoice_date')->nullable()->after('vendor_invoice_no');
            if (!Schema::hasColumn('purchase_receivings', 'vendor_invoice_files')) $t->json('vendor_invoice_files')->nullable()->after('vendor_invoice_date');
            if (!Schema::hasColumn('purchase_receivings', 'vendor_invoice_by'))    $t->unsignedBigInteger('vendor_invoice_by')->nullable()->after('vendor_invoice_files');
            if (!Schema::hasColumn('purchase_receivings', 'vendor_invoice_at'))    $t->timestamp('vendor_invoice_at')->nullable()->after('vendor_invoice_by');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_receivings', fn(Blueprint $t) => $t->dropColumn(array_values(array_filter(
            ['vendor_invoice_no', 'vendor_invoice_date', 'vendor_invoice_files', 'vendor_invoice_by', 'vendor_invoice_at'],
            fn($c) => Schema::hasColumn('purchase_receivings', $c)))));
    }
};
