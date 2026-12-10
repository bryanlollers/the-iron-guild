<?php

use App\Actions\Guild\ManageResearch;
use App\Actions\Guild\UpgradeHall;
use App\Actions\Roster\RecruitmentBoard;
use App\Actions\Workshop\ManageWorkshop;
use App\Game\Guild\GuildHall;
use App\Models\Guild;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('deploy:check-legacy-expeditions', function (): int {
    $migrations = app('migration.repository');
    if (! Schema::hasTable('expeditions') || ($migrations->repositoryExists()
        && in_array('2026_11_27_052349_require_completed_legacy_expeditions', $migrations->getRan(), true))) {
        return 0;
    }

    $pending = DB::table('expeditions')->where('status', 'pending')->where('ruleset_version', '<', 12)->count();
    if ($pending > 0) {
        $this->error("Wait for $pending legacy expedition(s) to settle on the previous build before deploying.");

        return 1;
    }

    return 0;
})->purpose('Check whether pending legacy expeditions would block deployment');

// Sweep locks expire after this many minutes so a killed run cannot stall its sweep for long.
$sweepLockMinutes = 10;

// Run one guild's completion; report a failure and let the sweep continue with the next guild.
$completeGuild = static function (Guild $guild, callable $complete): void {
    try {
        $complete($guild);
    } catch (Throwable $exception) {
        report($exception);
    }
};

Schedule::command('expeditions:recover')->everyMinute()->withoutOverlapping($sweepLockMinutes);

Artisan::command('hall:complete-upgrades', function (UpgradeHall $upgrade) use ($completeGuild) {
    Guild::query()->where('hall_upgrade_due_at', '<=', now('UTC'))
        ->chunkById(100, fn ($guilds) => $guilds->each(fn (Guild $guild) => $completeGuild($guild, $upgrade->completeDue(...))));
})->purpose('Complete overdue Guild Hall construction');

Schedule::command('hall:complete-upgrades')->everyMinute()->withoutOverlapping($sweepLockMinutes);

Artisan::command('workshop:complete-jobs', function (ManageWorkshop $workshop) use ($completeGuild) {
    Guild::query()->whereHas('workshopJobs', fn ($jobs) => $jobs->pending()->where('due_at', '<=', now('UTC')))
        ->chunkById(100, fn ($guilds) => $guilds->each(fn (Guild $guild) => $completeGuild($guild, $workshop->completeDue(...))));
})->purpose('Finish overdue processing and forging jobs');

Schedule::command('workshop:complete-jobs')->everyMinute()->withoutOverlapping($sweepLockMinutes);

Artisan::command('research:complete', function (ManageResearch $research) use ($completeGuild): void {
    Guild::query()->where('research_due_at', '<=', now('UTC'))
        ->chunkById(100, fn ($guilds) => $guilds->each(fn (Guild $guild) => $completeGuild($guild, $research->completeDue(...))));
})->purpose('Complete overdue guild research');

Schedule::command('research:complete')->everyMinute()->withoutOverlapping($sweepLockMinutes);

Artisan::command('recruitment:refresh-due', function (RecruitmentBoard $recruitment) use ($completeGuild) {
    Guild::query()->where('recruitment_refresh_at', '<=', now('UTC'))
        ->chunkById(100, fn ($guilds) => $guilds->each(fn (Guild $guild) => $completeGuild($guild, $recruitment->completeDue(...))));
})->purpose('Refresh overdue recruitment boards');

Schedule::command('recruitment:refresh-due')->everyMinute()->withoutOverlapping($sweepLockMinutes);

Artisan::command('hall:notify-ready', function (UpgradeHall $upgrade) use ($completeGuild) {
    Guild::query()->whereNull('hall_upgrade_due_at')->where('hall_level', '<', GuildHall::MAX_LEVEL)
        ->chunkById(100, fn ($guilds) => $guilds->each(fn (Guild $guild) => $completeGuild($guild, $upgrade->notifyIfReady(...))));
})->purpose('Notify guilds that qualify for their next Hall upgrade');

Schedule::command('hall:notify-ready')->everyMinute()->withoutOverlapping($sweepLockMinutes);
