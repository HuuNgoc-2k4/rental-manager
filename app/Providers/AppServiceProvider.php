<?php

namespace App\Providers;

use App\Services\Manage\ActionCenterService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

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
        // Gắn số mục chờ duyệt + trung tâm việc cần xử lý (chỉ admin) một lần cho toàn bộ layout.
        View::composer('layouts.app', function ($view) {
            if (!Auth::user()?->isAdmin()) {
                $view->with('pendingApprovalCount', 0)->with('actionCenter', ['total' => 0, 'counts' => [], 'items' => []]);

                return;
            }

            $actionCenter = app(ActionCenterService::class)->getSummary();
            $view->with('pendingApprovalCount', $actionCenter['pending_approvals'])
                ->with('actionCenter', $actionCenter);
        });
    }
}
