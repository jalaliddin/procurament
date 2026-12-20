<?php

namespace App\Services\Procurement;

use App\Enums\AssignmentStatus;
use App\Enums\StageStatus;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\ConflictException;
use App\Models\Attachment;
use App\Models\Organization;
use App\Models\ProcurementAssignment;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Services\DocumentNumberService;
use App\Services\Notifications\ProcurementNotifications;
use App\Services\Purchasing\EdoLetterService;
use App\Services\SettingsService;
use App\Services\Workflow\WorkflowService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SSC xarid topshirig‘i: bo‘lim boshlig‘i EDO xati bilan so‘rovni SSCga yuborganda ochiladi (xat raqami va
 * sanasi — EDO xatiniki). Eski topshiriqlardagi tizim PDF xati (AssignmentLetterService) faqat yuklab olish
 * va qayta yaratish uchun qoladi.
 */
class AssignmentService
{
    public function __construct(
        private readonly DocumentNumberService $numbers,
        private readonly SettingsService $settings,
        private readonly AssignmentLetterService $letters,
        private readonly ActivityLogger $logger,
        private readonly StageService $stages,
        private readonly SscStaffService $staff,
        private readonly WorkflowService $workflow,
        private readonly ProcurementNotifications $notifications,
        private readonly EdoLetterService $edoLetters,
    ) {}

    /**
     * «SSCga yuborish» amalida (so‘rov qulflangan tranzaksiya ichida) chaqiriladi. Topshiriq yo‘q bo‘lsa — yaratiladi;
     * SSC qaytargan (bekor qilingan) topshiriq bo‘lsa — o‘sha TX raqami bilan qayta ochiladi.
     *
     * @throws BusinessRuleException assignment_exists — faol topshiriq bor; ssc_not_configured — SSC topilmadi
     */
    public function openForRequest(PurchaseRequest $request, User $user, string $letterNumber, string $letterDate): ProcurementAssignment
    {
        $existing = ProcurementAssignment::query()->where('purchase_request_id', $request->id)->lockForUpdate()->first();
        if ($existing && $existing->status !== AssignmentStatus::Cancelled) {
            throw new BusinessRuleException(__('Bu so‘rov uchun SSC topshirig‘i allaqachon mavjud.'), [], 'assignment_exists');
        }

        $attributes = [
            'ssc_organization_id' => $this->sscOrganizationId(),
            'status' => AssignmentStatus::New,
            'letter_number' => $letterNumber,
            'letter_date' => $letterDate,
            'due_date' => $this->dueDate($request),
            'total_amount' => $request->purchase_amount,
        ];

        if ($existing) {
            $existing->update($attributes);
            // Eski tizim PDF xati joriy bo‘lib qolmasin: endi asos — yangi EDO xati
            Attachment::query()
                ->where('attachable_type', $existing->getMorphClass())->where('attachable_id', $existing->id)
                ->where('document_type', AssignmentLetterService::DOCUMENT_TYPE)->where('is_current', true)
                ->update(['is_current' => false]);
            $this->logger->log('procurement_assignment.reopened', $existing, [
                'context' => $request,
                'causer' => $user,
                'old_status' => AssignmentStatus::Cancelled->value,
                'new_status' => AssignmentStatus::New->value,
                'properties' => ['number' => $existing->number, 'letter_number' => $letterNumber, 'due_date' => $attributes['due_date']],
            ]);

            return $existing;
        }

        $number = $this->numbers->next('TX');
        $assignment = ProcurementAssignment::create($attributes + [
            'number' => $number,
            'purchase_request_id' => $request->id,
            'currency' => $request->currency,
        ]);

        $this->logger->log('procurement_assignment.created', $assignment, [
            'context' => $request,
            'causer' => $user,
            'new_status' => AssignmentStatus::New->value,
            'properties' => ['number' => $number, 'letter_number' => $letterNumber, 'due_date' => $attributes['due_date']],
        ]);

        return $assignment;
    }

