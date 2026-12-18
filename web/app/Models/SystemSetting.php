<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SystemSetting extends Model
{
    protected $fillable = [
        'business_id',
        'group',
        'key',
        'value',
    ];

    public static function getValue(string $key, ?string $default = null): ?string
    {
        try {
            if (! Schema::hasTable('system_settings')) {
                return $default;
            }

            return Cache::remember("sys_setting:{$key}", 300, function () use ($key, $default) {
                $val = static::query()
                    ->whereNull('business_id')
                    ->where('key', $key)
                    ->value('value');

                return $val !== null ? (string) $val : $default;
            });
        } catch (\Throwable) {
            return $default;
        }
    }

    public static function setValue(string $key, string $value, string $group = 'ui'): void
    {
        $existing = static::query()
            ->whereNull('business_id')
            ->where('key', $key)
            ->first();

        if ($existing) {
            $existing->update(['group' => $group, 'value' => $value]);
        } else {
            static::create([
                'business_id' => null,
                'group' => $group,
                'key' => $key,
                'value' => $value,
            ]);
        }

        Cache::forget("sys_setting:{$key}");
    }
}
