<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\{Permission, Role};

/**
 * Mill bill: the mill is owed its processing charge only when its bill is entered and matched to GRNs.
 *  - Processing GRNs approved from now on credit "Unbilled Processing Charges" (charge_accrued = true) instead of the vendor.
 *  - A mill bill picks those GRNs (GRN meters × PO rate, billed as is) and moves the charge (+ GST) to the vendor's payable.
 *  - GRNs approved before this change were already payable at GRN and are not billed again.
 * Safe to re-run.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_receivings', function (Blueprint $t) {
            if (!Schema::hasColumn('purchase_receivings', 'charge_accrued')) $t->boolean('charge_accrued')->default(false);
            if (!Schema::hasColumn('purchase_receivings', 'mill_bill_id'))   $t->unsignedBigInteger('mill_bill_id')->nullable()->index();
        });
        if (!Schema::hasTable('mill_bills')) {
            Schema::create('mill_bills', function (Blueprint $t) {
                $t->id();
                $t->string('bill_no', 40)->unique();                 // ours
                $t->string('vendor_bill_no', 100);                   // the mill's own bill number
                $t->unsignedBigInteger('vendor_id');
                $t->date('bill_date');
                $t->date('due_date')->nullable();
                $t->decimal('meters', 15, 3)->default(0);
                $t->decimal('charge_amount', 15, 2)->default(0);     // processing charge (= unbilled cleared)
                $t->decimal('gst_amount', 15, 2)->default(0);
                $t->decimal('total', 15, 2)->default(0);             // owed to the mill
                $t->decimal('vendor_bill_amount', 15, 2)->default(0); // as written on the mill's bill
                $t->string('status', 20)->default('Posted');         // Posted | Cancelled
                $t->text('remarks')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['vendor_id', 'status']);
            });
        }
        if (!Schema::hasTable('mill_bill_items')) {
            Schema::create('mill_bill_items', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('mill_bill_id');
                $t->unsignedBigInteger('purchase_receiving_id');
                $t->unsignedBigInteger('purchase_order_id');
                $t->decimal('meters', 15, 3);
                $t->decimal('rate', 15, 4);
                $t->decimal('charge_amount', 15, 2);
                $t->decimal('gst_rate', 6, 2)->default(0);
                $t->decimal('gst_amount', 15, 2)->default(0);
                $t->timestamps();
                $t->foreign('mill_bill_id')->references('id')->on('mill_bills')->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('head_of_accounts')) \App\Support\PurchaseAccounts::ensure();

        if (Schema::hasTable('permissions')) {
            app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
            $super = Role::where('name', 'superadmin')->first();
            foreach (['index', 'create', 'delete', 'print'] as $a) {
                $perm = Permission::firstOrCreate(['name' => "mill_bills.{$a}", 'guard_name' => 'web']);
                $super?->givePermissionTo($perm);
            }
            app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mill_bill_items');
        Schema::dropIfExists('mill_bills');
        Schema::table('purchase_receivings', function (Blueprint $t) {
            foreach (['charge_accrued', 'mill_bill_id'] as $c) if (Schema::hasColumn('purchase_receivings', $c)) $t->dropColumn($c);
        });
        Permission::where('name', 'like', 'mill_bills.%')->delete();
    }
};
