<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Purchasing and input store permissions. */
return new class extends Migration
{
    public const GROUPS = [
        'Purchasing' => ['View purchases', 'Create purchases', 'Approve purchases', 'Receive goods', 'Record supplier payment'],
        'Input Store' => ['View store', 'Issue from store', 'Manage store'],
    ];

    public const ROLES = [
        'Super Admin' => '*', 'Admin' => '*', 'Farm Manager' => '*',
        'Accountant' => ['View purchases', 'Create purchases', 'Approve purchases', 'Record supplier payment', 'View store'],
        'Record Keeper' => ['View purchases', 'Receive goods', 'View store', 'Issue from store'],
        'Viewer' => ['View purchases', 'View store'],
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $all = [];
        foreach (self::GROUPS as $title => $names) {
            foreach ($names as $name) {
                Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['title' => $title]);
                $all[] = $name;
            }
        }
        foreach (self::ROLES as $roleName => $perms) {
            Role::where('name', $roleName)->where('guard_name', 'web')->first()?->givePermissionTo($perms === '*' ? $all : $perms);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::whereIn('name', collect(self::GROUPS)->flatten())->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
