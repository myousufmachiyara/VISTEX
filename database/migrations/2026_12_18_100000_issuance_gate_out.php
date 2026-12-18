<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Yarn issued to the weaver physically leaves our warehouse, so it goes out on a gate pass: the gatekeeper checks it
 * and lets it out (Gate Out). Greige issued at the processing mill does not move — it is already there — so it has no gate step.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('issuances', function (Blueprint $t) {
            if (!Schema::hasColumn('issuances', 'gate_out_at')) {
                $t->timestamp('gate_out_at')->nullable()->after('received_by_name');
                $t->foreignId('gate_out_by')->nullable()->after('gate_out_at')->constrained('users')->nullOnDelete();
                $t->string('gate_remarks', 500)->nullable()->after('gate_out_by');
            }
        });
        // yarn issued before this change has already left — don't queue it at the gate
        DB::table('issuances')->where('issue_type', 'yarn_weaving')->whereNull('gate_out_at')->update(['gate_out_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('issuances', function (Blueprint $t) {
            $t->dropConstrainedForeignId('gate_out_by');
            $t->dropColumn(['gate_out_at', 'gate_remarks']);
        });
    }
};
