<?php

namespace App\Services\Documents;

use App\Exceptions\BusinessRuleException;
use App\Models\Attachment;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Fayllar private diskda saqlanadi; yuklab olish faqat ruxsat tekshiruvidan keyin. */
class AttachmentService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function store(Model $attachable, UploadedFile $file, string $documentType, ?string $title, User $user): Attachment
    {
        $attachment = DB::transaction(function () use ($attachable, $file, $documentType, $title, $user) {
            $attachment = Attachment::create($this->fileAttributes($file, $attachable) + [
                'attachable_type' => $attachable->getMorphClass(),
                'attachable_id' => $attachable->getKey(),
                'document_type' => $documentType,
                'title' => $title ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                'version' => 1,
                'is_current' => true,
                'uploaded_by' => $user->id,
            ]);
            $this->logger->log('attachment.uploaded', $attachment, [
                'context' => $this->context($attachable),
                'causer' => $user,
                'properties' => ['title' => $attachment->title, 'document_type' => $documentType, 'file' => $attachment->original_name],
            ]);

            return $attachment;
        });

        return $attachment;
    }

    /** Yangi versiya: eskisi tarixda qoladi (is_current = false). */
    public function replace(Attachment $current, UploadedFile $file, User $user): Attachment
    {
        return DB::transaction(function () use ($current, $file, $user) {
            /** @var Attachment $current */
            $current = Attachment::query()->whereKey($current->id)->lockForUpdate()->firstOrFail();
            if (! $current->is_current) {
                throw new BusinessRuleException(__('Faqat hujjatning joriy versiyasini almashtirish mumkin.'));
            }
            $attachable = $current->attachable;
            $current->update(['is_current' => false]);

            $new = Attachment::create($this->fileAttributes($file, $attachable) + [
                'attachable_type' => $current->attachable_type,
                'attachable_id' => $current->attachable_id,
                'document_type' => $current->document_type,
                'title' => $current->title,
                'version' => $current->version + 1,
                'previous_id' => $current->id,
                'is_current' => true,
                'uploaded_by' => $user->id,
            ]);
            $this->logger->log('attachment.replaced', $new, [
                'context' => $this->context($attachable),
                'causer' => $user,
                'properties' => ['title' => $new->title, 'version' => $new->version, 'file' => $new->original_name],
            ]);

            return $new;
        });
    }

    /** Soft delete: fayl diskda qoladi (audit uchun), ro‘yxatdan chiqadi. */
    public function delete(Attachment $attachment, User $user): void
    {
        DB::transaction(function () use ($attachment, $user) {
            $attachable = $attachment->attachable;
            $attachment->delete();
            // Oldingi versiya bo‘lsa, u yana joriy bo‘ladi
            if ($attachment->previous_id) {
                Attachment::query()->whereKey($attachment->previous_id)->update(['is_current' => true]);
            }
            $this->logger->log('attachment.deleted', $attachment, [
                'context' => $this->context($attachable),
                'causer' => $user,
                'properties' => ['title' => $attachment->title, 'version' => $attachment->version, 'file' => $attachment->original_name],
            ]);
        });
    }

    public function download(Attachment $attachment): StreamedResponse
    {
        $disk = Storage::disk($attachment->disk);
        abort_unless($disk->exists($attachment->path), 404, __('Fayl topilmadi'));

        return $disk->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return Collection<int, Attachment> joriydan boshlab eng eskisigacha */
    public function versions(Attachment $attachment)
    {
        $chain = collect();
        // Avval joriy versiyagacha yuqoriga chiqamiz
        $top = $attachment;
        while ($next = Attachment::query()->where('previous_id', $top->id)->first()) {
            $top = $next;
        }
        $node = $top;
        while ($node) {
            $chain->push($node->loadMissing('uploader'));
            $node = $node->previous_id ? Attachment::withTrashed()->with('uploader')->find($node->previous_id) : null;
        }

        return $chain->filter(fn (Attachment $a) => ! $a->trashed())->values();
    }

    public function context(Model $attachable): Model
    {
        return method_exists($attachable, 'timelineRoot') ? $attachable->timelineRoot() : $attachable;
    }

    /**
     * Tizim generatsiya qilgan fayl (masalan, topshiriq xati PDF). Shu turdagi joriy hujjat bo‘lsa,
     * yangi versiya sifatida saqlanadi — eskisi tarixda qoladi.
     */
    public function storeGenerated(Model $attachable, string $content, string $filename, string $mime, string $documentType, string $title, User $user): Attachment
    {
        return DB::transaction(function () use ($attachable, $content, $filename, $mime, $documentType, $title, $user) {
            $disk = config('procurement.attachments.disk', 'local');
            $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION)) ?: 'bin';
            $path = 'attachments/'.$attachable->getMorphClass().'/'.$attachable->getKey().'/'.Str::uuid()->toString().'.'.$extension;
            Storage::disk($disk)->put($path, $content);

            $current = Attachment::query()
                ->where('attachable_type', $attachable->getMorphClass())
                ->where('attachable_id', $attachable->getKey())
                ->where('document_type', $documentType)
                ->where('is_current', true)
                ->lockForUpdate()
                ->first();
            $current?->update(['is_current' => false]);

            $attachment = Attachment::create([
                'attachable_type' => $attachable->getMorphClass(),
                'attachable_id' => $attachable->getKey(),
                'document_type' => $documentType,
                'title' => $title,
                'original_name' => mb_substr($filename, 0, 255),
                'disk' => $disk,
                'path' => $path,
                'mime_type' => $mime,
                'size' => strlen($content),
                'checksum' => hash('sha256', $content),
                'version' => $current ? $current->version + 1 : 1,
                'previous_id' => $current?->id,
                'is_current' => true,
                'uploaded_by' => $user->id,
            ]);

            $this->logger->log($current ? 'attachment.regenerated' : 'attachment.generated', $attachment, [
                'context' => $this->context($attachable),
                'causer' => $user,
                'properties' => ['title' => $title, 'version' => $attachment->version, 'file' => $attachment->original_name],
            ]);

            return $attachment;
        });
    }

    private function fileAttributes(UploadedFile $file, Model $attachable): array
    {
        $disk = config('procurement.attachments.disk', 'local');
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension());
        $directory = 'attachments/'.$attachable->getMorphClass().'/'.$attachable->getKey();
        $path = $file->storeAs($directory, Str::uuid()->toString().'.'.$extension, $disk);

        return [
            'disk' => $disk,
            'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'size' => $file->getSize(),
            'checksum' => hash_file('sha256', $file->getRealPath()),
        ];
    }
}
