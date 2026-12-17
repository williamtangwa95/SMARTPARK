<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('parking_businesses')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('parking_locations')->cascadeOnDelete();
            $table->foreignId('parking_session_id')->constrained('parking_sessions')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method', 32); // cash, mobile_money
            $table->string('status', 32)->default('pending'); // pending, completed, failed, reversed
            $table->string('reference', 80)->nullable()->index();
            $table->foreignId('collected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->string('reversal_reason')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'location_id', 'status']);
            $table->index(['business_id', 'paid_at']);
        });

        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('parking_businesses')->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->foreignId('parking_session_id')->constrained('parking_sessions')->restrictOnDelete();
            $table->string('provider', 32)->default('snippe');
            $table->string('external_reference', 120)->unique();
            $table->string('idempotency_key', 120)->unique();
            $table->string('phone_number', 32)->nullable();
            $table->decimal('amount', 12, 2);
            $table->string('status', 32)->default('pending'); // pending, verified, failed, expired
            $table->json('request_payload')->nullable();
            $table->json('callback_payload')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['provider', 'status']);
        });

        Schema::create('parking_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('parking_businesses')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('parking_locations')->cascadeOnDelete();
            $table->foreignId('parking_session_id')->constrained('parking_sessions')->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->string('receipt_number', 40)->unique();
            $table->string('receipt_type', 20)->default('payment'); // entry, payment
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at');
            $table->json('snapshot_json')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parking_receipts');
        Schema::dropIfExists('payment_transactions');
        Schema::dropIfExists('payments');
    }
};
