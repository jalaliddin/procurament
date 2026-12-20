<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/** Foydalanuvchining o‘z bildirishnomalari (boshqalarnikiga kirish yo‘q). */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->integer('per_page', 20), 1), 100);
        $query = $request->user()->notifications()->latest();
        if (filter_var($request->input('filter.unread'), FILTER_VALIDATE_BOOL)) {
            $query->whereNull('read_at');
        }
        $page = $query->paginate($perPage);

        return response()->json([
            'data' => collect($page->items())->map(fn (DatabaseNotification $n) => $this->present($n))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['data' => ['count' => $request->user()->unreadNotifications()->count()]]);
    }

    public function read(Request $request, string $id): JsonResponse
    {
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        return response()->json(['data' => $this->present($notification)]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['message' => __('Barcha bildirishnomalar o‘qilgan deb belgilandi')]);
    }

    private function present(DatabaseNotification $n): array
    {
        $data = $n->data;

        return [
            'id' => $n->id,
            'event' => $data['event'] ?? $n->type,
            'title' => $data['title'] ?? '',
            'body' => $data['body'] ?? null,
            'number' => $data['number'] ?? null,
            'subject_title' => $data['subject_title'] ?? null,
            'status_label' => $data['status_label'] ?? null,
            'actor' => $data['actor'] ?? null,
            'comment' => $data['comment'] ?? null,
            'link' => $data['link'] ?? null,
            'read_at' => $n->read_at?->toIso8601ZuluString(),
            'created_at' => $n->created_at?->toIso8601ZuluString(),
        ];
    }
}