    /** SSC topshiriqni qabul qiladi: mas’ul biriktiriladi, bosqichlar shablondan nusxalanadi (E1). */
    public function accept(ProcurementAssignment $assignment, int $responsibleId, ?string $comment, User $user): ProcurementAssignment
    {
        return DB::transaction(function () use ($assignment, $responsibleId, $comment, $user) {
            [$request, $assignment] = $this->lock($assignment);
            if ($assignment->status !== AssignmentStatus::New) {
                throw new ConflictException(__('Topshiriq allaqachon qabul qilingan yoki bekor qilingan. Sahifani yangilang.'));
            }
            $this->assertEligible($responsibleId, $assignment);

            $today = CarbonImmutable::now(config('app.display_timezone'))->startOfDay();
            $assignment->update([
                'status' => AssignmentStatus::Accepted,
                'responsible_id' => $responsibleId,
                'accepted_by' => $user->id,
                'accepted_at' => now(),
            ]);
            $count = $this->stages->createFromTemplates($assignment, $responsibleId, $today);
            // Tasdiq faqat EDO xati ilova qilingan bo‘lsa so‘raladi — jurnalga ham shunda yoziladi
            $letterVerified = $this->edoLetters->current($request)->isNotEmpty();

            $this->logger->log('procurement_assignment.accepted', $assignment, [
                'context' => $request,
                'causer' => $user,
                'old_status' => AssignmentStatus::New->value,
                'new_status' => AssignmentStatus::Accepted->value,
                'comment' => $this->clean($comment),
                'properties' => ['responsible' => User::query()->whereKey($responsibleId)->value('name'), 'stages' => $count] + ($letterVerified ? ['letter_verified' => true] : []),
            ]);
            $this->workflow->systemTransition($request, 'accept', $user, ['comment' => $this->clean($comment)]);
            $fresh = $assignment->refresh();
            DB::afterCommit(fn () => $this->notifications->responsibleAssigned($fresh, $user));

            return $fresh;
        });
    }

    /**
     * SSC EDO xati so‘rovga mos kelmasa, topshiriqni bo‘limga qaytaradi: topshiriq bekor qilinadi, so‘rov
     * «xaridlar bo‘limi kelishdi» holatiga qaytadi. Qayta yuborilganda o‘sha topshiriq qayta ochiladi.
     */
    public function returnToDepartment(ProcurementAssignment $assignment, string $comment, User $user): ProcurementAssignment
    {
        return DB::transaction(function () use ($assignment, $comment, $user) {
            [$request, $assignment] = $this->lock($assignment);
            if ($assignment->status !== AssignmentStatus::New) {
                throw new ConflictException(__('Topshiriq allaqachon qabul qilingan yoki bekor qilingan. Sahifani yangilang.'));
            }

            $assignment->update(['status' => AssignmentStatus::Cancelled]);
            $this->logger->log('procurement_assignment.returned', $assignment, [
                'context' => $request,
                'causer' => $user,
                'old_status' => AssignmentStatus::New->value,
                'new_status' => AssignmentStatus::Cancelled->value,
                'comment' => $comment,
                'properties' => ['number' => $assignment->number, 'letter_number' => $assignment->letter_number],
            ]);
            $this->workflow->systemTransition($request, 'return_from_ssc', $user, ['comment' => $comment]);

            return $assignment->refresh();
        });
    }

    public function changeResponsible(ProcurementAssignment $assignment, int $responsibleId, ?string $comment, User $user): ProcurementAssignment
    {
        return DB::transaction(function () use ($assignment, $responsibleId, $comment, $user) {
            [$request, $assignment] = $this->lock($assignment);
            $this->assertActive($assignment);
            if ($assignment->responsible_id === $responsibleId) {
                return $assignment;
            }
            $this->assertEligible($responsibleId, $assignment);

            $old = $assignment->responsible_id;
            $assignment->update(['responsible_id' => $responsibleId]);
            // Avvalgi mas’ulga biriktirilgan, hali yakunlanmagan bosqichlar yangi mas’ulga o‘tadi
            $assignment->stages()->whereIn('status', [StageStatus::Pending->value, StageStatus::InProgress->value])
                ->where(fn ($q) => $q->whereNull('responsible_id')->orWhere('responsible_id', $old))
                ->update(['responsible_id' => $responsibleId]);

            $names = User::query()->whereIn('id', array_filter([$old, $responsibleId]))->pluck('name', 'id');
            $this->logger->log('procurement_assignment.responsible_changed', $assignment, [
                'context' => $request,
                'causer' => $user,
                'comment' => $this->clean($comment),
                'properties' => ['from' => $old ? ($names[$old] ?? null) : null, 'to' => $names[$responsibleId] ?? null],
            ]);
            $fresh = $assignment->refresh();
            DB::afterCommit(fn () => $this->notifications->responsibleAssigned($fresh, $user));

            return $fresh;
        });
    }

