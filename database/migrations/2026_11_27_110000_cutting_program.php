<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\{Permission, Role};

/**
 * Cutting program (production part 2): management's cutting plan, imported from the client's Excel sheet
 * ("Cutting Program" tab). Its own module — it refers to the customer PO by number only and does not change jobs.
 * Re-importing an updated sheet updates the same lines (matched by PO + SKU + design + article + put-up + consignee).
 * Safe to re-run.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('cutting_program_imports')) {
            Schema::create('cutting_program_imports', function (Blueprint $t) {
                $t->id();
                $t->string('file_name', 255);
                $t->string('sheet', 100)->nullable();
                $t->unsignedInteger('rows_total')->default(0);
                $t->unsignedInteger('added')->default(0);
                $t->unsignedInteger('updated')->default(0);
                $t->unsignedInteger('unchanged')->default(0);
                $t->unsignedInteger('not_in_sheet')->default(0);
                $t->json('warnings')->nullable();
                $t->unsignedBigInteger('imported_by')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('cutting_program_lines')) {
            Schema::create('cutting_program_lines', function (Blueprint $t) {
                $t->id();
                $t->string('line_key', 64)->unique();          // identity across re-imports
                $t->date('planned_ship_date')->nullable();
                $t->string('customer_name', 150);
                $t->unsignedBigInteger('customer_id')->nullable(); // matched by name, if the customer exists
                $t->string('shipment_type', 30)->nullable();      // Direct | Drop Ship
                $t->string('consignee', 255)->nullable();
                $t->string('po_number', 100);
                $t->string('sku', 150);
                $t->string('design', 255)->nullable();
                $t->string('width', 30)->nullable();
                $t->string('quality', 60)->nullable();
                $t->string('article', 100)->nullable();
                $t->unsignedBigInteger('article_id')->nullable(); // production_masters (type article)
                $t->string('put_up', 60)->nullable();             // as written in the sheet: 15, 2.8, "8 Metres", "Sample Yardage"
                $t->decimal('put_up_yards', 12, 4)->nullable();   // yards per unit when it is a size
                $t->decimal('total_yards', 14, 3)->default(0);
                $t->decimal('total_units', 14, 3)->nullable();
                $t->decimal('allowance_pct', 8, 3)->nullable();   // 10 = ±10 %
                $t->string('tp_allowed', 10)->nullable();         // Y | N | N/A  (T/P = bolt in two joined pieces)
                $t->string('bolt_tube_size', 30)->nullable();
                $t->string('belly_band', 10)->nullable();
                $t->unsignedInteger('sheet_row')->nullable();
                $t->boolean('in_latest_sheet')->default(true);
                $t->unsignedBigInteger('last_import_id')->nullable();
                $t->timestamps();
                $t->index(['po_number']);
                $t->index(['planned_ship_date', 'customer_name']);
            });
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        $perms = [];
        foreach (['index', 'create', 'delete'] as $a) $perms[$a] = Permission::firstOrCreate(['name' => "cutting_programs.{$a}", 'guard_name' => 'web']);
        if ($super = Role::where('name', 'superadmin')->first()) $super->givePermissionTo(array_values($perms));
        foreach ($perms as $a => $perm) {
            $from = Permission::where('name', 'production_orders.' . ($a === 'create' ? 'create' : $a))->first();
            if ($from) foreach ($from->roles as $role) $role->givePermissionTo($perm);
        }
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('cutting_program_lines');
        Schema::dropIfExists('cutting_program_imports');
        Permission::where('name', 'like', 'cutting_programs.%')->delete();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
