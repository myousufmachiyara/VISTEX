<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\{Permission, Role};

/** Accounting reports for every role that already keeps the accounts (Chart of Accounts / Vouchers), and superadmin. Safe to re-run. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('permissions')) return;
        $reg = app()[\Spatie\Permission\PermissionRegistrar::class];
        $reg->forgetCachedPermissions();
        $p = Permission::firstOrCreate(['name' => 'reports.accounts', 'guard_name' => 'web']);
        foreach (Role::with('permissions')->get() as $role) {
            if ($role->name === 'superadmin' || $role->permissions->whereIn('name', ['coa.index', 'vouchers.index'])->isNotEmpty()) {
                $role->givePermissionTo($p);
            }
        }
        $reg->forgetCachedPermissions();
    }

    public function down(): void {}
};
