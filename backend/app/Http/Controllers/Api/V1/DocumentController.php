<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\AttachmentUploadRequest;
use App\Http\Resources\ActivityLogResource;
use App\Http\Resources\AttachmentResource;
use App\Http\Resources\CommentResource;
use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\Comment;
use App\Services\Audit\ActivityLogger;
use App\Services\Documents\AttachmentService;
use App\Support\Documentables;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** /{type}/{id}/attachments|comments|timeline — obyekt policy’si orqali himoyalangan. */
class DocumentController extends Controller
{
    public function __construct(
        private readonly AttachmentService $attachments,
        private readonly ActivityLogger $logger,
    ) {}

    public function attachments(string $type, int $id): AnonymousResourceCollection
    {
        $model = Documentables::resolve($type, $id);
        $this->authorize('view', $model);

        $items = Attachment::query()
            ->where('attachable_type', $model->getMorphClass())
            ->where('attachable_id', $model->getKey())
            ->where('is_current', true)
            ->with('uploader')
            ->orderByDesc('id')
            ->get()
            ->each(fn (Attachment $a) => $a->setRelation('attachable', $model));

        return AttachmentResource::collection($items);
    }

    public function storeAttachment(AttachmentUploadRequest $request, string $type, int $id): AttachmentResource
    {
        $model = Documentables::resolve($type, $id);
        $this->authorize('attachFiles', $model);

        $attachment = $this->attachments->store($model, $request->file('file'), $request->input('document_type'), $request->input('title'), $request->user());
        $attachment->load('uploader')->setRelation('attachable', $model);

        return new AttachmentResource($attachment);
    }

    public function comments(Request $request, string $type, int $id): AnonymousResourceCollection
    {
        $model = Documentables::resolve($type, $id);
        $this->authorize('view', $model);

        return CommentResource::collection(
            Comment::query()
                ->where('commentable_type', $model->getMorphClass())
                ->where('commentable_id', $model->getKey())
                ->with('user')
                ->orderBy('id')
                ->paginate(min(100, max(1, $request->integer('per_page', 50))))
        );
    }

    public function storeComment(Request $request, string $type, int $id): CommentResource
    {
        $model = Documentables::resolve($type, $id);
        $this->authorize('comment', $model);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        $comment = Comment::create([
            'commentable_type' => $model->getMorphClass(),
            'commentable_id' => $model->getKey(),
            'user_id' => $request->user()->id,
            'body' => trim($data['body']),
        ]);
        $this->logger->log('comment.created', $comment, [
            'context' => $this->attachments->context($model),
            'properties' => ['body' => mb_substr($comment->body, 0, 500)],
        ]);

        return new CommentResource($comment->load('user'));
    }

    /** Timeline: obyekt (yoki u asosiy hujjat bo‘lgan) barcha audit yozuvlari, xronologik tartibda. */
    public function timeline(string $type, int $id): AnonymousResourceCollection
    {
        $model = Documentables::resolve($type, $id);
        $this->authorize('view', $model);
        $root = $this->attachments->context($model);

        $logs = ActivityLog::query()
            ->where(fn ($q) => $q
                ->where(fn ($c) => $c->where('context_type', $root->getMorphClass())->where('context_id', $root->getKey()))
                ->orWhere(fn ($s) => $s->where('subject_type', $model->getMorphClass())->where('subject_id', $model->getKey())))
            ->with('causer')
            ->orderBy('id')
            ->limit(1000)
            ->get();

        return ActivityLogResource::collection($logs);
    }
}
