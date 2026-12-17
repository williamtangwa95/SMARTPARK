<?php

namespace Database\Seeders;

use App\Models\ParkingBusiness;
use App\Models\ParkingCapacity;
use App\Models\ParkingLocation;
use App\Models\ParkingRate;
use App\Models\User;
use App\Models\VehicleBrand;
use App\Models\VehicleCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        $superAdmin = User::firstOrCreate(
            ['email' => 'admin@smartpark.tz'],
            [
                'name' => 'SmartPark Super Admin',
                'phone' => '+255700000001',
                'password' => 'SmartPark@2026',
                'is_active' => true,
            ]
        );
        $superAdmin->assignRole('Super Admin');

        $owner = User::firstOrCreate(
            ['email' => 'owner@smartpark.tz'],
            [
                'name' => 'Demo Business Owner',
                'phone' => '+255700000002',
                'password' => 'SmartPark@2026',
                'is_active' => true,
            ]
        );
        $owner->assignRole('Business Owner');

        $business = ParkingBusiness::firstOrCreate(
            ['name' => 'SmartPark Dar es Salaam'],
            [
                'owner_id' => $owner->id,
                'phone' => '+255700000002',
                'email' => 'owner@smartpark.tz',
                'address' => 'Posta, Dar es Salaam, Tanzania',
                'timezone' => 'Africa/Dar_es_Salaam',
                'currency' => 'TZS',
                'is_active' => true,
            ]
        );
        $owner->update(['business_id' => $business->id]);

        $locA = ParkingLocation::firstOrCreate(
            ['business_id' => $business->id, 'name' => 'Posta Central Parking'],
            [
                'code' => 'DSM-01',
                'address' => 'Samora Avenue, Dar es Salaam',
                'contact_phone' => '+255700000010',
                'operating_status' => 'open',
                'is_active' => true,
            ]
        );

        $locB = ParkingLocation::firstOrCreate(
            ['business_id' => $business->id, 'name' => 'Kariakoo Plaza Parking'],
            [
                'code' => 'DSM-02',
                'address' => 'Uhuru Street, Dar es Salaam',
                'contact_phone' => '+255700000011',
                'operating_status' => 'open',
                'is_active' => true,
            ]
        );

        $defaultCategories = [
            ['name' => 'Car', 'rateA' => 2000, 'rateB' => 1500, 'capA' => 100, 'capB' => 80],
            ['name' => 'Motorcycle', 'rateA' => 1000, 'rateB' => 500, 'capA' => 50, 'capB' => 40],
            ['name' => 'Bus', 'rateA' => 5000, 'rateB' => 4000, 'capA' => 15, 'capB' => 10],
            ['name' => 'Truck', 'rateA' => 6000, 'rateB' => 5000, 'capA' => 10, 'capB' => 8],
            ['name' => 'Other', 'rateA' => 2500, 'rateB' => 2000, 'capA' => 20, 'capB' => 15],
        ];

        foreach ($defaultCategories as $catData) {
            $cat = VehicleCategory::firstOrCreate(
                ['business_id' => $business->id, 'slug' => Str::slug($catData['name'])],
                ['name' => $catData['name'], 'is_active' => true]
            );

            ParkingRate::firstOrCreate(
                ['location_id' => $locA->id, 'vehicle_category_id' => $cat->id],
                ['business_id' => $business->id, 'hourly_rate' => $catData['rateA'], 'is_active' => true]
            );
            ParkingRate::firstOrCreate(
                ['location_id' => $locB->id, 'vehicle_category_id' => $cat->id],
                ['business_id' => $business->id, 'hourly_rate' => $catData['rateB'], 'is_active' => true]
            );
            ParkingCapacity::firstOrCreate(
                ['location_id' => $locA->id, 'vehicle_category_id' => $cat->id],
                ['business_id' => $business->id, 'total_spaces' => $catData['capA']]
            );
            ParkingCapacity::firstOrCreate(
                ['location_id' => $locB->id, 'vehicle_category_id' => $cat->id],
                ['business_id' => $business->id, 'total_spaces' => $catData['capB']]
            );
        }

        foreach (['Toyota', 'Nissan', 'Honda', 'Subaru', 'Mercedes-Benz', 'Isuzu', 'Boxer', 'TVS'] as $brandName) {
            VehicleBrand::firstOrCreate(
                ['business_id' => $business->id, 'name' => $brandName],
                ['is_active' => true]
            );
        }

        $this->call(VehicleCatalogSeeder::class);

        $manager = User::firstOrCreate(
            ['email' => 'manager@smartpark.tz'],
            [
                'business_id' => $business->id,
                'name' => 'Posta Location Manager',
                'phone' => '+255700000003',
                'password' => 'SmartPark@2026',
                'is_active' => true,
            ]
        );
        $manager->assignRole('Location Manager');
        $manager->assignedLocations()->syncWithoutDetaching([$locA->id => ['assigned_by' => $owner->id]]);

        $attendant = User::firstOrCreate(
            ['email' => 'attendant@smartpark.tz'],
            [
                'business_id' => $business->id,
                'name' => 'Gate Attendant One',
                'phone' => '+255700000004',
                'password' => 'SmartPark@2026',
                'is_active' => true,
            ]
        );
        $attendant->assignRole('Parking Attendant');
        $attendant->assignedLocations()->syncWithoutDetaching([$locA->id => ['assigned_by' => $manager->id]]);
    }
}
