<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParkingCapacity extends Model
{
    use HasFactory;

    protected $table = 'parking_capacity';

    protected $fillable = [
        'business_id',
        'location_id',
        'vehicle_category_id',
        'total_spaces',
    ];

    protected function casts(): array
    {
        return [
            'total_spaces' => 'integer',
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

    public function category(): BelongsTo
    {
        return $this->belongsTo(VehicleCategory::class, 'vehicle_category_id');
    }
}
