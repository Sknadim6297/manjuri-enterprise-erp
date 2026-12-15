<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Permission;
use App\Models\Role;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        Role::updateOrCreate(
            ['name' => 'super_admin'],
            [
                'display_name' => 'Super Administrator',
                'description' => 'Full access to all features and user management',
            ]
        );

        Role::updateOrCreate(
            ['name' => 'admin'],
            [
                'display_name' => 'Administrator',
                'description' => 'Limited access based on assigned permissions',
            ]
        );

        $permissions = [
            ['name' => 'dashboard', 'display_name' => 'Dashboard', 'description' => 'Access to dashboard overview', 'route_name' => 'dashboard', 'sort_order' => 1],
            ['name' => 'customers', 'display_name' => 'Customers', 'description' => 'Manage customer records', 'route_name' => 'customers.index', 'sort_order' => 2],
            ['name' => 'vendors', 'display_name' => 'Vendors', 'description' => 'Manage vendor records', 'route_name' => 'vendors.index', 'sort_order' => 3],
            ['name' => 'categories', 'display_name' => 'Categories', 'description' => 'Manage categories', 'route_name' => 'categories.index', 'sort_order' => 4],
            ['name' => 'units', 'display_name' => 'Units', 'description' => 'Manage units and category mapping', 'route_name' => 'units.index', 'sort_order' => 5],
            ['name' => 'item_management', 'display_name' => 'Products', 'description' => 'Manage product master', 'route_name' => 'items.index', 'sort_order' => 6],
            ['name' => 'gst_master', 'display_name' => 'GST Master', 'description' => 'Configure GST classifications and rates', 'route_name' => 'gst-masters.index', 'sort_order' => 7],
            ['name' => 'billing', 'display_name' => 'Sales', 'description' => 'Create and manage sales invoices', 'route_name' => 'billing.index', 'sort_order' => 8],
            ['name' => 'purchase_bills', 'display_name' => 'Purchases', 'description' => 'Create and manage purchase bills', 'route_name' => 'purchase-bills.index', 'sort_order' => 9],
            ['name' => 'stock_management', 'display_name' => 'Inventory', 'description' => 'Manage inventory and stock', 'route_name' => 'stocks.index', 'sort_order' => 10],
            ['name' => 'gst_management', 'display_name' => 'GST Reports', 'description' => 'View GST summary reports', 'route_name' => 'gst.index', 'sort_order' => 11],
            ['name' => 'daily_reports', 'display_name' => 'Daily Reports', 'description' => 'View business reports', 'route_name' => 'daily-reports.index', 'sort_order' => 12],
            ['name' => 'admin_users', 'display_name' => 'Admin Users', 'description' => 'Manage admin users', 'route_name' => 'admin-users.index', 'sort_order' => 13],
            ['name' => 'activity_logs', 'display_name' => 'Activity Logs', 'description' => 'View activity logs', 'route_name' => 'activity-logs.index', 'sort_order' => 14],
        ];

        foreach ($permissions as $permission) {
            Permission::updateOrCreate(
                ['name' => $permission['name']],
                array_merge($permission, [
                    'icon' => null,
                    'is_active' => true,
                ])
            );
        }
    }
}
