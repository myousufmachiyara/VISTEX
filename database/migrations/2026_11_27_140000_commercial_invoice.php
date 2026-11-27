<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Spatie\Permission\Models\{Permission, Role};

/**
 * Production part 5: dispatch of finalized packing lists and the commercial invoice.
 *  - A finalized packing list goes out on a normal sale gate pass (stock_movements.packing_list_id), taking packed stock;
 *    at the gate the stock leaves and cost of goods sold is posted (existing flow).
 *  - Delivered packing lists are billed on a commercial invoice (customer_invoices.format = 'commercial') in the client's
 *    format: shipper / consignee, shipment details, lines per SKU in yards with packages, banking info, approver.
 *  - company_settings: shipper, bank and approver details printed on the invoice.
 * Safe to re-run.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('company_settings')) {
            Schema::create('company_settings', function (Blueprint $t) {
                $t->id();
                $t->string('key', 60)->unique();
                $t->text('value')->nullable();
                $t->timestamps();
            });
        }
        $defaults = [
            'company_name' => 'Vistex (Private) Limited', 'company_address' => 'F-128, Hub River Road, SITE Area, Karachi, Pakistan',
            'company_ntn' => 'B609307', 'company_stn' => 'B609307',
            'bank_name' => 'Soneri Bank Limited', 'bank_address' => 'B17, SITE Area, Karachi, Pakistan', 'bank_swift' => 'SONEPKKACTO',
            'bank_account_title' => 'Vistex (Private) Limited', 'bank_iban' => 'PK12SONE0003720015091631',
            'approver_name' => 'Mohammad Ahmed Shiwani', 'approver_designation' => 'Director',
            'shipping_method' => 'By Sea CNF', 'country_of_origin' => 'Pakistan', 'shipped_from' => 'Karachi Port, Pakistan', 'hs_code' => '5208.5200',
        ];
        foreach ($defaults as $k => $v) {
            if (!DB::table('company_settings')->where('key', $k)->exists()) {
                DB::table('company_settings')->insert(['key' => $k, 'value' => $v, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        Schema::table('stock_movements', function (Blueprint $t) {
            if (!Schema::hasColumn('stock_movements', 'packing_list_id')) $t->unsignedBigInteger('packing_list_id')->nullable()->index();
        });
        Schema::table('stock_movement_items', function (Blueprint $t) {
            if (!Schema::hasColumn('stock_movement_items', 'cutting_program_line_id')) $t->unsignedBigInteger('cutting_program_line_id')->nullable();
        });
        Schema::table('packing_lists', function (Blueprint $t) {
            if (!Schema::hasColumn('packing_lists', 'customer_invoice_id')) $t->unsignedBigInteger('customer_invoice_id')->nullable()->index();
        });
        Schema::table('customer_invoices', function (Blueprint $t) {
            $cols = [
                'format' => fn() => $t->string('format', 20)->default('standard'),          // standard | commercial
                'job_id' => fn() => $t->unsignedBigInteger('job_id')->nullable(),
                'customer_po_numbers' => fn() => $t->string('customer_po_numbers', 255)->nullable(),
                'consignee_name' => fn() => $t->string('consignee_name', 255)->nullable(),
                'consignee_address' => fn() => $t->text('consignee_address')->nullable(),
                'container_no' => fn() => $t->string('container_no', 100)->nullable(),
                'shipping_method' => fn() => $t->string('shipping_method', 100)->nullable(),
                'fi_number' => fn() => $t->string('fi_number', 100)->nullable(),
                'country_of_origin' => fn() => $t->string('country_of_origin', 100)->nullable(),
                'shipped_from' => fn() => $t->string('shipped_from', 150)->nullable(),
                'destination' => fn() => $t->string('destination', 150)->nullable(),
                'payment_terms' => fn() => $t->string('payment_terms', 150)->nullable(),
                'hs_code' => fn() => $t->string('hs_code', 50)->nullable(),
                'collection' => fn() => $t->string('collection', 255)->nullable(),
                'total_packages' => fn() => $t->unsignedInteger('total_packages')->default(0),
            ];
            foreach ($cols as $c => $add) if (!Schema::hasColumn('customer_invoices', $c)) $add();
        });
        Schema::table('customer_invoice_items', function (Blueprint $t) {
            if (!Schema::hasColumn('customer_invoice_items', 'cutting_program_line_id')) $t->unsignedBigInteger('cutting_program_line_id')->nullable();
            if (!Schema::hasColumn('customer_invoice_items', 'packages')) $t->unsignedInteger('packages')->default(0);
        });

        if (Schema::hasTable('permissions')) {
            app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
            $super = Role::where('name', 'superadmin')->first();
            $perm = Permission::firstOrCreate(['name' => 'company_settings.edit', 'guard_name' => 'web']); // created first: ?-> would skip it on a fresh install
            $super?->givePermissionTo($perm);
            app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Schema::table('customer_invoice_items', function (Blueprint $t) {
            foreach (['cutting_program_line_id', 'packages'] as $c) if (Schema::hasColumn('customer_invoice_items', $c)) $t->dropColumn($c);
        });
        Schema::table('customer_invoices', function (Blueprint $t) {
            foreach (['format', 'job_id', 'customer_po_numbers', 'consignee_name', 'consignee_address', 'container_no', 'shipping_method', 'fi_number',
                      'country_of_origin', 'shipped_from', 'destination', 'payment_terms', 'hs_code', 'collection', 'total_packages'] as $c) {
                if (Schema::hasColumn('customer_invoices', $c)) $t->dropColumn($c);
            }
        });
        Schema::table('packing_lists', function (Blueprint $t) { if (Schema::hasColumn('packing_lists', 'customer_invoice_id')) $t->dropColumn('customer_invoice_id'); });
        Schema::table('stock_movement_items', function (Blueprint $t) { if (Schema::hasColumn('stock_movement_items', 'cutting_program_line_id')) $t->dropColumn('cutting_program_line_id'); });
        Schema::table('stock_movements', function (Blueprint $t) { if (Schema::hasColumn('stock_movements', 'packing_list_id')) $t->dropColumn('packing_list_id'); });
        Schema::dropIfExists('company_settings');
        Permission::where('name', 'company_settings.edit')->delete();
    }
};
