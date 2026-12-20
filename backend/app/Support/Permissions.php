<?php

namespace App\Support;

/**
 * Permissionlar katalogi va standart rollar. Kodda faqat permission tekshiriladi;
 * rollar shu yerdan seed qilinadi va keyin UI orqali sozlanadi.
 */
final class Permissions
{
    /** @return array<string, array{label: string, group: string}> */
    public static function all(): array
    {
        $groups = [
            'dashboard' => [
                'dashboard.view' => 'Dashboardni ko‘rish',
            ],
            'organizations' => [
                'organizations.view' => 'Tashkilotlarni ko‘rish',
                'organizations.manage' => 'Tashkilotlarni boshqarish',
                'departments.view' => 'Bo‘limlarni ko‘rish',
                'departments.manage' => 'Bo‘limlarni boshqarish',
            ],
            'users' => [
                'users.view' => 'Foydalanuvchilarni ko‘rish',
                'users.manage' => 'Foydalanuvchilarni boshqarish',
                'roles.view' => 'Rollarni ko‘rish',
                'roles.manage' => 'Rollar va ruxsatlarni boshqarish',
            ],
            'catalog' => [
                'catalog.view' => 'Katalogni ko‘rish',
                'catalog.manage' => 'Katalog, kategoriya va birliklarni boshqarish',
            ],
            'annual_plans' => [
                'annual_plans.view' => 'Yillik talabnomalarni ko‘rish',
                'annual_plans.create' => 'Yillik talabnoma kiritish va tahrirlash',
                'annual_plans.approve' => 'Yillik talabnomani tasdiqlash (bo‘lim boshlig‘i)',
            ],
            'warehouse' => [
                'warehouses.view' => 'Omborlarni ko‘rish',
                'warehouses.manage' => 'Omborlarni boshqarish',
                'stock.view' => 'Qoldiq va harakatlarni ko‘rish',
                'stock.manage' => 'Kirim, chiqim, tuzatish va rezervdan berish',
                'stock.lookup' => 'So‘rov uchun ombordagi mavjud qoldiqni ko‘rish',
                'stock.reserve' => 'So‘rov uchun ombordan rezerv qilish',
            ],
            'purchase_requests' => [
                'purchase_requests.view' => 'Xarid so‘rovlarini ko‘rish',
                'purchase_requests.create' => 'Xarid so‘rovi yaratish',
                'purchase_requests.approve_department' => 'So‘rovni bo‘lim boshlig‘i sifatida tasdiqlash',
                'purchase_requests.review_procurement' => 'So‘rovni xaridlar bo‘limi sifatida kelishish',
                'purchase_requests.approve_management' => 'So‘rovni rahbariyat sifatida tasdiqlash',
                'purchase_requests.exceed_limit' => 'Talabnoma limitidan oshgan so‘rovni yuborish',
                'purchase_requests.cancel_any' => 'Istalgan so‘rovni bekor qilish',
            ],
            'procurement' => [
                'procurement.view' => 'SSC xarid topshiriqlarini ko‘rish',
                'procurement.accept' => 'Topshiriqni qabul qilish va mas’ul biriktirish',
                'procurement.manage' => 'Xarid bosqichlarini yuritish',
            ],
            'reports' => [
                'reports.view' => 'Hisobotlarni ko‘rish',
                'reports.export' => 'Hisobotlarni eksport qilish',
                'audit.view' => 'Audit jurnalini ko‘rish',
            ],
            'settings' => [
                'settings.manage' => 'Tizim sozlamalarini boshqarish',
            ],
            'scope' => [
                'scope.all' => 'Barcha tashkilotlar ma’lumotlarini ko‘rish',
                'scope.organization' => 'Tashkilotning barcha bo‘limlari ma’lumotlarini ko‘rish',
            ],
        ];

        $result = [];
        foreach ($groups as $group => $permissions) {
            foreach ($permissions as $name => $label) {
                $result[$name] = ['label' => $label, 'group' => $group];
            }
        }

        return $result;
    }

