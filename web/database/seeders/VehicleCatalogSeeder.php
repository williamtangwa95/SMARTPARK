<?php

namespace Database\Seeders;

use App\Models\ParkingBusiness;
use App\Models\ParkingCapacity;
use App\Models\ParkingLocation;
use App\Models\ParkingRate;
use App\Models\VehicleBrand;
use App\Models\VehicleCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class VehicleCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $businesses = ParkingBusiness::all();

        $categories = [
            ['name' => 'Car', 'description' => 'Private sedan, saloon, or hatchback', 'rate' => 2000, 'capacity' => 100],
            ['name' => 'SUV / 4x4', 'description' => 'Sport utility vehicle, Prado, Land Cruiser, etc.', 'rate' => 2500, 'capacity' => 60],
            ['name' => 'Motorcycle', 'description' => 'Two-wheel motorcycle or scooter (MC plates)', 'rate' => 1000, 'capacity' => 50],
            ['name' => 'Bajaj / Tricycle', 'description' => 'Three-wheel passenger or cargo tricycle', 'rate' => 1200, 'capacity' => 30],
            ['name' => 'Pickup / Van', 'description' => 'Double-cab pickup, Hiace, delivery van', 'rate' => 3000, 'capacity' => 30],
            ['name' => 'Minibus / Daladala', 'description' => 'Coaster or medium passenger minibus', 'rate' => 4000, 'capacity' => 20],
            ['name' => 'Bus', 'description' => 'Full-size coach or intercity bus', 'rate' => 5000, 'capacity' => 15],
            ['name' => 'Truck', 'description' => 'Heavy commercial truck or lorry', 'rate' => 6000, 'capacity' => 10],
            ['name' => 'Other', 'description' => 'Special purpose or uncategorized vehicles', 'rate' => 2500, 'capacity' => 20],
        ];

        $brands = [
            // Passenger cars, SUVs & vans common in Tanzania
            'Toyota', 'Nissan', 'Honda', 'Subaru', 'Mazda', 'Mitsubishi', 'Suzuki',
            'Mercedes-Benz', 'BMW', 'Volkswagen', 'Audi', 'Land Rover', 'Ford',
            'Hyundai', 'Kia', 'Lexus', 'Volvo', 'Peugeot', 'Renault', 'Chevrolet', 'Jeep',
            // Commercial vehicles, buses & trucks
            'Isuzu', 'Hino', 'Fuso', 'Scania', 'MAN', 'HOWO (Sinotruk)',
            'Yutong', 'Zhongtong', 'Tata', 'Foton', 'Ashok Leyland',
            // Motorcycles & tricycles
            'Bajaj', 'Boxer', 'TVS', 'SanLG', 'Fecon', 'Yamaha', 'Sanya', 'Haojue', 'Kinglion',
        ];

        foreach ($businesses as $business) {
            $locations = ParkingLocation::where('business_id', $business->id)->get();

            foreach ($categories as $catData) {
                $category = VehicleCategory::firstOrCreate(
                    ['business_id' => $business->id, 'slug' => Str::slug($catData['name'])],
                    [
                        'name' => $catData['name'],
                        'description' => $catData['description'],
                        'is_active' => true,
                    ]
                );

                // Ensure every location under this business has an active rate & capacity for the category
                foreach ($locations as $location) {
                    ParkingRate::firstOrCreate(
                        ['location_id' => $location->id, 'vehicle_category_id' => $category->id],
                        [
                            'business_id' => $business->id,
                            'hourly_rate' => $catData['rate'],
                            'is_active' => true,
                        ]
                    );

                    ParkingCapacity::firstOrCreate(
                        ['location_id' => $location->id, 'vehicle_category_id' => $category->id],
                        [
                            'business_id' => $business->id,
                            'total_spaces' => $catData['capacity'],
                        ]
                    );
                }
            }

            foreach ($brands as $brandName) {
                VehicleBrand::firstOrCreate(
                    ['business_id' => $business->id, 'name' => $brandName],
                    ['is_active' => true]
                );
            }
        }
    }
}
