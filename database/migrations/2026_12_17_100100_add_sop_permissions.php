<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** SOP and training permissions. */
return new class extends Migration
{
    public const GROUPS = [
        'Procedures & Training' => ['View SOPs', 'Manage SOPs', 'Approve SOPs', 'Record training', 'Manage staff list'],
    ];

    public const ROLES = [
        'Super Admin' => '*', 'Admin' => '*', 'Farm Manager' => '*',
        'Record Keeper' => ['View SOPs', 'Record training'], 'Sales Officer' => ['View SOPs'], 'Accountant' => ['View SOPs', 'Manage staff list'], 'Viewer' => ['View SOPs'],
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