    public static function groupLabels(): array
    {
        return [
            'dashboard' => 'Dashboard',
            'organizations' => 'Tashkiliy tuzilma',
            'users' => 'Foydalanuvchilar',
            'catalog' => 'Katalog',
            'annual_plans' => 'Yillik talabnomalar',
            'warehouse' => 'Ombor',
            'purchase_requests' => 'Xarid so‘rovlari',
            'procurement' => 'SSC xarid jarayoni',
            'reports' => 'Hisobot va audit',
            'settings' => 'Sozlamalar',
            'scope' => 'Ko‘rish doirasi',
        ];
    }

    /** @return array<string, array{label: string, description: string, permissions: array<int, string>|string}> */
    public static function defaultRoles(): array
    {
        return [
            'super_admin' => [
                'label' => 'Super Admin',
                'description' => 'Tizim sozlamalari, tashkilotlar, foydalanuvchilar va ruxsatlar',
                'permissions' => '*',
            ],
            'management' => [
                'label' => 'Rahbariyat',
                'description' => 'Monitoring va rahbar tasdig‘i',
                'permissions' => [
                    'dashboard.view', 'organizations.view', 'departments.view', 'catalog.view', 'annual_plans.view',
                    'warehouses.view', 'stock.view', 'stock.lookup', 'purchase_requests.view',
                    'purchase_requests.approve_management', 'procurement.view', 'reports.view', 'reports.export',
                    'scope.organization',
                ],
            ],
            'procurement_officer' => [
                'label' => 'Xaridlar bo‘limi',
                'description' => 'Talabnoma va so‘rovlarni tekshirish, kelishish',
                'permissions' => [
                    'dashboard.view', 'organizations.view', 'departments.view', 'catalog.view', 'catalog.manage',
                    'annual_plans.view', 'warehouses.view', 'stock.view', 'stock.lookup', 'purchase_requests.view',
                    'purchase_requests.review_procurement', 'procurement.view', 'reports.view', 'reports.export',
                    'scope.organization',
                ],
            ],
            'department_head' => [
                'label' => 'Bo‘lim/xizmat boshlig‘i',
                'description' => 'Bo‘lim talabnomasi va so‘rovlarini boshqarish, tasdiqlash',
                'permissions' => [
                    'dashboard.view', 'catalog.view', 'annual_plans.view', 'annual_plans.create', 'annual_plans.approve',
                    'stock.lookup', 'stock.reserve', 'purchase_requests.view', 'purchase_requests.create',
                    'purchase_requests.approve_department', 'procurement.view', 'reports.view',
                ],
            ],
            'department_staff' => [
                'label' => 'Bo‘lim/xizmat mas’ul xodimi',
                'description' => 'Talabnoma va so‘rovlarni kiritish',
                'permissions' => [
                    'dashboard.view', 'catalog.view', 'annual_plans.view', 'annual_plans.create', 'stock.lookup',
                    'stock.reserve', 'purchase_requests.view', 'purchase_requests.create', 'procurement.view',
                ],
            ],
            'ssc_specialist' => [
                'label' => 'SSC xarid mutaxassisi',
                'description' => 'Xarid topshiriqlarini qabul qilish va bosqichlarni yuritish',
                'permissions' => [
                    'dashboard.view', 'catalog.view', 'warehouses.view', 'stock.view', 'stock.lookup',
                    'purchase_requests.view', 'procurement.view', 'procurement.accept', 'procurement.manage',
                    'reports.view', 'reports.export',
                ],
            ],
            'ssc_warehouse_manager' => [
                'label' => 'SSC ombor mudiri',
                'description' => 'Ombor qoldiqlari, kirim/chiqim va rezervdan berish',
                'permissions' => [
                    'dashboard.view', 'catalog.view', 'warehouses.view', 'warehouses.manage', 'stock.view',
                    'stock.manage', 'stock.lookup', 'reports.view', 'reports.export',
                ],
            ],
            'auditor' => [
                'label' => 'Kuzatuvchi / Auditor',
                'description' => 'Faqat o‘qish, hisobot va audit',
                'permissions' => [
                    'dashboard.view', 'organizations.view', 'departments.view', 'users.view', 'roles.view',
                    'catalog.view', 'annual_plans.view', 'warehouses.view', 'stock.view', 'purchase_requests.view',
                    'procurement.view', 'reports.view', 'reports.export', 'audit.view', 'scope.all',
                ],
            ],
        ];
    }
}
