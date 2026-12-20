<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Resources\ImportBatchResource;
use App\Http\Resources\ImportRowResource;
use App\Models\ImportBatch;
use App\Services\Import\ImportService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportController extends Controller
{
    public function __construct(private readonly ImportService $imports) {}

    /** Import tarixi: o‘z importlari; maqsad obyekt ko‘rsatilsa va uni ko‘rish mumkin bo‘lsa — shu obyektning barcha importlari. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'filter.type' => ['nullable', Rule::in(array_keys(ImportService::IMPORTERS))],
            'filter.target_id' => ['nullable', 'integer'],
            'filter.status' => ['nullable', 'string'],
        ])['filter'] ?? [];

        $query = ImportBatch::query()->with(['user', 'target'])->latest('id');
        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }
        if (! empty($filters['status'])) {
            $query->whereIn('status', explode(',', $filters['status']));
        }

        $target = null;
        if (! empty($filters['type']) && ! empty($filters['target_id'])) {
            $importer = $this->imports->importer($filters['type']);
            $target = $importer->targetClass()::query()->find($filters['target_id']);
            $query->where('target_type', $target?->getMorphClass() ?? '')->where('target_id', $filters['target_id']);
        }
        if (! $target || ! Gate::allows('view', $target)) {
            $query->where('user_id', $request->user()->id);
        }

        return ImportBatchResource::collection($query->paginate(min(100, max(1, $request->integer('per_page', 20)))));
    }

    public function store(Request $request): ImportBatchResource
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(ImportService::IMPORTERS))],
            'target_id' => ['required', 'integer'],
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'extensions:xlsx,xls', 'max:'.config('procurement.imports.max_kb')],
            'section' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ], [
            'file.mimes' => __('Faqat Excel fayl (.xlsx, .xls) yuklash mumkin.'),
            'file.extensions' => __('Faqat Excel fayl (.xlsx, .xls) yuklash mumkin.'),
            'file.max' => __('Fayl hajmi :max MB dan oshmasligi kerak.', ['max' => (int) (config('procurement.imports.max_kb') / 1024)]),
        ]);

        $batch = $this->imports->preview($request->user(), $data['type'], (int) $data['target_id'], $request->file('file'),
            isset($data['section']) ? ['section' => (int) $data['section']] : []);

        return new ImportBatchResource($batch->load(['user', 'target']));
    }

    public function show(ImportBatch $import): ImportBatchResource
    {
        $this->authorize('view', $import);

        return new ImportBatchResource($import->load(['user', 'target']));
    }

    public function rows(Request $request, ImportBatch $import): AnonymousResourceCollection
    {
        $this->authorize('view', $import);
        $status = $request->input('filter.status');

        return ImportRowResource::collection(
            $import->rows()
                ->when($status, fn ($q) => $q->whereIn('status', explode(',', (string) $status)))
                ->paginate(min(200, max(1, $request->integer('per_page', 50))))
        );
    }

    public function confirm(Request $request, ImportBatch $import): ImportBatchResource
    {
        $this->authorize('manage', $import);
        $options = $request->validate([
            'duplicate_strategy' => ['nullable', Rule::in(['skip', 'import'])],
            'row_overrides' => ['nullable', 'array'],
            'row_overrides.*' => [Rule::in(['skip', 'import'])],
            'accept_partial' => ['nullable', 'boolean'],
        ]);

        $batch = $this->imports->confirm($import, $request->user(), $options);
        if ($batch->status === 'failed') {
            throw new BusinessRuleException($batch->error_message ?: __('Import bajarilmadi.'), [], 'import_failed');
        }

        return new ImportBatchResource($batch->load(['user', 'target']));
    }

    public function cancel(ImportBatch $import): ImportBatchResource
    {
        $this->authorize('manage', $import);

        return new ImportBatchResource($this->imports->cancel($import)->load(['user', 'target']));
    }

    public function file(ImportBatch $import): StreamedResponse
    {
        $this->authorize('view', $import);
        abort_unless(Storage::disk('local')->exists($import->file_path), 404, __('Fayl topilmadi'));

        return Storage::disk('local')->download($import->file_path, $import->original_name);
    }
}
