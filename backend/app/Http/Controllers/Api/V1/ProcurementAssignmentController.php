<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AssignmentStatus;
use App\Enums\StageStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Procurement\AcceptAssignmentRequest;
use App\Http\Requests\Procurement\ReturnAssignmentRequest;
use App\Http\Resources\ProcurementAssignmentResource;
use App\Models\ProcurementAssignment;
use App\Models\ProcurementStage;
use App\Services\Access\DataScope;
use App\Services\Documents\AttachmentService;
use App\Services\Procurement\AssignmentLetterService;
use App\Services\Procurement\AssignmentService;
use App\Services\Procurement\SscStaffService;
use App\Services\Purchasing\EdoLetterService;
use App\Support\ListQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProcurementAssignmentController extends Controller
{
    private const DONE = [StageStatus::Completed->value, StageStatus::Skipped->value];

    public function __construct(
        private readonly AssignmentService $assignments,
        private readonly AssignmentLetterService $letters,
        private readonly AttachmentService $attachments,
        private readonly SscStaffService $staff,
        private readonly DataScope $scope,
        private readonly EdoLetterService $edoLetters,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', ProcurementAssignment::class);
        $user = $request->user();
        $today = $this->today();

        $query = ProcurementAssignment::query()->visibleTo($user)
            ->with([
                'sscOrganization:id,name', 'responsible:id,name',
                'request' => fn ($q) => $q->withTrashed()->with(['organization:id,name', 'department:id,name', 'requester:id,name']),
            ])
            ->withCount([
                'stages as stages_total',
                'stages as stages_done' => fn ($q) => $q->whereIn('status', self::DONE),
                'stages as stages_overdue' => fn ($q) => $q->whereNotIn('status', self::DONE)->where('planned_end_date', '<', $today),
            ])
            ->addSelect(['current_stage' => ProcurementStage::query()->select('name')
                ->whereColumn('procurement_stages.procurement_assignment_id', 'procurement_assignments.id')
                ->whereNotIn('status', self::DONE)
                ->orderBy('sort_order')->orderBy('id')->limit(1)]);

        return ProcurementAssignmentResource::collection(ListQuery::paginate($query, $request, [
            'search' => ['number', 'request.number', 'request.title', 'responsible.name'],
            'filters' => [
                'status' => 'in',
                'responsible_id' => 'exact',
                'ssc_organization_id' => 'exact',
                'organization_id' => fn ($q, $v) => $q->whereHas('request', fn ($r) => $r->where('organization_id', (int) $v)),
                'department_id' => fn ($q, $v) => $q->whereHas('request', fn ($r) => $r->where('department_id', (int) $v)),
                'mine' => fn ($q, $v) => filter_var($v, FILTER_VALIDATE_BOOL) ? $q->where('responsible_id', $user->id) : $q,
                'active' => fn ($q, $v) => filter_var($v, FILTER_VALIDATE_BOOL) ? $q->active() : $q,
                'overdue' => fn ($q, $v) => filter_var($v, FILTER_VALIDATE_BOOL) ? $q->overdue($today) : $q,
                'date_from' => ListQuery::localDateFrom('procurement_assignments.created_at'),
                'date_to' => ListQuery::localDateTo('procurement_assignments.created_at'),
            ],
            'sorts' => ['number', 'status', 'due_date', 'letter_date', 'accepted_at', 'completed_at', 'total_amount', 'created_at'],
            'default_sort' => '-id',
        ]));
    }

    public function show(Request $request, ProcurementAssignment $procurementAssignment): ProcurementAssignmentResource
    {
        $this->authorize('view', $procurementAssignment);

        return $this->detail($procurementAssignment, $request);
    }

    public function accept(AcceptAssignmentRequest $request, ProcurementAssignment $procurementAssignment): ProcurementAssignmentResource
    {
        $assignment = $this->assignments->accept($procurementAssignment, (int) $request->validated('responsible_id'), $request->validated('comment'), $request->user());

        return $this->detail($assignment, $request);
    }

    public function returnToDepartment(ReturnAssignmentRequest $request, ProcurementAssignment $procurementAssignment): ProcurementAssignmentResource
    {
        $assignment = $this->assignments->returnToDepartment($procurementAssignment, $request->validated('comment'), $request->user());

        return $this->detail($assignment, $request);
    }

    public function responsible(AcceptAssignmentRequest $request, ProcurementAssignment $procurementAssignment): ProcurementAssignmentResource
    {
        $assignment = $this->assignments->changeResponsible($procurementAssignment, (int) $request->validated('responsible_id'), $request->validated('comment'), $request->user());

        return $this->detail($assignment, $request);
    }

    public function complete(Request $request, ProcurementAssignment $procurementAssignment): ProcurementAssignmentResource
    {
        $this->authorize('manage', $procurementAssignment);
        $data = $request->validate(['comment' => ['nullable', 'string', 'max:2000']]);
        $assignment = $this->assignments->complete($procurementAssignment, $data['comment'] ?? null, $request->user());

        return $this->detail($assignment, $request);
    }

    public function letter(ProcurementAssignment $procurementAssignment): StreamedResponse
    {
        $this->authorize('view', $procurementAssignment);
        $letter = $this->letters->current($procurementAssignment);
        abort_unless($letter !== null, 404, __('Topshiriq xati hali yaratilmagan'));

        return $this->attachments->download($letter);
    }

    public function regenerateLetter(Request $request, ProcurementAssignment $procurementAssignment): ProcurementAssignmentResource
    {
        $this->authorize('regenerateLetter', $procurementAssignment);
        $this->assignments->regenerateLetter($procurementAssignment, $request->user());

        return $this->detail($procurementAssignment, $request);
    }

    /** Mas’ul biriktirish uchun SSC xodimlari. */
    public function sscUsers(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny(['procurement.accept', 'procurement.manage']), 403);
        $data = $request->validate(['organization_id' => ['required', 'integer', 'exists:organizations,id']]);
        abort_unless($this->scope->canAccessOrganization($request->user(), (int) $data['organization_id']), 403);

        return response()->json(['data' => $this->staff->eligible((int) $data['organization_id'])->map(fn ($u) => [
            'id' => $u->id,
            'name' => $u->name,
            'position' => $u->position,
            'organization' => $u->organization?->name,
        ])->values()]);
    }

    private function detail(ProcurementAssignment $assignment, Request $request): ProcurementAssignmentResource
    {
        $assignment = ProcurementAssignment::query()->whereKey($assignment->id)->with([
            'sscOrganization:id,name', 'responsible:id,name', 'acceptor:id,name',
            'request' => fn ($q) => $q->withTrashed()->with(['organization:id,name', 'department:id,name', 'requester:id,name']),
            'stages' => fn ($q) => $q->with('responsible:id,name')->withCount(['attachments' => fn ($a) => $a->where('is_current', true), 'comments']),
        ])->firstOrFail();

        $user = $request->user();
        $active = in_array($assignment->status, [AssignmentStatus::Accepted, AssignmentStatus::InProgress], true);
        $allDone = $assignment->stages->every(fn (ProcurementStage $s) => $s->status->isDone());
        $letter = $this->letters->current($assignment);
        $gate = Gate::forUser($user);

        return (new ProcurementAssignmentResource($assignment))->withExtra([
            'edo_letter' => $assignment->request ? $this->edoLetters->payload($assignment->request, $assignment) : null,
            'letter' => $letter ? [
                'id' => $letter->id,
                'title' => $letter->title,
                'version' => $letter->version,
                'download_url' => '/attachments/'.$letter->id.'/download',
                'created_at' => $letter->created_at?->toIso8601ZuluString(),
            ] : null,
            'can' => [
                'accept' => $assignment->status === AssignmentStatus::New && $gate->allows('accept', $assignment),
                'return' => $assignment->status === AssignmentStatus::New && $gate->allows('accept', $assignment),
                'change_responsible' => $active && $gate->allows('accept', $assignment),
                'manage' => $active && $gate->allows('manage', $assignment),
                'complete' => $active && $allDone && $gate->allows('manage', $assignment),
                'regenerate_letter' => $letter !== null && $assignment->status !== AssignmentStatus::Cancelled && $gate->allows('regenerateLetter', $assignment),
                'attach' => $gate->allows('attachFiles', $assignment),
                'comment' => $gate->allows('comment', $assignment),
                'view_request' => $assignment->request !== null && $gate->allows('view', $assignment->request),
            ],
        ]);
    }

    private function today(): string
    {
        return CarbonImmutable::now(config('app.display_timezone'))->toDateString();
    }
}
