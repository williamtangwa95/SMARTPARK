<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parking_sessions', function (Blueprint $table) {
            $table->index(['location_id', 'session_status', 'vehicle_category_id'], 'idx_ps_loc_status_cat');
            $table->index(['location_id', 'entry_time'], 'idx_ps_loc_entry_time');
            $table->index(['location_id', 'session_status', 'exit_time'], 'idx_ps_loc_status_exit');
            $table->index(['location_id', 'payment_status', 'entry_time'], 'idx_ps_loc_pay_entry');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->index(['location_id', 'status', 'paid_at'], 'idx_pay_loc_status_paid');
            $table->index(['location_id', 'status', 'method', 'paid_at'], 'idx_pay_loc_status_method_paid');
        });

        Schema::table('anpr_scans', function (Blueprint $table) {
            $table->index(['location_id', 'created_at', 'verification_status'], 'idx_anpr_loc_created_ver');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index(['business_id', 'created_at'], 'idx_audit_biz_created');
            $table->index(['location_id', 'created_at'], 'idx_audit_loc_created');
        });
    }

    public function down(): void
    {
        Schema::table('parking_sessions', function (Blueprint $table) {
            $table->dropIndex('idx_ps_loc_status_cat');
            $table->dropIndex('idx_ps_loc_entry_time');
            $table->dropIndex('idx_ps_loc_status_exit');
            $table->dropIndex('idx_ps_loc_pay_entry');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('idx_pay_loc_status_paid');
            $table->dropIndex('idx_pay_loc_status_method_paid');
        });

        Schema::table('anpr_scans', function (Blueprint $table) {
            $table->dropIndex('idx_anpr_loc_created_ver');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('idx_audit_biz_created');
            $table->dropIndex('idx_audit_loc_created');
        });
    }
};
