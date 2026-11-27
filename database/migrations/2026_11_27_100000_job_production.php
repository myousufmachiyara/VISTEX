<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Spatie\Permission\Models\{Permission, Role};

/**
 * Production (part 1): one production order per customer job.
 *   Kanta  → opens packs of one quality (A first; B / C only when needed) and records the measured meters
 *   QC     → splits opened fabric into passed A / B / C, reprocess at mill, or in-house remedy
 *   Remedy → washing / touching / polishing …, status On hold → In process → Done (back to QC)
 * Masters (editable): QC defects, remedy types, wastage categories, articles (put-up types).
 *
 * Stock statuses used (location_stock_ledger.status):
 *   fresh (unopened, from GRN) → opened → qc_passed | reprocess | remedy → (remedy done) opened
 * Safe to re-run.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('production_masters')) {
            Schema::create('production_masters', function (Blueprint $t) {
                $t->id();
                $t->string('type', 30);                 // defect | remedy_type | wastage | article
                $t->string('name', 100);
                $t->string('code', 30)->nullable();
                $t->decimal('min_length', 10, 3)->nullable();   // wastage: size range (yards)
                $t->decimal('max_length', 10, 3)->nullable();
                $t->boolean('is_waste')->default(true);         // wastage: false = usable piece (e.g. 1-up)
                $t->unsignedInteger('sort')->default(0);
                $t->boolean('is_active')->default(true);
                $t->timestamps();
                $t->unique(['type', 'name']);
                $t->index(['type', 'is_active', 'sort']);
            });
        }

        if (!Schema::hasTable('job_productions')) {
            Schema::create('job_productions', function (Blueprint $t) {
                $t->id();
                $t->string('production_no', 40)->unique();
                $t->unsignedBigInteger('job_id')->unique();     // exactly one production order per job
                $t->date('start_date');
                $t->string('status', 20)->default('Open');      // Open | Closed
                $t->text('remarks')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
                $t->foreign('job_id')->references('id')->on('job_orders');
            });
        }

        if (!Schema::hasTable('production_kantas')) {
            Schema::create('production_kantas', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('job_production_id');
                $t->string('kanta_no', 40)->unique();
                $t->date('kanta_date');
                $t->unsignedBigInteger('location_id');
                $t->unsignedBigInteger('product_id');
                $t->string('lot_no', 100);
                $t->string('quality', 5);                       // A | B | C — the packs opened
                $t->unsignedInteger('packs')->nullable();
                $t->unsignedInteger('rolls')->nullable();
                $t->decimal('meters', 14, 3);                   // measured
                $t->decimal('amount', 16, 2)->default(0);
                $t->text('remarks')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['job_production_id', 'kanta_date']);
                $t->foreign('job_production_id')->references('id')->on('job_productions')->cascadeOnDelete();
            });
        }

        if (!Schema::hasTable('production_qcs')) {
            Schema::create('production_qcs', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('job_production_id');
                $t->string('qc_no', 40)->unique();
                $t->date('qc_date');
                $t->unsignedBigInteger('location_id');
                $t->unsignedBigInteger('product_id');
                $t->string('lot_no', 100);
                $t->string('quality', 5);                       // quality of the opened fabric checked
                $t->decimal('qty_checked', 14, 3);
                $t->unsignedInteger('rolls')->nullable();
                $t->decimal('width_inch', 8, 2)->nullable();
                $t->decimal('gsm', 8, 2)->nullable();
                $t->decimal('gross_kg', 12, 3)->nullable();
                $t->decimal('pass_a', 14, 3)->default(0);
                $t->decimal('pass_b', 14, 3)->default(0);
                $t->decimal('pass_c', 14, 3)->default(0);
                $t->decimal('reprocess_qty', 14, 3)->default(0);
                $t->decimal('remedy_qty', 14, 3)->default(0);
                $t->unsignedBigInteger('remedy_type_id')->nullable();
                $t->json('defects')->nullable();                // production_masters ids (type defect)
                $t->decimal('rate', 14, 4)->default(0);
                $t->text('remarks')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['job_production_id', 'qc_date']);
                $t->foreign('job_production_id')->references('id')->on('job_productions')->cascadeOnDelete();
            });
        }

        if (!Schema::hasTable('production_remedies')) {
            Schema::create('production_remedies', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('job_production_id');
                $t->unsignedBigInteger('production_qc_id');
                $t->string('remedy_no', 40)->unique();
                $t->unsignedBigInteger('remedy_type_id')->nullable();
                $t->unsignedBigInteger('location_id');
                $t->unsignedBigInteger('product_id');
                $t->string('lot_no', 100);
                $t->string('quality', 5);
                $t->decimal('quantity', 14, 3);
                $t->string('status', 20)->default('On hold');   // On hold | In process | Done
                $t->timestamp('started_at')->nullable();
                $t->timestamp('completed_at')->nullable();
                $t->text('remarks')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['job_production_id', 'status']);
                $t->foreign('job_production_id')->references('id')->on('job_productions')->cascadeOnDelete();
            });
        }

        if (!Schema::hasTable('production_remedy_logs')) {
            Schema::create('production_remedy_logs', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('production_remedy_id');
                $t->string('from_status', 20)->nullable();
                $t->string('to_status', 20);
                $t->text('remarks')->nullable();
                $t->unsignedBigInteger('changed_by')->nullable();
                $t->timestamps();
                $t->foreign('production_remedy_id')->references('id')->on('production_remedies')->cascadeOnDelete();
            });
        }

        $this->seedMasters();
        $this->seedPermissions();
    }

    private function seedMasters(): void
    {
        $now = now();
        $rows = [];
        // QC defects (the checkboxes the old QC screen had)
        foreach (['Shade variation', 'Uneven dyeing / patches', 'Print fault / misregistration', 'Stains / spots', 'Holes / tears',
                  'Crease / crush marks', 'Variation width short', 'GSM off', 'Bowing / skew', 'Hand feel / finish', 'Other'] as $i => $n) {
            $rows[] = ['type' => 'defect', 'name' => $n, 'sort' => $i + 1];
        }
        foreach (['Washing', 'Touching', 'Polishing'] as $i => $n) $rows[] = ['type' => 'remedy_type', 'name' => $n, 'sort' => $i + 1];
        // Cutting wastage — ranges in yards, editable by the client
        $rows[] = ['type' => 'wastage', 'name' => 'Chillar', 'min_length' => 0, 'max_length' => 0.25, 'is_waste' => true, 'sort' => 1];
        $rows[] = ['type' => 'wastage', 'name' => 'Pao-pona', 'min_length' => 0.25, 'max_length' => 0.75, 'is_waste' => true, 'sort' => 2];
        $rows[] = ['type' => 'wastage', 'name' => '1-up', 'min_length' => 1, 'max_length' => 2, 'is_waste' => false, 'sort' => 3];
        $rows[] = ['type' => 'wastage', 'name' => '2-up', 'min_length' => 2, 'max_length' => null, 'is_waste' => false, 'sort' => 4];
        // Articles (put-up types) from the cutting program sheet
        foreach (['D/R', 'ROT', 'Flat Fold', 'Charm Square', 'Fat Quarter Bundle', 'Roll Up', 'Ten Square', 'Quick Cut', 'Sample Yardage'] as $i => $n) {
            $rows[] = ['type' => 'article', 'name' => $n, 'sort' => $i + 1];
        }
        foreach ($rows as $r) {
            DB::table('production_masters')->insertOrIgnore($r + ['min_length' => null, 'max_length' => null, 'is_waste' => true,
                'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    private function seedPermissions(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        $perms = [];
        foreach (['index', 'create', 'edit', 'delete'] as $a) {
            $perms[] = Permission::firstOrCreate(['name' => "production_masters.{$a}", 'guard_name' => 'web']);
        }
        if ($super = Role::where('name', 'superadmin')->first()) $super->givePermissionTo($perms);
        // Whoever can manage production orders can also see / edit the production masters
        foreach (['index', 'create', 'edit', 'delete'] as $a) {
            $old = Permission::where('name', "production_orders.{$a}")->first();
            if ($old) foreach ($old->roles as $role) $role->givePermissionTo("production_masters.{$a}");
        }
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (['production_remedy_logs', 'production_remedies', 'production_qcs', 'production_kantas', 'job_productions', 'production_masters'] as $t) {
            Schema::dropIfExists($t);
        }
        Permission::where('name', 'like', 'production_masters.%')->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
