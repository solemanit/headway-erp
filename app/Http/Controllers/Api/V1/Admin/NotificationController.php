<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\V1\Admin\NotificationResource;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * The authenticated user's own database notifications. Every query is scoped to
 * the current user, so another user's notification id resolves to 404.
 */
class NotificationController extends ApiController
{
    /** GET /notifications — newest first; ?filter[unread]=1 (unread only) or 0 (read only). */
    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);

        $notifications = QueryBuilder::for($user->notifications(), $request)
            ->allowedFilters(
                AllowedFilter::callback('unread', fn (Builder $query, mixed $value) => filter_var($value, FILTER_VALIDATE_BOOLEAN)
                    ? $query->whereNull('read_at')
                    : $query->whereNotNull('read_at')),
            )
            ->paginate($this->perPage())
            ->withQueryString();

        return $this->paginated(NotificationResource::collection($notifications), null, [
            'unread_count' => $user->unreadNotifications()->count(),
        ]);
    }

    /** GET /notifications/unread-count — for the header badge. */
    public function unreadCount(Request $request): JsonResponse
    {
        return $this->success(['count' => $this->user($request)->unreadNotifications()->count()]);
    }

    /** POST /notifications/{id}/read */
    public function markAsRead(Request $request, string $notification): JsonResponse
    {
        $model = $this->find($request, $notification);
        $model->markAsRead();

        return $this->success(new NotificationResource($model), 'Notification marked as read.');
    }

    /** POST /notifications/read-all */
    public function markAllAsRead(Request $request): JsonResponse
    {
        $updated = $this->user($request)->unreadNotifications()->update(['read_at' => now()]);

        return $this->success(['updated' => $updated], 'All notifications marked as read.');
    }

    /** DELETE /notifications/{id} */
    public function destroy(Request $request, string $notification): JsonResponse
    {
        $this->find($request, $notification)->delete();

        return $this->message('Notification deleted.');
    }

    /** The current user's notification, or 404 (other users' ids are indistinguishable from unknown ids). */
    private function find(Request $request, string $id): DatabaseNotification
    {
        return $this->user($request)->notifications()->whereKey($id)->firstOrFail();
    }

    private function user(Request $request): User
    {
        return $request->user();
    }
}
