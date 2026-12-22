<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\{Permission, Role};

/** Permission for the Accounting reports (trial balance, P&L, balance sheet, ledgers…). Safe to re-run. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('permissions')) return;
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        $p = Permission::firstOrCreate(['name' => 'reports.accounts', 'guard_name' => 'web']);
        Role::where('name', 'superadmin')->first()?->givePermissionTo($p);
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'reports.accounts')->delete();
    }
};
