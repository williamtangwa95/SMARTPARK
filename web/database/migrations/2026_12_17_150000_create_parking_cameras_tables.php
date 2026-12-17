<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parking_cameras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('parking_businesses')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('parking_locations')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('zone_name', 120)->nullable();
            $table->string('camera_role', 30)->default('monitoring'); // monitoring, entry_gate, exit_gate
            $table->string('stream_type', 30)->default('rtsp'); // rtsp, http_snapshot, mjpeg, manual_test
            $table->string('stream_url', 500)->nullable();
            $table->decimal('confidence_threshold', 4, 2)->default(0.30);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('last_vehicle_count')->nullable();
            $table->json('last_breakdown_json')->nullable();
            $table->string('last_snapshot_path')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->string('last_status', 30)->default('never_checked'); // never_checked, online, offline
            $table->text('last_error')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['location_id', 'camera_role', 'is_active'], 'idx_cameras_loc_role_active');
            $table->index(['business_id', 'is_active'], 'idx_cameras_biz_active');
        });

        Schema::create('camera_vehicle_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('parking_businesses')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('parking_locations')->cascadeOnDelete();
            $table->foreignId('parking_camera_id')->constrained('parking_cameras')->cascadeOnDelete();
            $table->unsignedInteger('detected_total')->default(0);
            $table->json('breakdown_json')->nullable();
            $table->unsignedInteger('system_active_count')->default(0);
            $table->unsignedInteger('location_camera_total')->default(0);
            $table->integer('variance')->default(0);
            $table->string('snapshot_path')->nullable();
            $table->decimal('processing_time_ms', 8, 1)->nullable();
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('captured_at');
            $table->timestamps();

            $table->index(['location_id', 'captured_at'], 'idx_cam_counts_loc_time');
            $table->index(['parking_camera_id', 'captured_at'], 'idx_cam_counts_cam_time');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('camera_vehicle_counts');
        Schema::dropIfExists('parking_cameras');
    }
};
