<?php

namespace App\Support;

use App\Models\HospitalSetting;
use Illuminate\Support\Facades\Schema;

class HospitalSettings
{
    public const DEFAULTS = [
        'booking.enabled' => '1',
        'booking.max_days_ahead' => '30',
        'booking.min_hours_notice' => '2',
        'booking.cancel_hours_before' => '4',
        'booking.reschedule_hours_before' => '4',
        'booking.max_reschedules' => '2',
        'booking.max_active_bookings' => '3',
        'reminders.enabled' => '1',
        'reminders.offsets' => '1440,720,120',
        'reminders.channels' => 'sms,email',
        'reminders.confirmations' => '1',
        'reminders.cancellations' => '1',
        'reminders.max_attempts' => '3',
        'reminders.retry_minutes' => '15',
        'reminders.country_code' => '92',
        'feedback.enabled' => '1',
        'feedback.window_days' => '30',
        'feedback.attention_threshold' => '2',
        'pharmacy.expiry_warning_days' => '90',
    ];

    private static $cache = null;

    public static function get(string $key, $default = null)
    {
        $all = self::all();

        if (array_key_exists($key, $all)) {
            return $all[$key];
        }

        return $default ?? (self::DEFAULTS[$key] ?? null);
    }

    public static function int(string $key): int
    {
        return (int) self::get($key);
    }

    public static function bool(string $key): bool
    {
        return in_array((string) self::get($key), ['1', 'true', 'yes', 'on'], true);
    }

    public static function list(string $key): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) self::get($key))), fn ($v) => $v !== ''));
    }

    public static function set(array $values, $userId = null): void
    {
        foreach ($values as $key => $value) {
            HospitalSetting::updateOrCreate(
                ['key' => $key],
                ['value' => is_array($value) ? implode(',', $value) : (string) $value, 'updated_by' => $userId]
            );
        }

        self::flush();
    }

    public static function all(): array
    {
        if (self::$cache === null) {
            $stored = Schema::hasTable('hospital_setting')
                ? HospitalSetting::query()->pluck('value', 'key')->all()
                : [];
            self::$cache = array_merge(self::DEFAULTS, $stored);
        }

        return self::$cache;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }
}
