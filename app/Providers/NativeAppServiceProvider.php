<?php

namespace App\Providers;

use Illuminate\Support\Facades\Artisan;
use Native\Desktop\Contracts\ProvidesPhpIni;
use Native\Desktop\Facades\Settings;
use Native\Desktop\Facades\Window;

/**
 * Desktop entry point. NativePHP calls boot() once the Electron shell is up,
 * after it has migrated the local SQLite database for this app version.
 */
class NativeAppServiceProvider implements ProvidesPhpIni
{
    public function boot(): void
    {
        $this->seedCatalogForThisVersion();

        Window::open()
            ->title(config('app.name'))
            ->width(1440)
            ->height(900)
            ->minWidth(1024)
            ->minHeight(700)
            ->rememberState()
            ->hideMenu();
    }

    public function phpIni(): array
    {
        return [];
    }

    /**
     * The quest, raid, item and material catalog lives in the database and
     * the seeder upserts it, so it is safe to run again whenever a new
     * version of the app ships with catalog changes.
     */
    private function seedCatalogForThisVersion(): void
    {
        $version = config('nativephp.version');

        if (Settings::get('catalog_seeded_version') === $version) {
            return;
        }

        Artisan::call('db:seed', ['--force' => true]);

        Settings::set('catalog_seeded_version', $version);
    }
}
