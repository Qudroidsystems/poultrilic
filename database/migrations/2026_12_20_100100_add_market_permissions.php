<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Market price permissions. */
return new class extends Migration
{
    public const GROUPS = [
        'Market Prices' => ['View market prices', 'Record market prices'],
    ];

    public const ROLES = [
        'Super Admin' => '*', 'Admin' => '*', 'Farm Manager' => '*',
        'Record Keeper' => ['View market prices', 'Record market prices'], 'Sales Officer' => ['View market prices', 'Record market prices'], 'Accountant' => ['View market prices'], 'Viewer' => ['View market prices'],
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
