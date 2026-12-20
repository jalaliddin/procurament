<?php

use App\Models\Permission;
use App\Models\ProcurementAssignment;
use App\Models\PurchaseRequest;
use App\Models\RequestStatus;
use App\Models\Role;
use App\Models\WorkflowTransition;
use App\Services\Audit\ActivityLogger;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Rahbar bosqichi olib tashlanadi: xaridlar bo‘limi kelishgach, bo‘lim boshlig‘i EDO xati bilan so‘rovni SSCga
 * o‘zi yuboradi. Mavjud o‘rnatishlarda SystemSeeder firstOrCreate ishlatgani uchun ruxsat, o‘tishlar va status
 * nomi shu yerda ham yangilanadi. Tarix (approvals, activity_logs, eski topshiriq xatlari, management_* status
 * kodlari) o‘chirilmaydi. Qayta ishga tushirish xavfsiz.
 */
return new class extends Migration
{
    private const ENTITY = 'purchase_request';

    private const PERMISSION = 'purchase_requests.send_to_ssc';

    private const LEGACY_STATUSES = ['management_review', 'management_approved'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::transaction(function () {
            $this->replacePermission();
            $this->replaceTransitions();
            $this->renameAgreedStatus();
            $this->updateManagementRoleDescription();
            $this->moveWaitingRequests();
            DB::table('notification_preferences')->where('event', 'request.awaiting_management')->delete();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** So‘rov holatlari ko‘chirilgan va rahbar ruxsati o‘chirilgan — ma’lumotni orqaga qaytarib bo‘lmaydi. */
    public function down(): void {}

    private function replacePermission(): void
    {
        $permission = Permission::query()->firstOrCreate(
            ['name' => self::PERMISSION, 'guard_name' => 'web'],
            ['label' => 'So‘rovni EDO xati bilan SSCga yuborish', 'group' => 'purchase_requests'],
        );
        Role::query()->where('guard_name', 'web')->whereIn('name', ['department_head', 'super_admin'])->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permission));

        // Rol va foydalanuvchi bog‘lanishlari FK (cascade) orqali o‘chadi
        Permission::query()->where('name', 'purchase_requests.approve_management')->delete();
    }

    private function replaceTransitions(): void
    {
        $transitions = fn () => WorkflowTransition::query()->where('entity', self::ENTITY);
        // Yangi o‘rnatishda o‘tishlarni SystemSeeder yaratadi
        if (! $transitions()->exists()) {
            return;
        }

        $sendOrder = $transitions()->where('action', 'send_to_management')->value('sort_order');
        $acceptOrder = $transitions()->where('from_status', 'sent_to_ssc')->where('action', 'accept')->value('sort_order');
        $transitions()->where(fn ($q) => $q->where('action', 'send_to_management')->orWhereIn('from_status', self::LEGACY_STATUSES))->delete();

        foreach ([
            ['procurement_agreed', 'send_to_ssc', 'sent_to_ssc', self::PERMISSION, false, 'EDO xati bilan SSCga yuborish', $sendOrder],
            ['sent_to_ssc', 'return_from_ssc', 'procurement_agreed', 'procurement.accept', true, 'SSC qaytardi', $acceptOrder],
        ] as [$from, $action, $to, $permission, $comment, $label, $sortOrder]) {
            WorkflowTransition::query()->firstOrCreate(
                ['entity' => self::ENTITY, 'from_status' => $from, 'action' => $action],
                ['to_status' => $to, 'permission' => $permission, 'requires_comment' => $comment, 'label' => $label, 'sort_order' => $sortOrder ?? 0, 'is_active' => true],
            );
        }
    }

    /** Administrator o‘zgartirgan nom saqlanadi — faqat eski standart nom yangilanadi. */
    private function renameAgreedStatus(): void
    {
        RequestStatus::query()->whereKey('procurement_agreed')->where('name', 'Xaridlar bo‘limi kelishgan')->first()
            ?->update(['name' => 'Xaridlar kelishgan — EDO xati kutilmoqda']);
    }

    /** Rol tavsifi faqat eski standart matn bo‘lsa yangilanadi (SystemSeeder rolni qayta yozmaydi). */
    private function updateManagementRoleDescription(): void
    {
        Role::query()->where('guard_name', 'web')->where('name', 'management')
            ->where('description', 'Monitoring va rahbar tasdig‘i')
            ->update(['description' => 'Monitoring va hisobotlar']);
    }

    /** Rahbar tasdig‘ini kutayotgan so‘rovlar EDO xati bosqichiga qaytadi (timeline’da tizim yozuvi bilan). */
    private function moveWaitingRequests(): void
    {
        $logger = app(ActivityLogger::class);
        $requests = PurchaseRequest::withTrashed()->whereIn('status', self::LEGACY_STATUSES)->orderBy('id')->lockForUpdate()->get();

        foreach ($requests as $request) {
            $old = $request->status->value;
            $new = $old === 'management_approved' && ProcurementAssignment::query()->where('purchase_request_id', $request->id)->exists()
                ? 'sent_to_ssc'
                : 'procurement_agreed';
            $request->forceFill(['status' => $new])->save();

            $logger->log('purchase_request.management_step_removed', $request, [
                'context' => $request,
                'causer' => null,
                'old_status' => $old,
                'new_status' => $new,
                'properties' => ['system' => true],
            ]);
        }
    }
};
