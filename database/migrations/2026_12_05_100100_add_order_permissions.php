<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Customer order permissions. */
return new class extends Migration
{
    public const GROUPS = ['Orders' => ['View orders', 'Create orders', 'Confirm orders', 'Pack and dispatch orders', 'Record order payment', 'Override credit limit', 'Manage prices']];

    public const ROLES = [
        'Super Admin' => '*', 'Admin' => '*', 'Farm Manager' => '*',
        'Sales Officer' => ['View orders', 'Create orders', 'Confirm orders', 'Pack and dispatch orders', 'Record order payment'],
        'Accountant' => ['View orders', 'Record order payment', 'Manage prices'],
        'Record Keeper' => ['View orders', 'Pack and dispatch orders'],
        'Viewer' => ['View orders'],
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
