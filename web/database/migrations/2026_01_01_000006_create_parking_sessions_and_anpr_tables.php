<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anpr_scans', function (Blueprint $table) {
            $table->id();
            $table->uuid('event_id')->unique();
            $table->foreignId('business_id')->constrained('parking_businesses')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('parking_locations')->cascadeOnDelete();
            $table->unsignedBigInteger('parking_session_id')->nullable()->index();
            $table->string('gate_type', 20)->default('entry'); // entry, exit, manual
            $table->string('raw_ocr_text', 64)->nullable();
            $table->string('normalized_plate', 32)->nullable()->index();
            $table->decimal('confidence', 5, 2)->nullable();
            $table->json('candidates_json')->nullable();
            $table->string('snapshot_path')->nullable();
            $table->timestamp('recognized_at')->nullable();
            $table->string('verification_status', 32)->default('needs_review'); // verified, needs_review, corrected, rejected
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('corrected_plate', 32)->nullable();
            $table->timestamps();

            $table->index(['business_id', 'location_id', 'gate_type']);
        });

        Schema::create('parking_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('parking_businesses')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('parking_locations')->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->foreignId('vehicle_category_id')->constrained('vehicle_categories')->restrictOnDelete();
            $table->string('ticket_number', 40)->unique();
            $table->timestamp('entry_time');
            $table->timestamp('exit_time')->nullable();
            $table->decimal('entry_hourly_rate', 12, 2);
            $table->unsignedInteger('billable_hours')->nullable();
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->string('payment_status', 32)->default('unpaid'); // unpaid, pending, paid, waived
            $table->string('session_status', 32)->default('active'); // active, pending_payment, completed, cancelled
            $table->foreignId('entry_anpr_scan_id')->nullable()->constrained('anpr_scans')->nullOnDelete();
            $table->foreignId('exit_anpr_scan_id')->nullable()->constrained('anpr_scans')->nullOnDelete();
            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('checkout_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('capacity_override_reason')->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->string('exception_checkout_reason')->nullable();
            $table->timestamps();

            $table->index(['location_id', 'vehicle_id', 'session_status'], 'idx_sessions_loc_veh_status');
            $table->index(['location_id', 'vehicle_category_id', 'session_status'], 'idx_sessions_loc_cat_status');
            $table->index(['business_id', 'entry_time']);
        });

        Schema::create('vehicle_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('parking_businesses')->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->foreignId('parking_session_id')->nullable()->constrained('parking_sessions')->cascadeOnDelete();
            $table->string('photo_type', 32); // entry_vehicle, entry_plate, exit_vehicle, exit_plate
            $table->string('file_path');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['parking_session_id', 'photo_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_photos');
        Schema::dropIfExists('parking_sessions');
        Schema::dropIfExists('anpr_scans');
    }
};
