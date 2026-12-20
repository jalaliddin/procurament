<?php

namespace App\Support;

/**
 * Bildirishnoma hodisalari: foydalanuvchi har biri uchun kanallarni (tizim ichida / Telegram) sozlaydi.
 * Sarlavhalar bildirishnoma va Telegram xabarida ishlatiladi.
 */
final class NotificationEvents
{
    /** @var array<string, array{label: string, title: string}> */
    public const EVENTS = [
        'request.submitted' => ['label' => 'Yangi xarid so‘rovi tasdiqlashimni kutmoqda (bo‘lim boshlig‘i)', 'title' => 'Yangi xarid so‘rovi tasdiqlashingizni kutmoqda'],
        'request.awaiting_procurement' => ['label' => 'So‘rov xaridlar bo‘limi ko‘rib chiqishini kutmoqda', 'title' => 'Xarid so‘rovi xaridlar bo‘limi ko‘rib chiqishini kutmoqda'],
        'request.awaiting_edo_letter' => ['label' => 'So‘rov EDO xatini kutmoqda', 'title' => 'Xarid so‘rovi kelishildi — EDO xatini ilova qilib SSCga yuboring'],
        'request.returned' => ['label' => 'So‘rovim qayta ishlashga qaytarildi', 'title' => 'So‘rovingiz qayta ishlashga qaytarildi'],
        'request.rejected' => ['label' => 'So‘rovim rad etildi', 'title' => 'So‘rovingiz rad etildi'],
        'request.returned_by_ssc' => ['label' => 'SSC so‘rovni qaytardi', 'title' => 'SSC so‘rovni qaytardi'],
        'request.sent_to_ssc' => ['label' => 'So‘rov SSCga yuborildi', 'title' => 'So‘rovingiz SSCga yuborildi'],
        'request.cancelled' => ['label' => 'So‘rov bekor qilindi', 'title' => 'Xarid so‘rovi bekor qilindi'],
        'assignment.new' => ['label' => 'SSCga yangi xarid topshirig‘i keldi', 'title' => 'SSCga yangi xarid topshirig‘i keldi'],
        'assignment.accepted' => ['label' => 'SSC so‘rovim bo‘yicha topshiriqni qabul qildi', 'title' => 'SSC so‘rovingiz bo‘yicha topshiriqni qabul qildi'],
        'assignment.responsible' => ['label' => 'Menga xarid topshirig‘i biriktirildi', 'title' => 'Sizga xarid topshirig‘i biriktirildi'],
        'stage.changed' => ['label' => 'Xarid bosqichi o‘zgardi', 'title' => 'Xarid bosqichi o‘zgardi'],
        'deadline.approaching' => ['label' => 'Xarid muddati yaqinlashmoqda', 'title' => 'Xarid muddati yaqinlashmoqda'],
        'deadline.overdue' => ['label' => 'Xarid muddati o‘tib ketdi', 'title' => 'Xarid muddati o‘tib ketdi'],
        'request.completed' => ['label' => 'Xarid yakunlandi', 'title' => 'Xarid yakunlandi'],
        'plan.submitted' => ['label' => 'Yillik talabnoma tasdiqlashimni kutmoqda', 'title' => 'Yillik talabnoma tasdiqlashingizni kutmoqda'],
        'plan.approved' => ['label' => 'Yillik talabnoma tasdiqlandi', 'title' => 'Yillik talabnoma tasdiqlandi'],
        'plan.returned' => ['label' => 'Yillik talabnoma qayta ishlashga qaytarildi', 'title' => 'Yillik talabnoma qayta ishlashga qaytarildi'],
    ];

    public static function title(string $event): string
    {
        return self::EVENTS[$event]['title'] ?? $event;
    }

    public static function exists(string $event): bool
    {
        return isset(self::EVENTS[$event]);
    }
}
