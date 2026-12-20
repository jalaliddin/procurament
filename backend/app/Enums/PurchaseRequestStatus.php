<?php

namespace App\Enums;

/**
 * Status kodlari. Nomi va rangi `request_statuses` jadvalida sozlanadi (seed: defaults()).
 */
enum PurchaseRequestStatus: string
{
    case Draft = 'draft';
    case SubmittedToHead = 'submitted_to_head';
    case ProcurementReview = 'procurement_review';
    case ProcurementAgreed = 'procurement_agreed';
    case Returned = 'returned';
    case Rejected = 'rejected';
    /** Faqat tarix uchun: rahbar bosqichi olib tashlangan, yangi so‘rovlar bu holatga o‘tmaydi. */
    case ManagementReview = 'management_review';
    /** Faqat tarix uchun: rahbar bosqichi olib tashlangan, yangi so‘rovlar bu holatga o‘tmaydi. */
    case ManagementApproved = 'management_approved';
    case SentToSsc = 'sent_to_ssc';
    case AcceptedBySsc = 'accepted_by_ssc';
    case InProcurement = 'in_procurement';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /** @return array<string, array{name: string, color: string, sort: int, final: bool}> */
    public static function defaults(): array
    {
        return [
            'draft' => ['name' => 'Qoralama', 'color' => 'gray', 'sort' => 1, 'final' => false],
            'submitted_to_head' => ['name' => 'Bo‘lim boshlig‘iga yuborilgan', 'color' => 'blue', 'sort' => 2, 'final' => false],
            'procurement_review' => ['name' => 'Xaridlar bo‘limi ko‘rib chiqishida', 'color' => 'indigo', 'sort' => 3, 'final' => false],
            'procurement_agreed' => ['name' => 'Xaridlar kelishgan — EDO xati kutilmoqda', 'color' => 'cyan', 'sort' => 4, 'final' => false],
            'returned' => ['name' => 'Qayta ishlash uchun qaytarilgan', 'color' => 'orange', 'sort' => 5, 'final' => false],
            'rejected' => ['name' => 'Rad etilgan', 'color' => 'red', 'sort' => 6, 'final' => true],
            'management_review' => ['name' => 'Rahbar tasdig‘ida', 'color' => 'violet', 'sort' => 7, 'final' => false],
            'management_approved' => ['name' => 'Rahbar tasdiqlagan', 'color' => 'teal', 'sort' => 8, 'final' => false],
            'sent_to_ssc' => ['name' => 'SSCga yuborilgan', 'color' => 'grape', 'sort' => 9, 'final' => false],
            'accepted_by_ssc' => ['name' => 'SSC qabul qilgan', 'color' => 'lime', 'sort' => 10, 'final' => false],
            'in_procurement' => ['name' => 'Xarid jarayonida', 'color' => 'yellow', 'sort' => 11, 'final' => false],
            'completed' => ['name' => 'Yakunlangan', 'color' => 'green', 'sort' => 12, 'final' => true],
            'cancelled' => ['name' => 'Bekor qilingan', 'color' => 'dark', 'sort' => 13, 'final' => true],
        ];
    }

    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Returned], true);
    }

    /** Limit hisobida «ishlatilgan» deb hisoblanmaydigan statuslar. */
    public static function nonConsuming(): array
    {
        return [self::Draft->value, self::Returned->value, self::Rejected->value, self::Cancelled->value];
    }

    public static function finals(): array
    {
        return [self::Rejected->value, self::Completed->value, self::Cancelled->value];
    }
}
