<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Each voucher line can carry its own reference no. (cheque no., bill no. …); its remarks use the existing narration column.
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('voucher_entries', 'ref_no')) {
            Schema::table('voucher_entries', fn(Blueprint $t) => $t->string('ref_no', 100)->nullable()->after('narration'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('voucher_entries', 'ref_no')) {
            Schema::table('voucher_entries', fn(Blueprint $t) => $t->dropColumn('ref_no'));
        }
    }
};
