<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class ParkingSession extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_PENDING_PAYMENT = 'pending_payment';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    public const PAYMENT_UNPAID = 'unpaid';
    public const PAYMENT_PENDING = 'pending';
    public const PAYMENT_PAID = 'paid';
    public const PAYMENT_WAIVED = 'waived';

    protected $fillable = [
        'business_id',
        'location_id',
        'vehicle_id',
        'vehicle_category_id',
        'ticket_number',
        'entry_time',
        'exit_time',
        'entry_hourly_rate',
        'billable_hours',
        'total_amount',
        'payment_status',
        'session_status',
        'entry_anpr_scan_id',
        'exit_anpr_scan_id',
        'registered_by',
        'checkout_by',
        'capacity_override_reason',
        'cancellation_reason',
        'exception_checkout_reason',
    ];

    protected function casts(): array
    {
        return [
            'entry_time' => 'datetime',
            'exit_time' => 'datetime',
            'entry_hourly_rate' => 'decimal:2',
            'billable_hours' => 'integer',
            'total_amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (ParkingSession $session) {
            if ($session->session_status === self::STATUS_COMPLETED) {
                throw new LogicException('Completed parking sessions cannot be deleted.');
            }
        });
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(ParkingBusiness::class, 'business_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(ParkingLocation::class, 'location_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(VehicleCategory::class, 'vehicle_category_id');
    }

    public function entryScan(): BelongsTo
    {
        return $this->belongsTo(AnprScan::class, 'entry_anpr_scan_id');
    }

    public function exitScan(): BelongsTo
    {
        return $this->belongsTo(AnprScan::class, 'exit_anpr_scan_id');
    }

    public function registeredByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function checkoutByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checkout_by');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(VehiclePhoto::class, 'parking_session_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'parking_session_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(ParkingReceipt::class, 'parking_session_id');
    }

    public function latestReceipt(): HasOne
    {
        return $this->hasOne(ParkingReceipt::class, 'parking_session_id')->latestOfMany();
    }
}
