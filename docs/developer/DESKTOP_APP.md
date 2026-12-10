# Build the Windows desktop app

The desktop app is the same Laravel and React game, packaged with [NativePHP for Desktop](https://nativephp.com/docs/desktop). The installer bundles Electron and a PHP runtime, so players don't need Docker, MySQL, or Redis.

## How the desktop app runs

| Docker stack | Desktop app |
|---|---|
| MySQL 8.4 | One SQLite file in the player's app data folder |
| Redis queue and `worker` service | Database queue, with a worker that NativePHP starts (`config/nativephp.php`, `queue_workers`) |
| `scheduler` service | NativePHP runs `schedule:run` every minute while the app is open |
| `migrate` service | NativePHP runs `migrate --force` the first time each app version starts |
| `make deploy-seed` | `NativeAppServiceProvider` seeds the quest catalog the first time each app version starts. The seeder upserts, so it's safe to run again |

The app version comes from `package.json`, so a release that bumps the version also migrates and re-seeds the player's database when they install it. If you rebuild without bumping the version, an existing install won't run new migrations or seeders.

On the desktop, the window, the queue worker, and the scheduler share one SQLite file. `AppServiceProvider` sets WAL mode, a 5 second busy timeout, and `IMMEDIATE` transactions on that connection, so `lockForUpdate()` sections wait for each other instead of failing.

The game only answers requests from its own window. NativePHP blocks other browsers that reach its local port.

## Requirements

Build on Windows, from PowerShell in the project directory.

- **PHP 8.4** on your `PATH`, with the `zip`, `curl`, `mbstring`, `openssl`, `fileinfo`, and `pdo_sqlite` extensions. The installer bundles the same PHP minor version that runs the build, and `composer.lock` needs PHP 8.4 or later.
- **Composer 2**
- **Node.js 22.12+** (22.x) and npm
- A `.env` file. NativePHP copies it into the app after it removes `DB_*`, `MYSQL_*`, `REDIS_*`, and secret keys. Keep `APP_DEBUG=false` and make sure `APP_KEY` is set. The README's quick start creates one.

## Run it in development

```powershell
composer install
npm ci
composer native:dev
```

`composer native:dev` starts the Electron window and Vite together, with hot reload. In development, the game data is stored in `database/nativephp.sqlite`. `php artisan native:migrate:fresh` resets it, then `php artisan native:seed` reloads the catalog.

## Build the installer

```powershell
php artisan native:build win x64
```

The build runs `npm run build` first. The installer is written to `nativephp/electron/dist/`. Run the `.exe` to install the game, which then appears in the Start menu as The Iron Guild.

The installer isn't code-signed. Windows SmartScreen will warn players the first time they run it, and they can choose **More info**, then **Run anyway**. To remove the warning, set up a code-signing certificate or Azure Trusted Signing. The NativePHP docs cover both.

## Known limits

- **Password reset:** the desktop app has no mail delivery, so a reset link goes to the app's log instead of an inbox. Players should remember their password, or you can reset it with `php artisan tinker` in development.
- **Auto-update:** off by default (`NATIVEPHP_UPDATER_ENABLED=false`). To turn it on, publish releases to GitHub and configure the `github` updater provider in `config/nativephp.php`.
- **App icon:** `public/icon.png` and `public/icon.ico` are scaled up from the 128 px guild crest. Replace them with a 512 px or larger original for a sharper icon.
- **Saves:** each Windows user account has its own save. Uninstalling may keep the save in `%APPDATA%`.
