<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parking_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('parking_businesses')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('parking_locations')->cascadeOnDelete();
            $table->foreignId('vehicle_category_id')->constrained('vehicle_categories')->cascadeOnDelete();
            $table->decimal('hourly_rate', 12, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['location_id', 'vehicle_category_id'], 'uk_rates_loc_cat');
            $table->index(['business_id', 'location_id']);
        });

        Schema::create('parking_capacity', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('parking_businesses')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('parking_locations')->cascadeOnDelete();
            $table->foreignId('vehicle_category_id')->constrained('vehicle_categories')->cascadeOnDelete();
            $table->unsignedInteger('total_spaces')->default(0);
            $table->timestamps();

            $table->unique(['location_id', 'vehicle_category_id'], 'uk_capacity_loc_cat');
            $table->index(['business_id', 'location_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parking_capacity');
        Schema::dropIfExists('parking_rates');
    }
};
