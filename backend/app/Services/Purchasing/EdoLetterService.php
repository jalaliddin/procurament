<?php

namespace App\Services\Purchasing;

use App\Models\Attachment;
use App\Models\ProcurementAssignment;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\Documents\AttachmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * SSCga yuborishga asos — EDO (ijro) tizimidan yuborilgan xat va uning ilovalari. Fayllar so‘rovga
 * `edo_letter` turidagi hujjat sifatida ilova qilinadi; xat raqami va sanasi SSC topshirig‘ida saqlanadi.
 * Qayta yuborilganda avvalgi to‘plam tarixda qoladi (is_current = false), joriysi — oxirgi yuborilgani.
 */
class EdoLetterService
{
    public const DOCUMENT_TYPE = 'edo_letter';

    public function __construct(private readonly AttachmentService $attachments) {}

    /**
     * @param  array<int, UploadedFile>  $files
     * @return Collection<int, Attachment>
     */
    public function store(PurchaseRequest $request, array $files, User $user): Collection
    {
        return DB::transaction(function () use ($request, $files, $user) {
            $this->currentQuery($request)->update(['is_current' => false]);

            return collect($files)
                ->map(fn (UploadedFile $file) => $this->attachments->store($request, $file, self::DOCUMENT_TYPE, null, $user))
                ->values();
        });
    }

    /** @return Collection<int, Attachment> */
    public function current(PurchaseRequest $request): Collection
    {
        return $this->currentQuery($request)->orderBy('id')->get();
    }

    /**
     * So‘rov detali uchun: xat raqami, sanasi va joriy fayllar. Joriy fayl bo‘lmasa — null.
     *
     * @return array{number: ?string, date: ?string, files: array<int, array{id: int, title: string, original_name: string, size: int, download_url: string}>}|null
     */
    public function payload(PurchaseRequest $request, ?ProcurementAssignment $assignment): ?array
    {
        $files = $this->current($request);
        if ($files->isEmpty()) {
            return null;
        }

        return [
            'number' => $assignment?->letter_number,
            'date' => $assignment?->letter_date?->toDateString(),
            'files' => $files->map(fn (Attachment $file) => [
                'id' => $file->id,
                'title' => $file->title,
                'original_name' => $file->original_name,
                'size' => $file->size,
                'download_url' => '/attachments/'.$file->id.'/download',
            ])->all(),
        ];
    }

    private function currentQuery(PurchaseRequest $request): Builder
    {
        return Attachment::query()
            ->where('attachable_type', $request->getMorphClass())
            ->where('attachable_id', $request->id)
            ->where('document_type', self::DOCUMENT_TYPE)
            ->where('is_current', true);
    }
}
