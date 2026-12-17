<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ParkingBusiness extends Model
{
    use HasFactory;

    protected $fillable = [
        'owner_id',
        'name',
        'phone',
        'email',
        'address',
        'timezone',
        'currency',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function locations(): HasMany
    {
        return $this->hasMany(ParkingLocation::class, 'business_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'business_id');
    }

    public function vehicleCategories(): HasMany
    {
        return $this->hasMany(VehicleCategory::class, 'business_id');
    }

    public function vehicleBrands(): HasMany
    {
        return $this->hasMany(VehicleBrand::class, 'business_id');
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'business_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ParkingSession::class, 'business_id');
    }
}
