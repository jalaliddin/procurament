<?php

namespace App\Jobs;

use App\Models\ImportBatch;
use App\Services\Import\ImportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Katta import fayllarini fon rejimida yozadi (ImportService::execute — bitta tranzaksiya). */
class ProcessImportBatch implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 600;

    public function __construct(public readonly int $batchId) {}

    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(ImportService $imports): void
    {
        $batch = ImportBatch::query()->find($this->batchId);
        // Idempotentlik: faqat navbatdagi yoki to‘xtab qolgan batch qayta ishlanadi
        if (! $batch || ! in_array($batch->status, ['queued', 'processing'], true)) {
            return;
        }
        $imports->execute($batch);
    }

    public function failed(?Throwable $e): void
    {
        ImportBatch::query()->whereKey($this->batchId)->whereIn('status', ['queued', 'processing'])->update([
            'status' => 'failed',
            'error_message' => __('Import fon rejimida bajarilmadi. Hech qanday ma’lumot yozilmadi.'),
            'completed_at' => now(),
        ]);
    }
}
