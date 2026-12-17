<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicle extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'vehicle_category_id',
        'vehicle_brand_id',
        'plate_number_raw',
        'plate_number_normalized',
        'model',
        'color',
        'customer_name',
        'customer_phone',
    ];

    public static function normalizePlate(?string $plate): string
    {
        if (! $plate) {
            return '';
        }

        return preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($plate))) ?? '';
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(ParkingBusiness::class, 'business_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(VehicleCategory::class, 'vehicle_category_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(VehicleBrand::class, 'vehicle_brand_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ParkingSession::class, 'vehicle_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(VehiclePhoto::class, 'vehicle_id');
    }
}
