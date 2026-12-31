<?php

namespace App\Providers;

use App\Integrations\MetaSocial\GraphClient;
use App\Integrations\MetaSocial\Publisher;
use App\Models\Comment;
use App\Models\User;
use App\Policies\CommentPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Discord\Provider as DiscordProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(Publisher::class, GraphClient::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(function (SocialiteWasCalled $event) {
            $event->extendSocialite('discord', DiscordProvider::class);
        });

        $this->registerPermissions();
        $this->registerRateLimiters();
        Gate::policy(Comment::class, CommentPolicy::class);
    }

    /**
     * Register named rate limiters for public and API routes.
     */
    protected function registerRateLimiters(): void
    {
        $byUserOrIp = fn (Request $request): string => $request->user()?->getAuthIdentifier()
            ? 'user:'.$request->user()->getAuthIdentifier()
            : (string) $request->ip();

        RateLimiter::for('forms', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('song-request', fn (Request $request) => Limit::perMinute(5)->by($byUserOrIp($request)));
        RateLimiter::for('comments', fn (Request $request) => Limit::perMinute(10)->by($byUserOrIp($request)));
        RateLimiter::for('comment-actions', fn (Request $request) => Limit::perMinute(30)->by($byUserOrIp($request)));
        RateLimiter::for('interactions', fn (Request $request) => Limit::perMinute(30)->by($byUserOrIp($request)));
        RateLimiter::for('presence', fn (Request $request) => Limit::perMinute(30)->by($byUserOrIp($request)));
        RateLimiter::for('easter-eggs', fn (Request $request) => Limit::perMinute(15)->by($byUserOrIp($request)));
        RateLimiter::for('profile-update', fn (Request $request) => Limit::perMinute(15)->by($byUserOrIp($request)));
        RateLimiter::for('api-external', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('api-stream', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
    }

    /**
     * Register general permissions defined in PermissionSeeder.
     */
    protected function registerPermissions(): void
    {
        $permissions = [
            'dashboard.module.view',
            'warning.module.view',
            'post.module.view',
            'locution.module.view',
            'radio.module.view',
            'podcast.module.view',
            'marketing.module.view',
            'media.module.view',
            'administration.module.view',
            'report.module.view',
            'report.publication.view',
            'report.podcast.view',
            'report.page.view',
            'report.geography.view',
            'trash.module.view',
            'trash.restore',
            'trash.delete',
            'comment.hide',
            'comment.restore',
            'comment.delete',
            'form.submission.list',
            'form.submission.review',
            'locution.start',
            'locution.finish',
            'locution.finish.any',
        ];

        foreach ($permissions as $permission) {
            Gate::define($permission, function (User $user) use ($permission) {
                return $user->hasPermission($permission);
            });
        }
    }
}
