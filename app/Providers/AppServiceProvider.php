<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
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
        ResetPassword::createUrlUsing(static fn (User $user, string $token): string => rtrim(config('app.url'), '/')
            .route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], absolute: false));

        if (config('nativephp-internal.running')) {
            $this->app->booted($this->configureDesktopDatabase(...));
        }
    }

    /**
     * In the desktop app, the window, the queue worker and the scheduler share
     * one SQLite file. Take the write lock when a transaction begins so that
     * lockForUpdate() sections wait their turn instead of failing as busy.
     */
    private function configureDesktopDatabase(): void
    {
        config(['database.connections.nativephp' => [
            ...config('database.connections.nativephp'),
            'busy_timeout' => 5000,
            'journal_mode' => 'wal',
            'transaction_mode' => 'IMMEDIATE',
        ]]);

        DB::purge('nativephp');
    }
}
