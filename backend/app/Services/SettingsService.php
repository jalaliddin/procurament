<?php

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;

/**
 * Kalit-qiymat tizim sozlamalari (korxona rekvizitlari, rahbar, Telegram va h.k.).
 */
class SettingsService
{
    public const CACHE_KEY = 'system_settings.all';

    /** Ruxsat etilgan kalitlar, guruh va standart qiymatlar. */
    public static function definitions(): array
    {
        return [
            'company.name' => ['group' => 'company', 'default' => 'Korxona nomi', 'label' => 'Korxona nomi', 'rules' => ['required', 'string', 'max:255']],
            'company.short_name' => ['group' => 'company', 'default' => '', 'label' => 'Qisqa nomi', 'rules' => ['nullable', 'string', 'max:100']],
            'company.address' => ['group' => 'company', 'default' => 'Toshkent sh.', 'label' => 'Manzil', 'rules' => ['nullable', 'string', 'max:255']],
            'company.tin' => ['group' => 'company', 'default' => '', 'label' => 'STIR', 'rules' => ['nullable', 'string', 'max:20']],
            'company.phone' => ['group' => 'company', 'default' => '', 'label' => 'Telefon', 'rules' => ['nullable', 'string', 'max:50']],
            'company.email' => ['group' => 'company', 'default' => '', 'label' => 'Email', 'rules' => ['nullable', 'email', 'max:100']],
            'company.bank_details' => ['group' => 'company', 'default' => '', 'label' => 'Bank rekvizitlari', 'rules' => ['nullable', 'string', 'max:500']],
            'director.name' => ['group' => 'company', 'default' => '', 'label' => 'Rahbar F.I.Sh.', 'rules' => ['nullable', 'string', 'max:255']],
            'director.position' => ['group' => 'company', 'default' => 'Boshqaruv raisi', 'label' => 'Rahbar lavozimi', 'rules' => ['nullable', 'string', 'max:255']],
            'procurement.default_ssc_organization_id' => ['group' => 'procurement', 'default' => null, 'label' => 'Standart SSC tashkiloti', 'rules' => ['nullable', 'integer', 'exists:organizations,id']],
            'procurement.assignment_due_days' => ['group' => 'procurement', 'default' => 30, 'label' => 'Topshiriqni bajarish muddati (kun)', 'rules' => ['required', 'integer', 'min:1', 'max:365']],
            'procurement.deadline_warning_days' => ['group' => 'procurement', 'default' => 2, 'label' => 'Muddat yaqinlashganda ogohlantirish (kun)', 'rules' => ['required', 'integer', 'min:0', 'max:30']],
            'telegram.enabled' => ['group' => 'notifications', 'default' => false, 'label' => 'Telegram bildirishnomalari yoqilgan', 'rules' => ['required', 'boolean']],
        ];
    }

    public function all(): array
    {
        $stored = Cache::rememberForever(self::CACHE_KEY, fn () => SystemSetting::query()->pluck('value', 'key')->all());
        $result = [];
        foreach (self::definitions() as $key => $def) {
            $result[$key] = array_key_exists($key, $stored) ? $stored[$key] : $def['default'];
        }

        return $result;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    public function set(array $values): void
    {
        $definitions = self::definitions();
        foreach ($values as $key => $value) {
            if (! isset($definitions[$key])) {
                continue;
            }
            SystemSetting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'group' => $definitions[$key]['group']]);
        }
        Cache::forget(self::CACHE_KEY);
    }

    public function telegramEnabled(): bool
    {
        return (bool) $this->get('telegram.enabled') && filled(config('procurement.telegram.token'));
    }
}
