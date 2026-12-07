<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Spatie\Permission\Models\{Permission, Role};

/**
 * Opening stock at go-live: what is already lying in our warehouses and at the mills.
 *  - Saved as a Draft (can be edited / imported from Excel), then Approved.
 *  - Approval posts each line to the stock ledger as "fresh" stock at its location and lot,
 *    and one voucher: Dr stock account of each category / Cr Opening Balance Equity.
 *  - Greige posted at a processing mill is then issued against a Processing (Mill) P.O like any other greige.
 * Safe to re-run.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('opening_stocks')) {
            Schema::create('opening_stocks', function (Blueprint $t) {
                $t->id();
                $t->string('doc_no', 40)->unique();
                $t->date('posting_date');
                $t->string('status', 20)->default('Draft');      // Draft | Approved
                $t->text('remarks')->nullable();
                $t->decimal('total_quantity', 15, 3)->default(0);
                $t->decimal('total_amount', 15, 2)->default(0);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('approved_by')->nullable();
                $t->timestamp('approved_at')->nullable();
                $t->timestamps();
                $t->softDeletes();
            });
        }
        if (!Schema::hasTable('opening_stock_items')) {
            Schema::create('opening_stock_items', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('opening_stock_id');
                $t->unsignedBigInteger('location_id');
                $t->unsignedBigInteger('product_id');
                $t->string('lot_no', 100)->nullable();
                $t->decimal('bags', 12, 2)->nullable();              // bags / rolls / thans, for reference
                $t->decimal('quantity', 15, 3);
                $t->decimal('rate', 15, 4)->default(0);
                $t->decimal('amount', 15, 2)->default(0);
                $t->string('supplier_name', 191)->nullable();        // weaver / supplier the greige came from
                $t->string('remarks', 255)->nullable();
                $t->timestamps();
                $t->foreign('opening_stock_id')->references('id')->on('opening_stocks')->cascadeOnDelete();
                $t->index(['location_id', 'product_id']);
                $t->index('lot_no');
            });
        }

        // Opening Balance Equity account + mapping (credit side of the opening voucher)
        if (Schema::hasTable('head_of_accounts') && DB::table('head_of_accounts')->where('id', 3)->exists()) {
            $now = now();
            $shoa = DB::table('sub_head_of_accounts')->where('hoa_id', 3)->orderBy('id')->value('id')
                ?? DB::table('sub_head_of_accounts')->insertGetId(['hoa_id' => 3, 'name' => 'Owner Investment / Equity', 'created_at' => $now, 'updated_at' => $now]);
            $acc = DB::table('chart_of_accounts')->where('account_code', '301001')->value('id')
                ?? DB::table('chart_of_accounts')->insertGetId(['account_code' => '301001', 'shoa_id' => $shoa, 'name' => 'Opening Balance Equity',
                    'account_type' => 'equity', 'opening_balance' => 0, 'opening_date' => $now->toDateString(), 'created_at' => $now, 'updated_at' => $now]);
            if (!DB::table('account_mappings')->where('role_key', 'opening_balance_equity')->exists()) {
                DB::table('account_mappings')->insert(['role_key' => 'opening_balance_equity', 'account_id' => $acc, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        if (Schema::hasTable('permissions')) {
            app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
            $perms = collect(['index', 'create', 'edit', 'delete', 'approve'])
                ->map(fn($a) => Permission::firstOrCreate(['name' => "opening_stock.{$a}", 'guard_name' => 'web']));
            if ($super = Role::where('name', 'superadmin')->first()) $super->givePermissionTo($perms);
            app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('opening_stock_items');
        Schema::dropIfExists('opening_stocks');
        if (Schema::hasTable('permissions')) Permission::where('name', 'like', 'opening_stock.%')->delete();
    }
};
