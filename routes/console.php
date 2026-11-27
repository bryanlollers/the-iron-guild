<?php

use App\Actions\Guild\ManageResearch;
use App\Actions\Guild\UpgradeHall;
use App\Actions\Workshop\ManageWorkshop;
use App\Models\Guild;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('expeditions:recover')->everyMinute();

Artisan::command('hall:complete-upgrades', function (UpgradeHall $upgrade) {
    Guild::query()->where('hall_upgrade_due_at', '<=', now('UTC'))
        ->chunkById(100, fn ($guilds) => $guilds->each(fn (Guild $guild) => $upgrade->completeDue($guild)));
})->purpose('Complete overdue Guild Hall construction');

Schedule::command('hall:complete-upgrades')->everyMinute();

Artisan::command('workshop:complete-jobs', function (ManageWorkshop $workshop) {
    Guild::query()->whereHas('workshopJobs', fn ($jobs) => $jobs->pending()->where('due_at', '<=', now('UTC')))
        ->chunkById(100, fn ($guilds) => $guilds->each(fn (Guild $guild) => $workshop->completeDue($guild)));
})->purpose('Finish overdue processing and forging jobs');

Schedule::command('workshop:complete-jobs')->everyMinute();

Artisan::command('research:complete', function (ManageResearch $research): void {
    Guild::query()->where('research_due_at', '<=', now('UTC'))
        ->chunkById(100, fn ($guilds) => $guilds->each(fn (Guild $guild) => $research->completeDue($guild)));
})->purpose('Complete overdue guild research');

Schedule::command('research:complete')->everyMinute();
