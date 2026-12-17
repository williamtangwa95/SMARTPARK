<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VehicleCategory extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'name',
        'slug',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(ParkingBusiness::class, 'business_id');
    }

    public function rates(): HasMany
    {
        return $this->hasMany(ParkingRate::class, 'vehicle_category_id');
    }

    public function capacities(): HasMany
    {
        return $this->hasMany(ParkingCapacity::class, 'vehicle_category_id');
    }
}
