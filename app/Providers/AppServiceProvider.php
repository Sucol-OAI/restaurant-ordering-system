<?php

namespace App\Providers;

use App\Models\OrderActionRequest;
use App\Services\OrderNotificationService;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as Template;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('layouts.restaurant', function (Template $view): void {
            $user = auth()->user();
            if ($user?->isActiveStaff()) {
                $inbox = app(OrderNotificationService::class);
                $preview = $inbox->visibleTo($user)->limit(5)->get();
                $view->with([
                    'notificationPreview' => $preview,
                    'notificationPreviewDestinations' => $inbox->notificationDestinations($user, $preview),
                    'unreadNotificationCount' => $inbox->visibleTo($user)->reorder()->whereNull('read_at')->count(),
                ]);
                if (OrderActionRequest::canReview($user)) {
                    $view->with('pendingApprovalCount', OrderActionRequest::where('status', 'pending')->count());
                }
            }
        });
    }
}
