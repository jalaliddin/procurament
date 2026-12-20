<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Procurement\StageUpdateRequest;
use App\Http\Resources\ProcurementStageLogResource;
use App\Http\Resources\ProcurementStageResource;
use App\Models\ProcurementStage;
use App\Services\Procurement\StageService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProcurementStageController extends Controller
{
    public function __construct(private readonly StageService $stages) {}

    public function update(StageUpdateRequest $request, ProcurementStage $procurementStage): ProcurementStageResource
    {
        $stage = $this->stages->update($procurementStage, $request->validated(), $request->user());

        return new ProcurementStageResource($stage->load('responsible:id,name'));
    }

    public function logs(ProcurementStage $procurementStage): AnonymousResourceCollection
    {
        $this->authorize('view', $procurementStage);

        return ProcurementStageLogResource::collection($procurementStage->logs()->with('user:id,name')->limit(500)->get());
    }
}
