<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CameraVehicleCount extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'location_id',
        'parking_camera_id',
        'detected_total',
        'breakdown_json',
        'system_active_count',
        'location_camera_total',
        'variance',
        'snapshot_path',
        'processing_time_ms',
        'triggered_by',
        'captured_at',
    ];

    protected function casts(): array
    {
        return [
            'detected_total' => 'integer',
            'breakdown_json' => 'array',
            'system_active_count' => 'integer',
            'location_camera_total' => 'integer',
            'variance' => 'integer',
            'processing_time_ms' => 'float',
            'captured_at' => 'datetime',
        ];
    }

    public function camera(): BelongsTo
    {
        return $this->belongsTo(ParkingCamera::class, 'parking_camera_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(ParkingLocation::class, 'location_id');
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }
}
