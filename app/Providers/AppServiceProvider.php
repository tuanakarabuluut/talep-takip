<?php

namespace App\Providers;

use App\Models\ApiToken;
use App\Models\ApprovalRule;
use App\Models\User;
use App\Models\WorkRequest;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Geliştirme sırasında N+1 sorgularını ve yazım hatalarını erken yakalar.
        Model::shouldBeStrict(! $this->app->isProduction());

        // API istekleri "Authorization: Bearer tlp_..." başlığıyla tanınır.
        Auth::viaRequest('api-token', function (Request $request) {
            $token = ApiToken::findValid((string) $request->bearerToken());
            $token?->update(['last_used_at' => now()]);
            $request->attributes->set('api_token', $token);

            return $token?->user;
        });

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)
            ->by($request->bearerToken() ? hash('sha256', $request->bearerToken()) : $request->ip()));

        Paginator::defaultView('partials.pagination');

        Gate::define('manage-users', fn (User $user) => $user->isAdmin());
        Gate::define('view-reports', fn (User $user) => $user->isAdmin() || $user->isManager());

        // Onay verebilen herkes yetkisini devredebilir.
        Gate::define('delegate', fn (User $user) => $user->isAdmin() || $user->isManager()
            || ApprovalRule::where('user_id', $user->id)->exists());

        // Menüdeki sayılar
        View::composer(['layouts.app', 'notifications'], function ($view) {
            $user = auth()->user();
            $view->with([
                'awaitingCount' => WorkRequest::query()->awaiting($user)->count(),
                'unreadCount' => $user->unreadNotifications()->count(),
            ]);
        });
    }
}
