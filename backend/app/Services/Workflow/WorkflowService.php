<?php

namespace App\Services\Workflow;

use App\Contracts\WorkflowHandler;
use App\Events\WorkflowTransitioned;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\ConflictException;
use App\Models\AnnualPlan;
use App\Models\Approval;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Models\WorkflowTransition;
use App\Services\Audit\ActivityLogger;
use App\Services\Planning\AnnualPlanWorkflow;
use App\Services\Purchasing\PurchaseRequestWorkflow;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Yagona status o‘zgartirish markazi: o‘tish jadvali, ruxsat, majburiy izoh,
 * qatorni bloklash (lockForUpdate), approvals, audit log va hodisa.
 */
class WorkflowService
{
    /** @var array<class-string<Model>, class-string<WorkflowHandler>> */
    private array $handlers = [
        AnnualPlan::class => AnnualPlanWorkflow::class,
        PurchaseRequest::class => PurchaseRequestWorkflow::class,
    ];

    private const DECISIONS = ['approve' => 'approved', 'return' => 'returned', 'reject' => 'rejected'];

    public function __construct(private readonly ActivityLogger $logger) {}

    /** @param class-string<Model> $model */
    public function register(string $model, string $handler): void
    {
        $this->handlers[$model] = $handler;
    }

    public function handler(Model $subject): WorkflowHandler
    {
        $class = $this->handlers[$subject::class] ?? throw new InvalidArgumentException('Workflow handler topilmadi: '.$subject::class);

        return app($class);
    }

    /** @return Collection<int, WorkflowTransition> */
    public function transitionsFrom(string $entity, string $status): Collection
    {
        return WorkflowTransition::query()
            ->where('entity', $entity)
            ->where('from_status', $status)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /** Foydalanuvchi joriy holatda bajara oladigan amallar (UI tugmalari uchun). */
    public function availableActions(Model $subject, User $user): array
    {
        $handler = $this->handler($subject);

        return $this->transitionsFrom($handler->entity(), $handler->currentStatus($subject))
            ->filter(fn (WorkflowTransition $t) => $this->permitted($user, $subject, $t, $handler))
            ->map(fn (WorkflowTransition $t) => [
                'action' => $t->action,
                'label' => $t->label,
                'to_status' => $t->to_status,
                'requires_comment' => $t->requires_comment,
                'variant' => match ($t->action) {
                    'approve', 'complete', 'accept' => 'success',
                    'return' => 'warning',
                    'reject', 'cancel' => 'danger',
                    default => 'primary',
                },
            ])
            ->values()
            ->all();
    }

    public function canPerform(Model $subject, User $user, string $action): bool
    {
        return collect($this->availableActions($subject, $user))->contains('action', $action);
    }

    /**
     * @param  array{comment?: ?string, expected_status?: ?string}  $input
     *
     * @throws ConflictException 409 — obyekt holati klient ko‘rgan holatdan farq qiladi
     * @throws BusinessRuleException 422 — joriy holatda bunday o‘tish yo‘q yoki qoida buzilgan
     * @throws AuthorizationException 403
     */
    public function transition(Model $subject, string $action, User $user, array $input = []): Model
    {
        $handler = $this->handler($subject);

        return DB::transaction(function () use ($subject, $action, $user, $input, $handler) {
            /** @var Model $locked */
            $locked = $subject->newQuery()->whereKey($subject->getKey())->lockForUpdate()->firstOrFail();
            $from = $handler->currentStatus($locked);

            $expected = $input['expected_status'] ?? null;
            if ($expected !== null && $expected !== '' && $expected !== $from) {
                throw new ConflictException(__('Hujjat holati boshqa foydalanuvchi tomonidan o‘zgartirilgan. Sahifani yangilab, qayta urinib ko‘ring.'));
            }

            $transition = $this->perform($locked, $handler, $action, $user, $input, false);

            // Avtomatik davom etuvchi tizim amallari (cheksiz siklga qarshi chegara bilan)
            for ($i = 0; $i < 3 && ($next = $handler->followUp($locked, $transition)); $i++) {
                $transition = $this->perform($locked, $handler, $next, $user, [], true);
            }

            return $locked;
        });
    }

    /**
     * Boshqa modul tomonidan bajariladigan tizim o‘tishi (masalan, SSC topshirig‘i qabul qilinganda so‘rov holati).
     * Ruxsat chaqiruvchi xizmatda tekshirilgan bo‘lishi shart.
     */
    public function systemTransition(Model $subject, string $action, User $user, array $input = []): Model
    {
        $handler = $this->handler($subject);

        return DB::transaction(function () use ($subject, $action, $user, $input, $handler) {
            /** @var Model $locked */
            $locked = $subject->newQuery()->whereKey($subject->getKey())->lockForUpdate()->firstOrFail();
            $this->perform($locked, $handler, $action, $user, $input, true);

            return $locked;
        });
    }

    private function perform(Model $locked, WorkflowHandler $handler, string $action, User $user, array $input, bool $system): WorkflowTransition
    {
        $from = $handler->currentStatus($locked);
        $transition = WorkflowTransition::query()
            ->where('entity', $handler->entity())
            ->where('from_status', $from)
            ->where('action', $action)
            ->where('is_active', true)
            ->first();

        if (! $transition) {
            throw new BusinessRuleException(__('Joriy holatda bu amalni bajarib bo‘lmaydi.'), [], 'invalid_transition', ['current_status' => $from, 'action' => $action]);
        }
        if (! $system && ! $this->permitted($user, $locked, $transition, $handler)) {
            throw new AuthorizationException(__('Bu amalni bajarish uchun ruxsatingiz yo‘q.'));
        }

        $comment = trim((string) ($input['comment'] ?? '')) ?: null;
        if (! $system && $transition->requires_comment && $comment === null) {
            throw ValidationException::withMessages(['comment' => __('Bu amal uchun izoh (sabab) kiritish majburiy.')]);
        }
        $input['comment'] = $comment;

        $handler->validate($locked, $transition, $user, $input);
        $handler->setStatus($locked, $transition->to_status);
        $handler->apply($locked, $transition, $user, $input);
        $locked->save();

        $stage = $handler->approvalStage($locked, $transition);
        if ($stage !== null && isset(self::DECISIONS[$action])) {
            Approval::create([
                'approvable_type' => $locked->getMorphClass(),
                'approvable_id' => $locked->getKey(),
                'stage' => $stage,
                'decision' => self::DECISIONS[$action],
                'user_id' => $user->id,
                'comment' => $comment,
            ]);
        }

        $this->logger->log($handler->entity().'.'.$action, $locked, [
            'context' => $handler->context($locked),
            'old_status' => $from,
            'new_status' => $transition->to_status,
            'comment' => $comment,
            'causer' => $user,
            'properties' => $system ? ['system' => true] : null,
        ]);

        DB::afterCommit(fn () => event(new WorkflowTransitioned($locked, $handler->entity(), $from, $transition, $user, $comment)));

        return $transition;
    }

    private function permitted(User $user, Model $subject, WorkflowTransition $transition, WorkflowHandler $handler): bool
    {
        if ($transition->permission && ! $user->can($transition->permission)) {
            return false;
        }

        return $handler->authorize($user, $subject, $transition);
    }
}
