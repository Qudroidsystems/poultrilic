<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Farm roles with sensible permission sets. Safe to run again: roles are created if missing and their
 * permissions are resynced to the lists below (Super Admin and Admin always get every permission), so roles
 * pick up new permissions after an upgrade. Roles the farm created itself are left alone.
 */
class RoleTableSeeder extends Seeder
{
    public const ROLES = [
        'Super Admin' => ['badge' => 'badge bg-success', 'permissions' => '*'],
        'Admin' => ['badge' => 'badge bg-primary', 'permissions' => '*'],
        'Farm Manager' => ['badge' => 'badge bg-info', 'permissions' => [
            'dashboard', 'View flock', 'Create flock', 'Update flock', 'Merge flock',
            'View weekly-entry', 'Create weekly-entry', 'Update weekly-entry',
            'View daily-entry', 'Create daily-entry', 'Update daily-entry', 'Delete daily-entry',
            'View livestock', 'Create livestock record', 'Update livestock record', 'Delete livestock record', 'Manage livestock units',
            'View land', 'Manage land', 'View crops', 'Manage crop seasons', 'Record crop observations', 'Manage crop setup',
            'View diary', 'Create diary entry', 'Update diary entry', 'Delete diary entry', 'Approve diary',
            'View produce', 'Record harvest', 'Move produce', 'Manage produce products',
            'View orders', 'Create orders', 'Confirm orders', 'Pack and dispatch orders', 'Record order payment', 'Override credit limit', 'Manage prices',
            'View purchases', 'Create purchases', 'Approve purchases', 'Receive goods', 'Record supplier payment', 'View store', 'Issue from store', 'Manage store',
            'View accounts', 'Post journals', 'Manage chart of accounts', 'Close accounting periods',
            'View sprays', 'Record sprays', 'Release held produce', 'View health', 'Record health', 'Manage health programmes', 'Manage feed formulas', 'Mix feed', 'View water', 'Record water', 'Manage water sources', 'View biosecurity', 'Record biosecurity', 'Manage biosecurity', 'View losses', 'Record losses', 'Manage losses', 'View equipment', 'Record maintenance', 'Manage equipment', 'View lab tests', 'Record lab tests', 'Manage lab tests', 'View SOPs', 'Manage SOPs', 'Approve SOPs', 'Record training', 'Manage staff list', 'View labour', 'Record attendance', 'Approve work', 'Run payroll', 'Manage pay rates', 'View market prices', 'View budgets', 'Manage budgets', 'View risk and insurance', 'Manage risk and insurance', 'View document vault', 'Record market prices', 'View budgets', 'Manage budgets',
            'Import records', 'View reports', 'Manage reports',
            'View sale', 'View customer', 'View expense', 'View feed', 'Create feed', 'Update feed', 'View settings',
        ]],
        'Record Keeper' => ['badge' => 'badge bg-warning', 'permissions' => [
            'View flock', 'View weekly-entry', 'Create weekly-entry',
            'View daily-entry', 'Create daily-entry', 'Update daily-entry',
            'View livestock', 'Create livestock record', 'Update livestock record',
            'View land', 'View crops', 'Record crop observations', 'View diary', 'Create diary entry', 'Update diary entry',
            'View produce', 'Record harvest', 'View orders', 'Pack and dispatch orders',
            'View purchases', 'Receive goods', 'View store', 'Issue from store', 'View sprays', 'Record sprays', 'View health', 'Record health', 'Mix feed', 'View water', 'Record water', 'View biosecurity', 'Record biosecurity', 'View losses', 'Record losses', 'View equipment', 'Record maintenance', 'View lab tests', 'Record lab tests', 'View SOPs', 'Record training', 'View labour', 'Record attendance', 'View market prices', 'Record market prices',
            'Import records', 'View feed',
        ]],
        'Sales Officer' => ['badge' => 'badge bg-secondary', 'permissions' => [
            'View flock', 'View sale', 'Create sale', 'Update sale', 'Create payment', 'View produce', 'Move produce',
            'View orders', 'Create orders', 'Confirm orders', 'Pack and dispatch orders', 'Record order payment', 'View sprays', 'View health', 'View biosecurity', 'Record biosecurity', 'View SOPs', 'View market prices', 'Record market prices',
            'View customer', 'Create customer', 'Update customer', 'View reports',
        ]],
        'Accountant' => ['badge' => 'badge bg-dark', 'permissions' => [
            'dashboard', 'View flock', 'View reports', 'Manage reports', 'View produce',
            'View orders', 'Record order payment', 'Manage prices',
            'View purchases', 'Create purchases', 'Approve purchases', 'Record supplier payment', 'View store',
            'View accounts', 'Post journals', 'Manage chart of accounts', 'Close accounting periods',
            'View sale', 'Create payment', 'Delete payment', 'View customer',
            'View expense', 'Create expense', 'Update expense', 'Delete expense',
            'View feed', 'Create feed', 'Update feed', 'View settings', 'Update settings', 'View water', 'View losses', 'Record losses', 'View equipment', 'Manage equipment', 'View SOPs', 'Manage staff list', 'View labour', 'Run payroll', 'Manage pay rates', 'View market prices',
        ]],
        'Viewer' => ['badge' => 'badge bg-light text-dark', 'permissions' => [
            'dashboard', 'View flock', 'View weekly-entry', 'View daily-entry', 'View livestock', 'View land', 'View crops', 'View diary', 'View produce', 'View orders', 'View purchases', 'View store', 'View sprays', 'View health', 'View water', 'View biosecurity', 'View losses', 'View equipment', 'View lab tests', 'View SOPs', 'View market prices', 'View risk and insurance', 'View reports',
        ]],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $all = Permission::where('guard_name', 'web')->pluck('name')->all();

        foreach (self::ROLES as $name => $def) {
            $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            if (! $role->badge) {
                $role->forceFill(['badge' => $def['badge']])->save();
            }
            $wanted = $def['permissions'] === '*' ? $all : array_values(array_intersect($def['permissions'], $all));
            $role->syncPermissions($wanted);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
