<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasRoles;

    protected $fillable = [
        'business_id',
        'name',
        'email',
        'phone',
        'password',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(ParkingBusiness::class, 'business_id');
    }

    public function assignedLocations(): BelongsToMany
    {
        return $this->belongsToMany(ParkingLocation::class, 'location_user', 'user_id', 'location_id')
            ->withPivot('assigned_by')
            ->withTimestamps();
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('Super Admin');
    }

    public function isBusinessOwner(): bool
    {
        return $this->hasRole('Business Owner');
    }

    public function isLocationManager(): bool
    {
        return $this->hasRole('Location Manager');
    }

    public function isAttendant(): bool
    {
        return $this->hasRole('Parking Attendant');
    }

    /**
     * Server-side authoritative list of location IDs this user may access.
     */
    public function accessibleLocationIds(): Collection
    {
        if ($this->isSuperAdmin()) {
            return ParkingLocation::query()->pluck('id');
        }

        if ($this->isBusinessOwner() && $this->business_id) {
            return ParkingLocation::query()
                ->where('business_id', $this->business_id)
                ->pluck('id');
        }

        return $this->assignedLocations()
            ->where('parking_locations.business_id', $this->business_id)
            ->pluck('parking_locations.id');
    }

    public function canAccessLocation(int $locationId): bool
    {
        return $this->accessibleLocationIds()->contains($locationId);
    }

    public function canAccessBusiness(?int $businessId): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return $businessId !== null && (int) $this->business_id === (int) $businessId;
    }
}
