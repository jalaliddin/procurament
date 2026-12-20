<?php

namespace App\Services\Procurement;

use App\Enums\AssignmentStatus;
use App\Enums\StageStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\ProcurementAssignment;
use App\Models\ProcurementStage;
use App\Models\ProcurementStageLog;
use App\Models\ProcurementStageTemplate;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Services\Notifications\ProcurementNotifications;
use App\Services\Workflow\WorkflowService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SSC xarid bosqichlari: shablondan nusxalash (E1, E4), yangilash, tarix va kechikish (E3).
 * Birinchi bosqich harakatga kelganda topshiriq «jarayonda», so‘rov esa `in_procurement` bo‘ladi (E2).
 */
class StageService
{
    private const TRACKED = ['status', 'started_at', 'planned_end_date', 'actual_end_date', 'responsible_id', 'comment'];

    public function __construct(
        private readonly WorkflowService $workflow,
        private readonly SscStaffService $staff,
        private readonly ActivityLogger $logger,
        private readonly ProcurementNotifications $notifications,
    ) {}

    /** Faol shablonlardan bosqichlar; rejalashtirilgan sanalar ketma-ket hisoblanadi. */
    public function createFromTemplates(ProcurementAssignment $assignment, ?int $responsibleId, CarbonImmutable $start): int
    {
        $cursor = $start;
        $count = 0;
        foreach (ProcurementStageTemplate::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get() as $template) {
            $cursor = $cursor->addDays(max(0, $template->default_duration_days));
            ProcurementStage::create([
                'procurement_assignment_id' => $assignment->id,
                'template_id' => $template->id,
                'name' => $template->name,
                'sort_order' => ++$count,
                'status' => StageStatus::Pending,
                'planned_end_date' => $cursor->toDateString(),
                'responsible_id' => $responsibleId,
            ]);
        }

        return $count;
    }

    /**
     * @param  array{status: string, started_at?: ?string, planned_end_date?: ?string, actual_end_date?: ?string, responsible_id?: ?int, comment?: ?string}  $data
     */
    public function update(ProcurementStage $stage, array $data, User $user): ProcurementStage
    {
        return DB::transaction(function () use ($stage, $data, $user) {
            // Qulflash tartibi: so‘rov → topshiriq → bosqich (bekor qilish amali bilan bir xil)
            $assignment = ProcurementAssignment::query()->findOrFail($stage->procurement_assignment_id);
            $request = PurchaseRequest::query()->withTrashed()->whereKey($assignment->purchase_request_id)->lockForUpdate()->firstOrFail();
            $assignment = ProcurementAssignment::query()->whereKey($assignment->id)->lockForUpdate()->firstOrFail();
            /** @var ProcurementStage $stage */
            $stage = ProcurementStage::query()->whereKey($stage->id)->lockForUpdate()->firstOrFail();

            if (! in_array($assignment->status, [AssignmentStatus::Accepted, AssignmentStatus::InProgress], true)) {
                throw new BusinessRuleException(__('Topshiriq faol emas — bosqichlarni o‘zgartirib bo‘lmaydi.'), [], 'assignment_not_active');
            }

            $before = $this->snapshot($stage);
            $this->fill($stage, $data, $assignment);
            $after = $this->snapshot($stage);

            $changes = [];
            foreach (self::TRACKED as $field) {
                if ($before[$field] !== $after[$field]) {
                    $changes[$field] = [$before[$field], $after[$field]];
                }
            }
            if (! $changes) {
                return $stage;
            }
            $stage->save();

            $statusChanged = isset($changes['status']);
            $comment = isset($data['comment']) && trim((string) $data['comment']) !== '' ? trim((string) $data['comment']) : null;
            ProcurementStageLog::create([
                'procurement_stage_id' => $stage->id,
                'user_id' => $user->id,
                'action' => $statusChanged ? 'status_changed' : 'updated',
                'old_status' => $before['status'],
                'new_status' => $after['status'],
                'changes' => $changes,
                'comment' => $comment,
            ]);
            $this->logger->log($this->activityAction($statusChanged ? $stage->status : null), $stage, [
                'context' => $request,
                'causer' => $user,
                'old_status' => $statusChanged ? $before['status'] : null,
                'new_status' => $statusChanged ? $after['status'] : null,
                'comment' => $comment,
                'properties' => ['stage' => $stage->name, 'assignment' => $assignment->number, 'changes' => $changes],
            ]);

            if ($assignment->status === AssignmentStatus::Accepted && $stage->status !== StageStatus::Pending) {
                $this->start($assignment, $request, $user);
            }
            if ($statusChanged) {
                $oldLabel = StageStatus::from($before['status'])->label();
                DB::afterCommit(fn () => $this->notifications->stageChanged($stage, $assignment, $oldLabel, $user, $comment));
            }

            return $stage;
        });
    }

