<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParkingReceipt extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'location_id',
        'parking_session_id',
        'payment_id',
        'receipt_number',
        'receipt_type',
        'issued_by',
        'issued_at',
        'snapshot_json',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'snapshot_json' => 'array',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(ParkingBusiness::class, 'business_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(ParkingLocation::class, 'location_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ParkingSession::class, 'parking_session_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
