<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Every permission the app checks, grouped by the title shown on the Permissions page.
 * Safe to run again: missing permissions are added and titles corrected; nothing is removed.
 */
class PermissionTableSeeder extends Seeder
{
    public const GROUPS = [
        'User Management' => ['View user', 'Create user', 'Update user', 'Delete user'],
        'Role Management' => ['View role', 'Create role', 'Update role', 'Delete role', 'Add user-role', 'Update user-role', 'Remove user-role'],
        'Permission Management' => ['View permission', 'Create permission', 'Update permission', 'Delete permission'],
        'Dashboard Management' => ['dashboard'],
        'Flock Management' => ['View flock', 'Create flock', 'Update flock', 'Delete flock', 'Merge flock'],
        'Week Entry Management' => ['View weekly-entry', 'Create weekly-entry', 'Update weekly-entry', 'Delete weekly-entry'],
        'Daily Entry Management' => ['View daily-entry', 'Create daily-entry', 'Update daily-entry', 'Delete daily-entry'],
        'Livestock' => [
            'View livestock', 'Create livestock record', 'Update livestock record', 'Delete livestock record',
            'Manage livestock units', 'Manage livestock types',
        ],
        'Daily Farm Diary' => ['View diary', 'Create diary entry', 'Update diary entry', 'Delete diary entry', 'Approve diary'],
        'Produce' => ['View produce', 'Record harvest', 'Move produce', 'Manage produce products'],
        'Feed Mill' => ['Manage feed formulas', 'Mix feed'],
        'Water' => ['View water', 'Record water', 'Manage water sources'],
        'Biosecurity' => ['View biosecurity', 'Record biosecurity', 'Manage biosecurity'],
        'Losses' => ['View losses', 'Record losses', 'Manage losses'],
        'Equipment' => ['View equipment', 'Record maintenance', 'Manage equipment'],
        'Lab Tests' => ['View lab tests', 'Record lab tests', 'Manage lab tests'],
        'Procedures & Training' => ['View SOPs', 'Manage SOPs', 'Approve SOPs', 'Record training', 'Manage staff list'],
        'Labour & Payroll' => ['View labour', 'Record attendance', 'Approve work', 'Run payroll', 'Manage pay rates'],
        'Market Prices' => ['View market prices', 'Record market prices'],
        'Budgets' => ['View budgets', 'Manage budgets'],
        'Risk & Insurance' => ['View risk and insurance', 'Manage risk and insurance', 'View document vault'],
        'Poultry Health' => ['View health', 'Record health', 'Manage health programmes'],
        'Crop Protection' => ['View sprays', 'Record sprays', 'Release held produce'],
        'Accounts' => ['View accounts', 'Post journals', 'Manage chart of accounts', 'Close accounting periods'],
        'Purchasing' => ['View purchases', 'Create purchases', 'Approve purchases', 'Receive goods', 'Record supplier payment'],
        'Input Store' => ['View store', 'Issue from store', 'Manage store'],
        'Orders' => ['View orders', 'Create orders', 'Confirm orders', 'Pack and dispatch orders', 'Record order payment', 'Override credit limit', 'Manage prices'],
        'Land' => ['View land', 'Manage land'],
        'Crops' => ['View crops', 'Manage crop seasons', 'Record crop observations', 'Manage crop setup'],
        'Imports & Reports' => ['Import records', 'View reports', 'Manage reports'],
        'Sales Management' => ['View sale', 'Create sale', 'Update sale', 'Delete sale', 'Create payment', 'Delete payment'],
        'Customer Management' => ['View customer', 'Create customer', 'Update customer', 'Delete customer'],
        'Expense Management' => ['View expense', 'Create expense', 'Update expense', 'Delete expense'],
        'Feed Management' => ['View feed', 'Create feed', 'Update feed', 'Delete feed'],
        'Settings' => ['View settings', 'Update settings'],
        'Website' => ['Manage website'],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::GROUPS as $title => $names) {
            foreach ($names as $name) {
                Permission::updateOrCreate(['name' => $name, 'guard_name' => 'web'], ['title' => $title]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** All permission names. */
    public static function all(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }
}