    /** Barcha bosqichlar bajarilgan/o‘tkazilgan bo‘lsa xarid yakunlanadi (E2). */
    public function complete(ProcurementAssignment $assignment, ?string $comment, User $user): ProcurementAssignment
    {
        return DB::transaction(function () use ($assignment, $comment, $user) {
            [$request, $assignment] = $this->lock($assignment);
            $this->assertActive($assignment);

            $open = $assignment->stages()->whereNotIn('status', [StageStatus::Completed->value, StageStatus::Skipped->value])->pluck('name');
            if ($open->isNotEmpty()) {
                throw new BusinessRuleException(
                    __('Barcha bosqichlar bajarilgan yoki o‘tkazib yuborilgan bo‘lishi kerak. Yakunlanmagan: :list', ['list' => $open->implode(', ')]),
                    [],
                    'stages_not_finished',
                    ['stages' => $open->all()],
                );
            }

            if ($assignment->status === AssignmentStatus::Accepted) {
                $this->stages->start($assignment, $request, $user);
                $request->refresh();
            }
            $assignment->update(['status' => AssignmentStatus::Completed, 'completed_at' => now()]);
            $this->logger->log('procurement_assignment.completed', $assignment, [
                'context' => $request,
                'causer' => $user,
                'old_status' => AssignmentStatus::InProgress->value,
                'new_status' => AssignmentStatus::Completed->value,
                'comment' => $this->clean($comment),
            ]);
            $this->workflow->systemTransition($request, 'complete', $user, ['comment' => $this->clean($comment)]);

            return $assignment->refresh();
        });
    }

    public function regenerateLetter(ProcurementAssignment $assignment, User $user): void
    {
        DB::transaction(function () use ($assignment, $user) {
            [, $assignment] = $this->lock($assignment);
            if ($assignment->status === AssignmentStatus::Cancelled) {
                throw new BusinessRuleException(__('Bekor qilingan topshiriq xatini qayta yaratib bo‘lmaydi.'), [], 'assignment_cancelled');
            }
            if ($this->letters->current($assignment) === null) {
                throw new BusinessRuleException(__('Bu topshiriq EDO xati bilan yuborilgan — tizim xatini yaratib bo‘lmaydi.'), [], 'no_system_letter');
            }
            $this->letters->generate($assignment, $user);
        });
    }

    /**
     * Qulflash tartibi hamma joyda bir xil: avval so‘rov, keyin topshiriq (bekor qilish amali ham shunday).
     *
     * @return array{0: PurchaseRequest, 1: ProcurementAssignment}
     */
    private function lock(ProcurementAssignment $assignment): array
    {
        $request = PurchaseRequest::query()->withTrashed()->whereKey($assignment->purchase_request_id)->lockForUpdate()->firstOrFail();
        $locked = ProcurementAssignment::query()->whereKey($assignment->id)->lockForUpdate()->firstOrFail();

        return [$request, $locked];
    }

    private function assertActive(ProcurementAssignment $assignment): void
    {
        if (! in_array($assignment->status, [AssignmentStatus::Accepted, AssignmentStatus::InProgress], true)) {
            throw new BusinessRuleException(__('Topshiriq faol emas (holati: :status).', ['status' => $assignment->status->label()]), [], 'assignment_not_active');
        }
    }

    private function assertEligible(int $userId, ProcurementAssignment $assignment): void
    {
        if (! $this->staff->isEligible($userId, $assignment->ssc_organization_id)) {
            throw ValidationException::withMessages(['responsible_id' => __('Mas’ul shaxs shu SSC tashkilotining xarid mutaxassisi bo‘lishi kerak.')]);
        }
    }

    private function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }

    /** Standart muddat (sozlama, kun); so‘rovdagi «kerak bo‘lgan sana» undan oldin bo‘lsa — o‘sha sana. */
    private function dueDate(PurchaseRequest $request): string
    {
        $today = CarbonImmutable::now('Asia/Tashkent')->startOfDay();
        $due = $today->addDays((int) $this->settings->get('procurement.assignment_due_days', 30));
        if ($request->needed_by && $request->needed_by->toDateString() >= $today->toDateString() && $request->needed_by->toDateString() < $due->toDateString()) {
            return $request->needed_by->toDateString();
        }

        return $due->toDateString();
    }

    private function sscOrganizationId(): int
    {
        $configured = $this->settings->get('procurement.default_ssc_organization_id');
        $id = $configured
            ? Organization::query()->whereKey($configured)->where('type', 'ssc')->where('is_active', true)->value('id')
            : Organization::query()->where('type', 'ssc')->where('is_active', true)->orderBy('id')->value('id');

        if (! $id) {
            throw new BusinessRuleException(
                __('SSC tashkiloti topilmadi. Tizim sozlamalarida standart SSC tashkilotini belgilang.'),
                [],
                'ssc_not_configured',
            );
        }

        return (int) $id;
    }
}
