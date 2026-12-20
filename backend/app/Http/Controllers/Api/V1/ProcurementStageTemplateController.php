<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Procurement\StageTemplateRequest;
use App\Http\Resources\ProcurementStageTemplateResource;
use App\Models\ProcurementStageTemplate;
use App\Services\Audit\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Xarid bosqichlari shablonlari (E4: o‘zgarish faqat yangi topshiriqlarga ta’sir qiladi). */
class ProcurementStageTemplateController extends Controller
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->canAny(['procurement.view', 'settings.manage']), 403);
        $query = ProcurementStageTemplate::query()->orderBy('sort_order')->orderBy('id');
        if ($request->has('filter.is_active')) {
            $query->where('is_active', filter_var($request->input('filter.is_active'), FILTER_VALIDATE_BOOL));
        }

        return ProcurementStageTemplateResource::collection($query->get());
    }

    public function store(StageTemplateRequest $request): ProcurementStageTemplateResource
    {
        $template = DB::transaction(function () use ($request) {
            $max = (int) ProcurementStageTemplate::query()->lockForUpdate()->max('sort_order');

            return ProcurementStageTemplate::create($request->validated() + ['sort_order' => $max + 1]);
        });
        $this->logger->log('procurement_stage_template.created', $template, ['properties' => $request->validated()]);

        return new ProcurementStageTemplateResource($template);
    }

    public function update(StageTemplateRequest $request, ProcurementStageTemplate $procurementStageTemplate): ProcurementStageTemplateResource
    {
        $procurementStageTemplate->update($request->validated());
        $this->logger->log('procurement_stage_template.updated', $procurementStageTemplate, ['properties' => $request->validated()]);

        return new ProcurementStageTemplateResource($procurementStageTemplate);
    }

    public function destroy(Request $request, ProcurementStageTemplate $procurementStageTemplate): JsonResponse
    {
        abort_unless($request->user()->can('settings.manage'), 403);
        // Mavjud topshiriqlardagi bosqichlar nusxa bo‘lib qoladi (template_id NULL bo‘ladi)
        $procurementStageTemplate->delete();
        $this->logger->log('procurement_stage_template.deleted', $procurementStageTemplate, ['properties' => ['name' => $procurementStageTemplate->name]]);

        return response()->json(['message' => __('Bosqich shabloni o‘chirildi')]);
    }

    public function reorder(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->can('settings.manage'), 403);
        $data = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer', 'distinct']]);

        DB::transaction(function () use ($data) {
            $existing = ProcurementStageTemplate::query()->lockForUpdate()->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $given = collect($data['ids'])->map(fn ($id) => (int) $id)->sort()->values()->all();
            if ($existing !== $given) {
                throw ValidationException::withMessages(['ids' => __('Ro‘yxatda barcha shablonlar bir martadan bo‘lishi kerak.')]);
            }
            foreach (array_values($data['ids']) as $i => $id) {
                ProcurementStageTemplate::query()->whereKey($id)->update(['sort_order' => $i + 1]);
            }
        });
        $this->logger->log('procurement_stage_template.reordered', null, ['properties' => ['ids' => array_map('intval', $data['ids'])]]);

        return $this->index($request);
    }
}
