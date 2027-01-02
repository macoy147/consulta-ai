<?php

namespace App\Providers;

use App\Models\SystemNotification;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\URL;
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
        if ($this->app->isProduction() && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Paginator::useBootstrapFive();
        View::composer('layouts.dashboard', function ($view) {
            $user = auth()->user();
            if (! $user) {
                $view->with([
                    'notificationUnreadCount' => 0,
                    'recentNotifications' => collect(),
                    'notificationInboxRoute' => 'login',
                ]);

                return;
            }

            $visible = SystemNotification::visibleTo($user);
            $view->with([
                'notificationUnreadCount' => (clone $visible)->where('is_read', false)->count(),
                'recentNotifications' => (clone $visible)->latest('delivered_at')->orderByDesc('id')->limit(8)->get(),
                'notificationInboxRoute' => SystemNotification::inboxRoute($user),
            ]);
        });
    }
}
