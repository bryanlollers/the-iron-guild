<?php

namespace Tests\Feature;

use App\Models\Guild;
use App\Models\User;
use ErrorException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Tests\TestCase;

class ScheduledSweepTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_failing_guild_is_reported_and_the_sweep_completes_the_rest(): void
    {
        Exceptions::fake();
        $broken = $this->guildResearching('Broken Watch', 'retired-project');
        $healthy = $this->guildResearching('Iron Watch', 'xp');

        $this->artisan('research:complete')->assertSuccessful();

        Exceptions::assertReported(ErrorException::class);
        $this->assertSame('retired-project', $broken->refresh()->research_project);
        $this->assertNull($healthy->refresh()->research_project);
        $this->assertSame(['xp' => 1], $healthy->research_ranks);
    }

    public function test_sweeps_do_not_overlap(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->keyBy(fn ($event) => trim(str($event->command)->after('artisan')->replace(["'", '"'], '')));

        foreach (['expeditions:recover', 'hall:complete-upgrades', 'workshop:complete-jobs', 'research:complete'] as $command) {
            $this->assertTrue($events[$command]->withoutOverlapping, "$command must not overlap.");
            $this->assertSame(10, $events[$command]->expiresAt, "$command lock must expire after 10 minutes.");
        }
    }

    private function guildResearching(string $name, string $project): Guild
    {
        $guild = User::factory()->create()->guild()->create(['name' => $name]);
        $guild->forceFill(['research_project' => $project, 'research_due_at' => now('UTC')->subMinute()])->save();

        return $guild;
    }
}
