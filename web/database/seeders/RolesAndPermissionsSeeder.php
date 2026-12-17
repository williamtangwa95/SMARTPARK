<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'manage system',
            'manage businesses',
            'manage business profile',
            'manage locations',
            'manage managers',
            'manage attendants',
            'manage vehicle categories',
            'manage vehicle brands',
            'manage rates',
            'manage capacity',
            'override capacity',
            'register vehicle entry',
            'process vehicle exit',
            'use anpr',
            'correct ocr plate',
            'collect cash payment',
            'initiate mobile money',
            'reverse payment',
            'cancel session',
            'exception checkout',
            'view consolidated reports',
            'view location reports',
            'view audit logs',
            'view receipts',
        ];

        foreach ($permissions as $perm) {
            Permission::findOrCreate($perm, 'web');
        }

        $superAdmin = Role::findOrCreate('Super Admin', 'web');
        $superAdmin->syncPermissions($permissions);

        $owner = Role::findOrCreate('Business Owner', 'web');
        $owner->syncPermissions([
            'manage business profile',
            'manage locations',
            'manage managers',
            'manage attendants',
            'manage vehicle categories',
            'manage vehicle brands',
            'manage rates',
            'manage capacity',
            'override capacity',
            'register vehicle entry',
            'process vehicle exit',
            'use anpr',
            'correct ocr plate',
            'collect cash payment',
            'initiate mobile money',
            'reverse payment',
            'cancel session',
            'exception checkout',
            'view consolidated reports',
            'view location reports',
            'view audit logs',
            'view receipts',
        ]);

        $manager = Role::findOrCreate('Location Manager', 'web');
        $manager->syncPermissions([
            'manage attendants',
            'override capacity',
            'register vehicle entry',
            'process vehicle exit',
            'use anpr',
            'correct ocr plate',
            'collect cash payment',
            'initiate mobile money',
            'reverse payment',
            'cancel session',
            'exception checkout',
            'view location reports',
            'view audit logs',
            'view receipts',
        ]);

        $attendant = Role::findOrCreate('Parking Attendant', 'web');
        $attendant->syncPermissions([
            'register vehicle entry',
            'process vehicle exit',
            'use anpr',
            'correct ocr plate',
            'collect cash payment',
            'initiate mobile money',
            'view receipts',
        ]);
    }
}
