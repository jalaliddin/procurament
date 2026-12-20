<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportFilterRequest;
use App\Services\Reports\Report;
use App\Services\Reports\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Hisobotlar: ro‘yxat, jadval ma’lumoti (sahifalangan) va Excel/PDF eksport. */
class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->reports->available($request->user())]);
    }

    public function show(ReportFilterRequest $request, string $key): JsonResponse
    {
        $report = $this->authorized($request, $key);
        $paging = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        return response()->json(['data' => $this->reports->data(
            $report, $request->user(), $request->filters(), (int) ($paging['page'] ?? 1), (int) ($paging['per_page'] ?? 50),
        )]);
    }

    public function export(ReportFilterRequest $request, string $key): Response
    {
        $report = $this->authorized($request, $key);
        $format = $request->validate(['format' => ['required', 'in:xlsx,pdf']])['format'];

        return $this->reports->export($report, $request->user(), $request->filters(), $format);
    }

    private function authorized(Request $request, string $key): Report
    {
        $report = $this->reports->find($key);
        abort_unless($report->allows($request->user()), 403, __('Bu hisobotni ko‘rish uchun ruxsat yo‘q.'));

        return $report;
    }
}
