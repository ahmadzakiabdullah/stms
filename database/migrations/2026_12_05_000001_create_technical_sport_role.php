<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Adds technical-sport: the sports centre / chief technical officer, one level
 * above admin-sport. It starts with the same permissions admin-sport has, and
 * the policies give it every sport of its organization plus result sign-off.
 */
return new class extends Migration
{
    public function up(): void
    {
        $role = Role::firstOrCreate(['name' => 'technical-sport', 'guard_name' => 'web']);
        $adminSport = Role::query()->where('name', 'admin-sport')->where('guard_name', 'web')->first();
        if ($adminSport) {
            $role->givePermissionTo($adminSport->permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::query()->where('name', 'technical-sport')->where('guard_name', 'web')->first()?->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
