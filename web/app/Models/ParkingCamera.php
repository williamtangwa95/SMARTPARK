<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ParkingCamera extends Model
{
    use HasFactory;

    public const ROLE_MONITORING = 'monitoring';
    public const ROLE_ENTRY_GATE = 'entry_gate';
    public const ROLE_EXIT_GATE = 'exit_gate';

    public const STREAM_RTSP = 'rtsp';
    public const STREAM_HTTP_SNAPSHOT = 'http_snapshot';
    public const STREAM_MJPEG = 'mjpeg';
    public const STREAM_MANUAL_TEST = 'manual_test';

    public const STATUS_NEVER_CHECKED = 'never_checked';
    public const STATUS_ONLINE = 'online';
    public const STATUS_OFFLINE = 'offline';

    protected $fillable = [
        'business_id',
        'location_id',
        'name',
        'zone_name',
        'camera_role',
        'stream_type',
        'stream_url',
        'confidence_threshold',
        'is_active',
        'last_vehicle_count',
        'last_breakdown_json',
        'last_snapshot_path',
        'last_checked_at',
        'last_status',
        'last_error',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'confidence_threshold' => 'float',
            'last_vehicle_count' => 'integer',
            'last_breakdown_json' => 'array',
            'last_checked_at' => 'datetime',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function counts(): HasMany
    {
        return $this->hasMany(CameraVehicleCount::class, 'parking_camera_id');
    }

    public function roleLabel(): string
    {
        return match ($this->camera_role) {
            self::ROLE_ENTRY_GATE => 'Entry Gate ANPR',
            self::ROLE_EXIT_GATE => 'Exit Gate ANPR',
            default => 'Parking Monitoring',
        };
    }

    public function streamTypeLabel(): string
    {
        return match ($this->stream_type) {
            self::STREAM_RTSP => 'RTSP Stream',
            self::STREAM_HTTP_SNAPSHOT => 'HTTP Snapshot',
            self::STREAM_MJPEG => 'MJPEG Stream',
            self::STREAM_MANUAL_TEST => 'Manual / Photo Test',
            default => strtoupper((string) $this->stream_type),
        };
    }
}
