<?php

namespace App\Services\Notifications;

use App\Events\WorkflowTransitioned;
use App\Models\AnnualPlan;
use App\Models\ProcurementAssignment;
use App\Models\ProcurementStage;
use App\Models\PurchaseRequest;
use App\Models\RequestStatus;
use App\Models\User;
use Illuminate\Support\Collection;

/** Biznes hodisalari → kimga va qanday matn bilan bildirishnoma (master prompt 5.10). */
class ProcurementNotifications
{
    public function __construct(
        private readonly Notifier $notifier,
        private readonly RecipientResolver $recipients,
    ) {}

    public function workflow(WorkflowTransitioned $e): void
    {
        match ($e->entity) {
            'purchase_request' => $this->request($e),
            'annual_plan' => $this->plan($e),
            default => null,
        };
    }

    private function request(WorkflowTransitioned $e): void
    {
        /** @var PurchaseRequest $pr */
        $pr = $e->subject;
        $to = $e->transition->to_status;
        $requester = $this->recipients->users([$pr->requester_id]);

        [$event, $users, $subject] = match ($to) {
            'submitted_to_head' => ['request.submitted', $this->recipients->withPermission('purchase_requests.approve_department', $pr->organization_id, $pr->department_id), $pr],
            'procurement_review' => ['request.awaiting_procurement', $this->recipients->withPermission('purchase_requests.review_procurement', $pr->organization_id), $pr],
            'procurement_agreed' => $e->transition->action === 'return_from_ssc'
                ? ['request.returned_by_ssc', $requester->merge($this->recipients->withPermission('purchase_requests.send_to_ssc', $pr->organization_id, $pr->department_id)), $pr]
                : ['request.awaiting_edo_letter', $this->recipients->withPermission('purchase_requests.send_to_ssc', $pr->organization_id, $pr->department_id), $pr],
            'returned' => ['request.returned', $requester, $pr],
            'rejected' => ['request.rejected', $requester, $pr],
            'accepted_by_ssc' => ['assignment.accepted', $requester, $pr],
            'completed' => ['request.completed', $requester
                ->merge($this->recipients->withPermission('purchase_requests.approve_department', $pr->organization_id, $pr->department_id))
                ->merge($this->recipients->withPermission('purchase_requests.review_procurement', $pr->organization_id)), $pr],
            'cancelled' => ['request.cancelled', $requester->merge($this->assignmentResponsible($pr)), $pr],
            'sent_to_ssc' => ['assignment.new', null, null],
            default => [null, null, null],
        };

        if ($event === 'assignment.new') {
            $this->notifier->send('request.sent_to_ssc', $requester, $this->requestPayload($pr, $e->comment), $e->actor, $pr);
            $assignment = ProcurementAssignment::query()->where('purchase_request_id', $pr->id)->first();
            if ($assignment) {
                $this->notifier->send('assignment.new', $this->recipients->withPermission('procurement.accept', $assignment->ssc_organization_id),
                    $this->assignmentPayload($assignment, $pr, $e->comment), $e->actor, $assignment);
            }

            return;
        }
        if ($event) {
            $this->notifier->send($event, $users, $this->requestPayload($pr, $e->comment), $e->actor, $subject);
        }
    }

    private function plan(WorkflowTransitioned $e): void
    {
        /** @var AnnualPlan $plan */
        $plan = $e->subject;
        $plan->loadMissing('department:id,name');
        $payload = [
            'number' => $plan->year.' yil',
            'subject_title' => $plan->title ?: ($plan->department?->name ?? ''),
            'status_label' => $plan->status->label(),
            'comment' => $e->comment,
            'link' => '/annual-plans/'.$plan->id,
            'entity' => 'annual_plan',
            'entity_id' => $plan->id,
        ];

        match ($e->transition->action) {
            'submit' => $this->notifier->send('plan.submitted', $this->recipients->withPermission('annual_plans.approve', $plan->organization_id, $plan->department_id), $payload, $e->actor, $plan),
            'approve' => $this->notifier->send('plan.approved', $this->recipients->users([$plan->created_by]), $payload, $e->actor, $plan),
            'return' => $this->notifier->send('plan.returned', $this->recipients->users([$plan->created_by]), $payload, $e->actor, $plan),
            default => null,
        };
    }

