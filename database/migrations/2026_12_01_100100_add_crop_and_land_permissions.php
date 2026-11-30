<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permissions for the land register and crops. Super Admin and Admin get all of them; Farm Manager gets all;
 * Record Keeper can view and confirm stages; Viewer can view.
 */
return new class extends Migration
{
    public const GROUPS = [
        'Land' => ['View land', 'Manage land'],
        'Crops' => ['View crops', 'Manage crop seasons', 'Record crop observations', 'Manage crop setup'],
    ];

    public const ROLES = [
        'Super Admin' => '*',
        'Admin' => '*',
        'Farm Manager' => '*',
        'Record Keeper' => ['View land', 'View crops', 'Record crop observations'],
        'Viewer' => ['View land', 'View crops'],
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
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            $role?->givePermissionTo($perms === '*' ? $all : $perms);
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
