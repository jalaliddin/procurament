<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\AttachmentUploadRequest;
use App\Http\Resources\AttachmentResource;
use App\Models\Attachment;
use App\Services\Documents\AttachmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function __construct(private readonly AttachmentService $attachments) {}

    public function download(Attachment $attachment): StreamedResponse
    {
        $this->authorize('view', $attachment->attachable);

        return $this->attachments->download($attachment);
    }

    public function versions(Attachment $attachment): AnonymousResourceCollection
    {
        $this->authorize('view', $attachment->attachable);

        return AttachmentResource::collection($this->attachments->versions($attachment));
    }

    public function replace(AttachmentUploadRequest $request, Attachment $attachment): AttachmentResource
    {
        $attachable = $attachment->attachable;
        $this->authorize('attachFiles', $attachable);
        abort_if(in_array($attachment->document_type, config('procurement.attachments.system_types', []), true), 403, __('Tizim yaratgan hujjatni almashtirib bo‘lmaydi.'));

        $new = $this->attachments->replace($attachment, $request->file('file'), $request->user());

        return new AttachmentResource($new->load('uploader')->setRelation('attachable', $attachable));
    }

    public function destroy(Request $request, Attachment $attachment): JsonResponse
    {
        $attachable = $attachment->attachable;
        $this->authorize('deleteAttachment', [$attachable, $attachment]);
        abort_if(in_array($attachment->document_type, config('procurement.attachments.system_types', []), true), 403, __('Rasmiy xat va uning ilovalarini o‘chirib bo‘lmaydi.'));
        $this->attachments->delete($attachment, $request->user());

        return response()->json(['message' => __('Hujjat o‘chirildi')]);
    }
}
