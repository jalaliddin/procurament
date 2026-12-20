<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\RequestStatus;
use App\Models\WorkflowTransition;
use App\Services\Audit\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Workflow sozlamalari (D9): status nomi/rangi, o‘tish nomi, faolligi va izoh majburiyligi.
 * Asosiy (oldinga yuruvchi) o‘tishlarni o‘chirib bo‘lmaydi — ketma-ketlik buzilmasligi uchun.
 */
class WorkflowSettingsController extends Controller
{
    /** Faqat shu amallarni o‘chirish (nofaol qilish) mumkin. */
    public const OPTIONAL_ACTIONS = ['return', 'reject', 'cancel', 'reopen', 'close'];

    public const COLORS = ['gray', 'red', 'pink', 'grape', 'violet', 'indigo', 'blue', 'cyan', 'teal', 'green', 'lime', 'yellow', 'orange', 'dark'];

    public function __construct(private readonly ActivityLogger $logger) {}

    public function transitions(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('settings.manage'), 403);
        $entity = $request->query('entity', 'purchase_request');

        $rows = WorkflowTransition::query()->where('entity', $entity)->orderBy('id')->get()
            ->map(fn (WorkflowTransition $t) => [
                'id' => $t->id,
                'entity' => $t->entity,
                'from_status' => $t->from_status,
                'action' => $t->action,
                'to_status' => $t->to_status,
                'permission' => $t->permission,
                'label' => $t->label,
                'is_active' => $t->is_active,
                'requires_comment' => $t->requires_comment,
                'can_deactivate' => in_array($t->action, self::OPTIONAL_ACTIONS, true),
            ]);

        return response()->json(['data' => $rows]);
    }

    public function updateTransition(Request $request, WorkflowTransition $transition): JsonResponse
    {
        abort_unless($request->user()->can('settings.manage'), 403);
        $data = $request->validate([
            'label' => ['sometimes', 'required', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'requires_comment' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('is_active', $data) && ! $data['is_active'] && ! in_array($transition->action, self::OPTIONAL_ACTIONS, true)) {
            throw ValidationException::withMessages(['is_active' => __('Asosiy o‘tishni o‘chirib bo‘lmaydi — workflow ketma-ketligi buziladi.')]);
        }

        $before = $transition->only(['label', 'is_active', 'requires_comment']);
        $transition->update($data);
        $this->logger->log('workflow_transition.updated', $transition, [
            'properties' => ['before' => $before, 'after' => $transition->only(['label', 'is_active', 'requires_comment'])],
        ]);

        return response()->json(['message' => __('Saqlandi')]);
    }

    public function statuses(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('settings.manage'), 403);

        return response()->json(['data' => RequestStatus::query()->orderBy('sort_order')->get(['code', 'name', 'color', 'sort_order', 'is_final'])]);
    }

    public function updateStatus(Request $request, string $code): JsonResponse
    {
        abort_unless($request->user()->can('settings.manage'), 403);
        $status = RequestStatus::query()->findOrFail($code);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'color' => ['required', Rule::in(self::COLORS)],
        ]);

        $before = $status->only(['name', 'color']);
        $status->update($data);
        // Status kaliti satr (code) — audit log subject_id butun son, shuning uchun kod properties’da
        $this->logger->log('request_status.updated', null, ['properties' => ['code' => $status->code, 'before' => $before, 'after' => $data]]);

        return response()->json(['message' => __('Saqlandi')]);
    }
}
