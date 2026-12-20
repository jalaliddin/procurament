<?php

namespace App\Services\Purchasing;

use App\Enums\AssignmentStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\AnnualPlan;
use App\Models\ProcurementAssignment;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\User;
use App\Models\WorkflowTransition;
use App\Services\Access\DataScope;
use App\Services\Audit\ActivityLogger;
use App\Services\Procurement\AssignmentService;
use App\Services\Workflow\AbstractWorkflowHandler;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Xarid so‘rovi: bo‘lim boshlig‘i → xaridlar bo‘limi → bo‘lim boshlig‘i EDO xati bilan SSCga yuboradi → SSC.
 * Limit yuborishda (lockForUpdate bilan) tekshiriladi; «SSCga yuborish» amalida SSC topshirig‘i ochiladi
 * va EDO xati fayllari so‘rovga ilova qilinadi.
 */
class PurchaseRequestWorkflow extends AbstractWorkflowHandler
{
    /** SSC bosqichidagi amallar topshiriq sahifasidan tizim orqali bajariladi (Phase 6). */
    private const SYSTEM_ACTIONS = ['accept', 'start', 'complete', 'return_from_ssc'];

    private const STAGES = [
        'submitted_to_head' => 'department_head',
        'procurement_review' => 'procurement',
        'procurement_agreed' => 'procurement',
    ];

    public function __construct(
        private readonly DataScope $scope,
        private readonly PurchaseRequestService $requests,
        private readonly AssignmentService $assignments,
        private readonly EdoLetterService $edoLetters,
        private readonly ActivityLogger $logger,
    ) {}

    public function entity(): string
    {
        return 'purchase_request';
    }

    /** @param PurchaseRequest $subject */
    public function authorize(User $user, Model $subject, WorkflowTransition $transition): bool
    {
        if (in_array($transition->action, self::SYSTEM_ACTIONS, true)) {
            return false;
        }

        return match ($transition->from_status) {
            // Muallif yoki shu bo‘lim xodimi (yuborish, qoralamani bekor qilish)
            'draft', 'returned' => $subject->requester_id === $user->id
                || $this->scope->canAccessDepartment($user, $subject->organization_id, $subject->department_id),
            // Bo‘lim boshlig‘i — faqat o‘z bo‘limi
            'submitted_to_head' => $transition->action === 'cancel'
                ? $this->scope->canAccessOrganization($user, $subject->organization_id)
                : $this->scope->canAccessDepartment($user, $subject->organization_id, $subject->department_id),
            // EDO xati bilan SSCga yuborish — faqat o‘z bo‘limi; qolgan amallar (qaytarish, cancel_any) — tashkilot doirasida
            'procurement_agreed' => $transition->action === 'send_to_ssc'
                ? $this->scope->canAccessDepartment($user, $subject->organization_id, $subject->department_id)
                : $this->scope->canAccessOrganization($user, $subject->organization_id),
            // Xaridlar bo‘limi, cancel_any — tashkilot doirasida
            default => $this->scope->canAccessOrganization($user, $subject->organization_id),
        };
    }

    /** @param PurchaseRequest $subject */
    public function validate(Model $subject, WorkflowTransition $transition, User $user, array $input): void
    {
        if ($transition->action === 'send_to_ssc') {
            $this->validateEdoLetter($input);

            return;
        }
        if ($transition->action !== 'submit') {
            return;
        }

        if (! PurchaseRequestItem::query()->where('purchase_request_id', $subject->id)->exists()) {
            throw new BusinessRuleException(__('So‘rovda kamida bitta band bo‘lishi kerak.'), [], 'empty_request');
        }
        $plan = AnnualPlan::query()->findOrFail($subject->annual_plan_id);
        if (! $plan->isUsableForRequests()) {
            throw new BusinessRuleException(__('Yillik talabnoma yopilgan yoki tasdiqlanmagan — so‘rovni yuborib bo‘lmaydi.'), [], 'plan_not_usable');
        }

        // Talabnoma bandlari bloklanadi: parallel yuborilgan so‘rovlar limitni birgalikda oshira olmaydi
        $limits = $this->requests->limitsFor($subject, lock: true);
        if (! $limits['exceeds']) {
            return;
        }

        $exceeded = array_values(array_filter($limits['items'], fn ($row) => $row['exceeds']));
        if (! $user->can('purchase_requests.exceed_limit')) {
            throw new BusinessRuleException(
                __('So‘rov yillik talabnoma limitidan oshadi. Miqdor yoki narxni kamaytiring, yoki talabnomaga o‘zgartirish kiriting.'),
                [],
                'limit_exceeded',
                ['items' => $exceeded],
            );
        }
        if (trim((string) ($input['limit_override_reason'] ?? '')) === '') {
            throw ValidationException::withMessages([
                'limit_override_reason' => __('Limitdan oshgan so‘rovni yuborish uchun asoslash majburiy.'),
            ]);
        }
    }

    /** @param PurchaseRequest $subject */
    public function apply(Model $subject, WorkflowTransition $transition, User $user, array $input): void
    {
        switch ($transition->action) {
            case 'submit':
                $limits = $this->requests->limitsFor($subject);
                $items = PurchaseRequestItem::query()->where('purchase_request_id', $subject->id)->get();
                $this->requests->applyLimitFlags($subject, $items, $limits);
                $subject->limit_override_reason = $limits['exceeds'] ? trim((string) $input['limit_override_reason']) : null;
                $subject->submitted_at = now();
                break;

            case 'reject':
            case 'cancel':
                $this->requests->releaseAll($subject, $user, $input['comment'] ?? null);
                if ($transition->action === 'cancel') {
                    $subject->cancelled_at = now();
                    $this->cancelAssignment($subject, $user, $input['comment'] ?? null);
                }
                break;

            case 'send_to_ssc':
                $this->assignments->openForRequest($subject, $user, trim((string) $input['letter_number']), (string) $input['letter_date']);
                $this->edoLetters->store($subject, $input['edo_files'], $user);
                break;

            case 'complete':
                $subject->completed_at = now();
                break;
        }
    }

    public function approvalStage(Model $subject, WorkflowTransition $transition): ?string
    {
        return self::STAGES[$transition->from_status] ?? null;
    }

    /** SSCga faqat EDO xati (kamida bitta fayl), uning raqami va sanasi bilan yuboriladi. */
    private function validateEdoLetter(array $input): void
    {
        $files = $input['edo_files'] ?? null;
        $hasFiles = is_array($files) && $files !== [] && collect($files)->every(fn ($file) => $file instanceof UploadedFile);
        if (! $hasFiles || trim((string) ($input['letter_number'] ?? '')) === '' || trim((string) ($input['letter_date'] ?? '')) === '') {
            throw new BusinessRuleException(
                __('SSCga yuborish uchun EDO xati fayllarini ilova qiling, xat raqami va sanasini kiriting.'),
                [],
                'edo_letter_required',
            );
        }
    }

    private function cancelAssignment(PurchaseRequest $request, User $user, ?string $comment): void
    {
        $assignment = ProcurementAssignment::query()->where('purchase_request_id', $request->id)->lockForUpdate()->first();
        if (! $assignment || in_array($assignment->status, [AssignmentStatus::Completed, AssignmentStatus::Cancelled], true)) {
            return;
        }
        $old = $assignment->status->value;
        $assignment->update(['status' => AssignmentStatus::Cancelled]);
        $this->logger->log('procurement_assignment.cancelled', $assignment, [
            'context' => $request,
            'causer' => $user,
            'old_status' => $old,
            'new_status' => AssignmentStatus::Cancelled->value,
            'comment' => $comment,
        ]);
    }
}
