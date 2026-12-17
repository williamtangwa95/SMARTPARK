<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ParkingLocation extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'name',
        'code',
        'address',
        'description',
        'contact_phone',
        'contact_email',
        'operating_status',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(ParkingBusiness::class, 'business_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'location_user', 'location_id', 'user_id')
            ->withPivot('assigned_by')
            ->withTimestamps();
    }

    public function rates(): HasMany
    {
        return $this->hasMany(ParkingRate::class, 'location_id');
    }

    public function capacities(): HasMany
    {
        return $this->hasMany(ParkingCapacity::class, 'location_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ParkingSession::class, 'location_id');
    }

    public function anprScans(): HasMany
    {
        return $this->hasMany(AnprScan::class, 'location_id');
    }

    public function cameras(): HasMany
    {
        return $this->hasMany(ParkingCamera::class, 'location_id');
    }

    public function monitoringCameras(): HasMany
    {
        return $this->hasMany(ParkingCamera::class, 'location_id')
            ->where('camera_role', ParkingCamera::ROLE_MONITORING);
    }
}