    /** Topshiriq jarayonga o‘tadi; so‘rov holati tizim amali bilan `in_procurement`. */
    public function start(ProcurementAssignment $assignment, PurchaseRequest $request, User $user): void
    {
        $assignment->update(['status' => AssignmentStatus::InProgress]);
        $this->logger->log('procurement_assignment.started', $assignment, [
            'context' => $request,
            'causer' => $user,
            'old_status' => AssignmentStatus::Accepted->value,
            'new_status' => AssignmentStatus::InProgress->value,
        ]);
        $this->workflow->systemTransition($request, 'start', $user);
    }

    private function fill(ProcurementStage $stage, array $data, ProcurementAssignment $assignment): void
    {
        $today = CarbonImmutable::now(config('app.display_timezone'))->toDateString();
        $status = StageStatus::from($data['status']);
        $old = $stage->status;
        $started = array_key_exists('started_at', $data) ? $data['started_at'] : $stage->started_at?->toDateString();
        $actual = array_key_exists('actual_end_date', $data) ? $data['actual_end_date'] : $stage->actual_end_date?->toDateString();

        switch ($status) {
            case StageStatus::Pending:
                $started = null;
                $actual = null;
                break;
            case StageStatus::InProgress:
                $started ??= $today;
                $actual = null;
                break;
            case StageStatus::Completed:
                $actual ??= $today;
                $started ??= min($actual, $today);
                break;
            case StageStatus::Skipped:
                $actual = null;
                if ($old !== StageStatus::Skipped && trim((string) ($data['comment'] ?? '')) === '') {
                    throw ValidationException::withMessages(['comment' => __('Bosqichni o‘tkazib yuborish sababini izohda yozing.')]);
                }
                break;
        }

        $errors = [];
        if ($started && $started > $today) {
            $errors['started_at'] = __('Boshlangan sana kelajakda bo‘lishi mumkin emas.');
        }
        if ($actual && $actual > $today) {
            $errors['actual_end_date'] = __('Haqiqiy tugash sanasi kelajakda bo‘lishi mumkin emas.');
        } elseif ($actual && $started && $actual < $started) {
            $errors['actual_end_date'] = __('Haqiqiy tugash sanasi boshlangan sanadan oldin bo‘lishi mumkin emas.');
        }

        if (array_key_exists('responsible_id', $data) && $data['responsible_id'] && (int) $data['responsible_id'] !== $stage->responsible_id
            && ! $this->staff->isEligible((int) $data['responsible_id'], $assignment->ssc_organization_id)) {
            $errors['responsible_id'] = __('Mas’ul shaxs shu SSC tashkilotining xarid mutaxassisi bo‘lishi kerak.');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $stage->status = $status;
        $stage->started_at = $started;
        $stage->actual_end_date = $actual;
        if (array_key_exists('planned_end_date', $data)) {
            $stage->planned_end_date = $data['planned_end_date'];
        }
        if (array_key_exists('responsible_id', $data)) {
            $stage->responsible_id = $data['responsible_id'] ? (int) $data['responsible_id'] : null;
        }
        if (array_key_exists('comment', $data)) {
            $stage->comment = trim((string) $data['comment']) !== '' ? trim((string) $data['comment']) : null;
        }
    }

    /** @return array<string, mixed> */
    private function snapshot(ProcurementStage $stage): array
    {
        return [
            'status' => $stage->status->value,
            'started_at' => $stage->started_at?->toDateString(),
            'planned_end_date' => $stage->planned_end_date?->toDateString(),
            'actual_end_date' => $stage->actual_end_date?->toDateString(),
            'responsible_id' => $stage->responsible_id,
            'comment' => $stage->comment,
        ];
    }

    private function activityAction(?StageStatus $newStatus): string
    {
        return match ($newStatus) {
            null => 'procurement_stage.updated',
            StageStatus::InProgress => 'procurement_stage.started',
            StageStatus::Completed => 'procurement_stage.completed',
            StageStatus::Skipped => 'procurement_stage.skipped',
            StageStatus::Pending => 'procurement_stage.reset',
        };
    }
}
