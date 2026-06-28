<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    protected $fillable = [
        'setting_key',
        'setting_value',
        'setting_group',
        'description',
    ];

    public static function value(string $key, mixed $default = null): mixed
    {
        return optional(static::where('setting_key', $key)->first())->setting_value ?? $default;
    }
}