    /** Bosqich holati o‘zgarganda: so‘rov muallifi va topshiriq mas’uli. */
    public function stageChanged(ProcurementStage $stage, ProcurementAssignment $assignment, string $oldLabel, User $actor, ?string $comment): void
    {
        $pr = PurchaseRequest::query()->withTrashed()->find($assignment->purchase_request_id);
        if (! $pr) {
            return;
        }
        $payload = $this->assignmentPayload($assignment, $pr, $comment) + [
            'body' => 'Bosqich: '.$stage->name.' ('.$oldLabel.' → '.$stage->status->label().')',
            'stage' => $stage->name,
        ];
        $payload['status_label'] = $stage->status->label();

        $this->notifier->send('stage.changed', $this->recipients->users([$pr->requester_id, $assignment->responsible_id]), $payload, $actor, $assignment);
    }

    /** Topshiriq biriktirilganda yoki mas’ul almashtirilganda — yangi mas’ulga. */
    public function responsibleAssigned(ProcurementAssignment $assignment, User $actor): void
    {
        $pr = PurchaseRequest::query()->withTrashed()->find($assignment->purchase_request_id);
        if (! $pr || ! $assignment->responsible_id) {
            return;
        }
        $this->notifier->send('assignment.responsible', $this->recipients->users([$assignment->responsible_id]),
            $this->assignmentPayload($assignment, $pr, null), $actor, $assignment);
    }

    /** Muddat nazorati (scheduler). */
    public function deadline(string $event, ProcurementAssignment $assignment, ?ProcurementStage $stage, int $days, array $userIds): int
    {
        $pr = PurchaseRequest::query()->withTrashed()->find($assignment->purchase_request_id);
        if (! $pr) {
            return 0;
        }
        $what = $stage ? 'Bosqich «'.$stage->name.'»' : 'Topshiriq';
        $date = ($stage?->planned_end_date ?? $assignment->due_date)?->format('d.m.Y');
        $payload = $this->assignmentPayload($assignment, $pr, null) + [
            'body' => $event === 'deadline.overdue'
                ? $what.' muddati '.$date.' edi — '.$days.' kun kechikdi.'
                : $what.' muddati: '.$date.' ('.$days.' kun qoldi).',
            'stage' => $stage?->name,
            'days' => $days,
        ];

        return $this->notifier->send($event, $this->recipients->users($userIds), $payload, null, $assignment);
    }

    private function requestPayload(PurchaseRequest $pr, ?string $comment): array
    {
        return [
            'number' => $pr->number,
            'subject_title' => $pr->title,
            'status' => $pr->status->value,
            'status_label' => RequestStatus::map()[$pr->status->value]['name'] ?? $pr->status->value,
            'comment' => $comment,
            'link' => '/purchase-requests/'.$pr->id,
            'entity' => 'purchase_request',
            'entity_id' => $pr->id,
        ];
    }

    private function assignmentPayload(ProcurementAssignment $assignment, PurchaseRequest $pr, ?string $comment): array
    {
        return [
            'number' => $assignment->number.' · '.$pr->number,
            'subject_title' => $pr->title,
            'status' => $assignment->status->value,
            'status_label' => $assignment->status->label(),
            'comment' => $comment,
            'link' => '/procurement/'.$assignment->id,
            'entity' => 'procurement_assignment',
            'entity_id' => $assignment->id,
        ];
    }

    /** @return Collection<int, User> */
    private function assignmentResponsible(PurchaseRequest $pr): Collection
    {
        $id = ProcurementAssignment::query()->where('purchase_request_id', $pr->id)->value('responsible_id');

        return $this->recipients->users([$id]);
    }
}
