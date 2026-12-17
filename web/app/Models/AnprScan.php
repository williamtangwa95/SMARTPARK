<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnprScan extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_id',
        'business_id',
        'location_id',
        'parking_session_id',
        'gate_type',
        'raw_ocr_text',
        'normalized_plate',
        'confidence',
        'candidates_json',
        'snapshot_path',
        'recognized_at',
        'verification_status',
        'verified_by',
        'corrected_plate',
    ];

    protected function casts(): array
    {
        return [
            'confidence' => 'decimal:2',
            'candidates_json' => 'array',
            'recognized_at' => 'datetime',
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

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
