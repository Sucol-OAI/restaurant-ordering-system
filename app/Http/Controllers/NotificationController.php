<?php

namespace App\Http\Controllers;

use App\Models\OrderActionRequest;
use App\Models\User;
use App\Notifications\OrderActivityNotification;
use App\Services\OrderNotificationService;
use App\Services\StaffAccountAccess;
use App\Services\WorkspaceRevisionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request, OrderNotificationService $inbox): View
    {
        $user = $request->user();
        $notifications = $inbox->visibleTo($user)->paginate(20);
        $hasUnreadNotifications = $inbox->visibleTo($user)->reorder()->whereNull('read_at')->exists();
        $notificationHistoryDestinations = $inbox->notificationDestinations($user, $notifications->getCollection());

        return view('restaurant.notifications', compact('notifications', 'hasUnreadNotifications', 'notificationHistoryDestinations'));
    }

    public function mark(Request $request, string $id, OrderNotificationService $inbox): RedirectResponse|JsonResponse
    {
        $result = DB::transaction(function () use ($request, $id, $inbox): array {
            $user = User::query()->sharedLock()->findOrFail($request->user()->id);
            $notification = $inbox->visibleTo($user)->findOrFail($id);
            $destination = $inbox->notificationDestinations($user, collect([$notification]))[$notification->id] ?? null;
            $read = ! $request->boolean('open') || $destination !== null;
            if ($read) {
                $inbox->visibleTo($user)->reorder()->whereKey($id)->whereNull('read_at')->update(['read_at' => now()]);
            }

            return ['read' => $read, 'destination' => $destination];
        }, attempts: 3);

        if ($request->expectsJson()) {
            return response()->json($result)->header('Cache-Control', 'no-store');
        }

        if ($request->boolean('bell')) {
            return back()->with('reopen_notifications', true);
        }

        if ($request->boolean('history')) {
            $page = $request->integer('page', 1);

            return redirect()->route('restaurant.notifications', $page > 1 ? ['page' => $page] : []);
        }

        return $result['destination'] ? redirect()->to($result['destination']) : redirect()->route('restaurant.notifications');
    }

    public function markAll(Request $request, OrderNotificationService $inbox): RedirectResponse|JsonResponse
    {
        DB::transaction(function () use ($request, $inbox): void {
            $user = User::query()->sharedLock()->findOrFail($request->user()->id);
            $inbox->visibleTo($user)->reorder()->whereNull('read_at')->update(['read_at' => now()]);
        }, attempts: 3);

        if ($request->expectsJson()) {
            return response()->json(['read' => true])->header('Cache-Control', 'no-store');
        }

        return back()->with([
            'success' => 'All notifications marked as read.',
            'reopen_notifications' => $request->boolean('bell'),
        ]);
    }

    public function sync(Request $request, OrderNotificationService $inbox, WorkspaceRevisionService $revisions): JsonResponse
    {
        return DB::transaction(function () use ($request, $inbox, $revisions): JsonResponse {
            $user = $request->user();
            $visible = $inbox->visibleTo($user);
            $unreadQuery = (clone $visible)->reorder()->whereNull('read_at')->selectRaw('count(*)')->getQuery()->toBase();
            $recent = (clone $visible)->select(['id', 'type', 'created_at', 'read_at', 'alert_claimed_at'])
                ->selectSub($unreadQuery, 'workspace_unread')->limit(5)->get();
            $unread = (int) ($recent->first()?->workspace_unread ?? 0);
            $staffDirectory = $user->isAdmin() && $request->boolean('staff_directory');
            $historyPage = $request->has('history_page') ? max(1, $request->integer('history_page')) : null;
            $resources = $recent->isNotEmpty() || $historyPage !== null ? ['orders'] : [];
            if ($staffDirectory || $historyPage !== null || $recent->contains('type', 'account-deletion')) {
                $resources[] = StaffAccountAccess::REVISION;
            }
            $versions = $resources ? $revisions->versionsFor($user, $resources) : [];
            $historyState = $historyPage === null ? null : (clone $visible)->forPage($historyPage, 20)->get(['id', 'read_at']);
            $version = hash('sha256', json_encode([
                $user->id, $user->role, $unread, $recent, $versions, $historyPage, $historyState,
            ], JSON_THROW_ON_ERROR));
            $changed = $request->query('revision') !== $version;
            $data = ['revision' => $version, 'changed' => $changed, 'unread_count' => $unread];
            if (OrderActionRequest::canReview($user)) {
                $data['pending_approval_count'] = OrderActionRequest::where('status', 'pending')->count();
            }
            if ($staffDirectory) {
                $data['deletion_revision'] = $versions[StaffAccountAccess::REVISION];
            }

            if ($changed) {
                $previewIds = $recent->modelKeys();
                $fresh = (clone $visible)->where('type', OrderActivityNotification::class)
                    ->whereNull('read_at')->whereNotNull('event_key')
                    ->whereBetween('created_at', [now()->subSeconds(config('kitchen.alert_freshness_seconds')), now()])
                    ->select('id')->limit(24)->getQuery()->toBase();
                $notifications = $recent->isEmpty() ? collect() : $visible->where(function ($query) use ($previewIds, $unread, $fresh): void {
                    $query->whereIn('id', $previewIds);
                    if ($unread > 0) {
                        $query->orWhereIn('id', DB::query()->fromSub($fresh, 'fresh_notifications')->select('id'));
                    }
                })->get();
                $orders = $inbox->referencedOrders($user, $notifications);
                $destinations = $inbox->notificationDestinations($user, $notifications, $orders);
                $rows = $notifications->map(function (DatabaseNotification $notification) use ($user, $inbox, $orders, $destinations): array {
                    $kind = $notification->data['kind'] ?? null;
                    $orderId = $inbox->orderId($notification);
                    $visual = $inbox->mayShowAlert($user, $notification, $orders->get($orderId));

                    return [
                        'id' => $notification->id,
                        'kind' => $kind ?? 'legacy',
                        'legacy_event' => $kind === null ? ($notification->data['event'] ?? null) : null,
                        'status' => $notification->data['status'] ?? null,
                        'order_number' => $notification->data['order_number'] ?? null,
                        'order_type' => $notification->data['order_type'] ?? null,
                        'table_label' => $notification->data['table_label'] ?? null,
                        'created_at' => $notification->created_at?->toIso8601String(),
                        'read' => $notification->read_at !== null,
                        'destination' => $destinations[$notification->id] ?? null,
                        'visual_alert' => $visual,
                        'alert_kind' => $visual && ! $notification->alert_claimed_at ? $inbox->alertKind($user, $notification) : null,
                        'fresh_until' => $inbox->freshUntil($notification)?->toIso8601String(),
                    ] + match ($notification->type) {
                        'account-deletion' => ['account_deletion' => $inbox->accountDeletionNotice($notification)],
                        OrderNotificationService::APPROVAL_NOTICE => ['order_approval' => $inbox->orderApprovalNotice($notification)],
                        default => [],
                    };
                });
                $data['recent'] = $rows->whereIn('id', $previewIds)->values();
                $data['alerts'] = $rows->where('visual_alert', true)->take(24)->values();
                if ($historyPage !== null) {
                    $history = $visible->paginate(20, page: $historyPage)->withPath(route('restaurant.notifications'));
                    $data['history_html'] = view('restaurant.partials.notification-history-records', [
                        'notifications' => $history,
                        'notificationHistoryDestinations' => $inbox->notificationDestinations($user, $history->getCollection()),
                    ])->render();
                }
            }

            return response()->json($data)->header('Cache-Control', 'no-store');
        });
    }

    public function claim(Request $request, string $id, OrderNotificationService $inbox): JsonResponse
    {
        $sound = $inbox->claim($request->user(), $id);

        return response()->json(['claimed' => $sound !== null, 'alert_kind' => $sound])->header('Cache-Control', 'no-store');
    }
}
