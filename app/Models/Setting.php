<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class Setting extends Model
{
    protected $fillable = ['key', 'value'];

    public static function get($key, $default = null)
    {
        try {
            $setting = self::where('key', $key)->first();
            return $setting ? $setting->value : $default;
        } catch (Throwable) {
            return $default;
        }
    }

    public static function getValue(string $key, $default = null)
    {
        return self::get($key, $default);
    }

    public static function setValue(string $key, mixed $value): void
    {
        self::updateOrCreate(['key' => $key], ['value' => $value === null ? '' : (string) $value]);
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        $val = self::get($key);
        if ($val === null || $val === '') {
            return $default;
        }

        return in_array(strtolower(trim((string) $val)), ['1', 'true', 'yes', 'on'], true);
    }

    public static function setSecret(string $key, ?string $value): void
    {
        if ($value === null || $value === '') {
            self::setValue($key, '');
            return;
        }

        self::setValue($key, Crypt::encryptString($value));
    }

    public static function getSecret(string $key, string $default = ''): string
    {
        $raw = (string) self::get($key, '');
        if ($raw === '') {
            return $default;
        }

        try {
            return Crypt::decryptString($raw);
        } catch (Throwable) {
            // Backwards-compatible fallback if value was saved unencrypted
            return $raw;
        }
    }
}
