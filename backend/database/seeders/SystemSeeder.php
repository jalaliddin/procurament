<?php

namespace Database\Seeders;

use App\Enums\PurchaseRequestStatus;
use App\Models\Permission;
use App\Models\ProcurementStageTemplate;
use App\Models\RequestStatus;
use App\Models\Role;
use App\Models\WorkflowTransition;
use App\Support\Permissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Tizim uchun majburiy ma’lumotlar (production’da ham ishlatiladi, idempotent):
 * permissionlar, standart rollar, so‘rov statuslari, workflow o‘tishlari, xarid bosqichlari.
 */
class SystemSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Permissions::all() as $name => $meta) {
            Permission::query()->updateOrCreate(['name' => $name, 'guard_name' => 'web'], $meta);
        }

        foreach (Permissions::defaultRoles() as $name => $def) {
            $role = Role::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web'], [
                'label' => $def['label'], 'description' => $def['description'], 'is_system' => true,
            ]);
            // Mavjud rol permissionlari faqat yangi o‘rnatishda yoki super_admin uchun sinxronlanadi
            if ($role->wasRecentlyCreated || $name === 'super_admin') {
                $role->syncPermissions($def['permissions'] === '*' ? Permission::all() : $def['permissions']);
            }
        }

        foreach (PurchaseRequestStatus::defaults() as $code => $s) {
            RequestStatus::query()->firstOrCreate(['code' => $code], [
                'name' => $s['name'], 'color' => $s['color'], 'sort_order' => $s['sort'], 'is_final' => $s['final'],
            ]);
        }

        foreach ($this->transitions() as $i => [$entity, $from, $action, $to, $permission, $comment, $label]) {
            WorkflowTransition::query()->firstOrCreate(
                ['entity' => $entity, 'from_status' => $from, 'action' => $action],
                ['to_status' => $to, 'permission' => $permission, 'requires_comment' => $comment, 'label' => $label, 'sort_order' => $i, 'is_active' => true],
            );
        }

        if (! ProcurementStageTemplate::query()->exists()) {
            foreach ($this->stages() as $i => [$name, $days]) {
                ProcurementStageTemplate::create(['name' => $name, 'sort_order' => $i + 1, 'default_duration_days' => $days, 'is_active' => true]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** [entity, from, action, to, permission, requires_comment, label] */
    private function transitions(): array
    {
        $pr = 'purchase_request';
        $ap = 'annual_plan';
        $rows = [
            [$ap, 'draft', 'submit', 'submitted', 'annual_plans.create', false, 'Rahbarga yuborish'],
            [$ap, 'returned', 'submit', 'submitted', 'annual_plans.create', false, 'Qayta yuborish'],
            [$ap, 'revision', 'submit', 'submitted', 'annual_plans.create', false, 'Qayta tasdiqqa yuborish'],
            [$ap, 'submitted', 'approve', 'approved', 'annual_plans.approve', false, 'Tasdiqlash'],
            [$ap, 'submitted', 'return', 'returned', 'annual_plans.approve', true, 'Qayta ishlashga qaytarish'],
            [$ap, 'approved', 'reopen', 'revision', 'annual_plans.approve', true, 'O‘zgartirish uchun qayta ochish'],
            [$ap, 'approved', 'close', 'closed', 'annual_plans.approve', false, 'Talabnomani yopish'],

            [$pr, 'draft', 'submit', 'submitted_to_head', 'purchase_requests.create', false, 'Bo‘lim boshlig‘iga yuborish'],
            [$pr, 'returned', 'submit', 'submitted_to_head', 'purchase_requests.create', false, 'Qayta yuborish'],
            [$pr, 'draft', 'cancel', 'cancelled', 'purchase_requests.create', false, 'Bekor qilish'],
            [$pr, 'returned', 'cancel', 'cancelled', 'purchase_requests.create', false, 'Bekor qilish'],
            [$pr, 'submitted_to_head', 'approve', 'procurement_review', 'purchase_requests.approve_department', false, 'Tasdiqlash va xaridlar bo‘limiga yuborish'],
            [$pr, 'submitted_to_head', 'return', 'returned', 'purchase_requests.approve_department', true, 'Qayta ishlashga qaytarish'],
            [$pr, 'submitted_to_head', 'reject', 'rejected', 'purchase_requests.approve_department', true, 'Rad etish'],
            [$pr, 'procurement_review', 'approve', 'procurement_agreed', 'purchase_requests.review_procurement', false, 'Kelishish'],
            [$pr, 'procurement_review', 'return', 'returned', 'purchase_requests.review_procurement', true, 'Qayta ishlashga qaytarish'],
            [$pr, 'procurement_review', 'reject', 'rejected', 'purchase_requests.review_procurement', true, 'Rad etish'],
            [$pr, 'procurement_agreed', 'send_to_management', 'management_review', 'purchase_requests.review_procurement', false, 'Rahbariyatga yuborish'],
            [$pr, 'procurement_agreed', 'return', 'returned', 'purchase_requests.review_procurement', true, 'Qayta ishlashga qaytarish'],
            [$pr, 'management_review', 'approve', 'management_approved', 'purchase_requests.approve_management', false, 'Tasdiqlash'],
            [$pr, 'management_review', 'return', 'returned', 'purchase_requests.approve_management', true, 'Qayta ishlashga qaytarish'],
            [$pr, 'management_review', 'reject', 'rejected', 'purchase_requests.approve_management', true, 'Rad etish'],
            [$pr, 'management_approved', 'send_to_ssc', 'sent_to_ssc', null, false, 'SSCga yuborish (avtomatik)'],
            [$pr, 'sent_to_ssc', 'accept', 'accepted_by_ssc', 'procurement.accept', false, 'SSC qabul qildi'],
            [$pr, 'accepted_by_ssc', 'start', 'in_procurement', 'procurement.manage', false, 'Xarid jarayonini boshlash'],
            [$pr, 'in_procurement', 'complete', 'completed', 'procurement.manage', false, 'Xaridni yakunlash'],
        ];
        foreach (['submitted_to_head', 'procurement_review', 'procurement_agreed', 'management_review', 'management_approved', 'sent_to_ssc', 'accepted_by_ssc', 'in_procurement'] as $status) {
            $rows[] = [$pr, $status, 'cancel', 'cancelled', 'purchase_requests.cancel_any', true, 'Bekor qilish'];
        }

        return $rows;
    }

    private function stages(): array
    {
        return [
            ['Topshiriq SSCga kelib tushdi', 1],
            ['Mas’ul xarid mutaxassisi biriktirildi', 1],
            ['Xarid hujjatlari tayyorlanmoqda', 5],
            ['Xarid usuli / boshlash jarayoni belgilandi', 2],
            ['Takliflar yoki tijorat hujjatlari yig‘ilmoqda', 7],
            ['Takliflar ko‘rib chiqilmoqda', 3],
            ['Yetkazib beruvchi tanlandi', 2],
            ['Shartnoma rasmiylashtirilmoqda', 5],
            ['Shartnoma tuzildi', 1],
            ['Yetkazib berish kutilmoqda', 14],
            ['Tovar/xizmat qabul qilindi', 2],
            ['Xarid yakunlandi', 1],
        ];
    }
}
