<?php

namespace App\Actions\Workshop;

use App\Actions\Guild\GuildNotifications;
use App\Actions\Guild\TrackAchievements;
use App\Actions\Guild\UpgradeHall;
use App\Game\Guild\GuildConflict;
use App\Game\Guild\GuildHall;
use App\Game\Guild\ResearchCatalog;
use App\Game\Inventory\WorkshopCatalog;
use App\Models\Guild;
use App\Models\WorkshopJob;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManageWorkshop
{
    private const BASE_WAITING_LIMIT = 2;

    public function __construct(private UpgradeHall $upgrades, private TrackAchievements $achievements) {}

    public function waitingLimit(Guild $guild): int
    {
        return self::BASE_WAITING_LIMIT + $guild->researchEffect('workshop_queue');
    }

    public function completeDue(Guild $guild): void
    {
        if (! $guild->workshopJobs()->pending()->where('due_at', '<=', now('UTC'))->exists()) {
            return;
        }

        DB::transaction(function () use ($guild): void {
            $guild = Guild::query()->lockForUpdate()->findOrFail($guild->id);
            $this->settleLocked($guild);
        }, 3);
    }

    public function start(Guild $guild, array $request, string $key): WorkshopJob
    {
        $hash = hash('sha256', json_encode($request, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($guild, $request, $key, $hash): WorkshopJob {
            $guild = Guild::query()->lockForUpdate()->findOrFail($guild->id);
            $existing = $guild->workshopJobs()->where('request_key', $key)->first();
            if ($existing !== null) {
                if ($existing->request_hash !== $hash) {
                    throw new GuildConflict('idempotency_conflict', 'This request key was used for a different assignment.');
                }

                return $existing;
            }

            $guild = $this->upgrades->completeDue($guild);
            $this->settleLocked($guild);
            $kind = $request['kind'];
            $jobs = $this->pendingJobs($guild);
            $active = $jobs->first();
            if ($active !== null && ($active->kind === 'smelt' ? 'process' : $active->kind) !== $kind) {
                throw new GuildConflict('workshop_busy', 'Finish the current workshop queue before switching between crafting and processing.');
            }
            if ($jobs->count() >= 1 + $this->waitingLimit($guild)) {
                throw new GuildConflict('workshop_queue_full', 'The workshop queue is full.');
            }

            [$output, $seconds, $inputs, $gold] = match ($kind) {
                'process' => $this->process($guild, $request),
                'forge' => $this->forge($guild, $request),
            };

            $this->consume($guild, $inputs, $gold);
            $startsAt = $jobs->last()?->due_at ?? now('UTC')->toImmutable();

            return $guild->workshopJobs()->create([
                'kind' => $kind,
                'request_key' => $key, 'request_hash' => $hash, 'output' => $output,
                'starts_at' => $startsAt, 'due_at' => $startsAt->addSeconds($seconds),
                'reserved_cost' => ['materials' => $inputs, 'gold' => $gold],
            ]);
        }, 3);
    }

    public function cancel(Guild $guild, string $id): WorkshopJob
    {
        return $this->changeQueue($guild, $id, cancel: true);
    }

    public function moveUp(Guild $guild, string $id): WorkshopJob
    {
        return $this->changeQueue($guild, $id, cancel: false);
    }

    private function changeQueue(Guild $guild, string $id, bool $cancel): WorkshopJob
    {
        return DB::transaction(function () use ($guild, $id, $cancel): WorkshopJob {
            $guild = Guild::query()->lockForUpdate()->findOrFail($guild->id);
            $this->settleLocked($guild);
            $job = $guild->workshopJobs()->whereIn('kind', ['smelt', 'process', 'forge'])->findOrFail($id);
            if ($cancel && $job->cancelled_at !== null) {
                return $job;
            }

            $jobs = $this->pendingJobs($guild);
            $active = $jobs->shift();
            $index = $jobs->search(static fn (WorkshopJob $waiting): bool => $waiting->is($job));
            if ($index === false || ! $job->starts_at?->isFuture()) {
                throw new GuildConflict('workshop_job_locked', 'Only waiting jobs can be changed.');
            }
            if ($cancel) {
                foreach ($job->reserved_cost['materials'] as $material => $quantity) {
                    $this->addMaterial($guild, $material, $quantity);
                }
                if ($job->reserved_cost['gold'] > 0) {
                    $guild->gold += $job->reserved_cost['gold'];
                    $guild->save();
                }
                $job->cancelled_at = now('UTC');
                $job->save();
                $jobs->forget($index);
            } elseif ($index > 0) {
                [$jobs[$index - 1], $jobs[$index]] = [$jobs[$index], $jobs[$index - 1]];
            }

            $startsAt = $active->due_at;
            foreach ($jobs as $waiting) {
                $seconds = $waiting->due_at->getTimestamp() - $waiting->starts_at->getTimestamp();
                $waiting->starts_at = $startsAt;
                $waiting->due_at = $startsAt = $startsAt->addSeconds($seconds);
                $waiting->save();
            }

            return $job->refresh();
        }, 3);
    }

    /** @return Collection<int, WorkshopJob> */
    private function pendingJobs(Guild $guild): Collection
    {
        return $guild->workshopJobs()->whereIn('kind', ['smelt', 'process', 'forge'])->pending()->orderBy('due_at')->orderBy('id')->get();
    }

    private function process(Guild $guild, array $request): array
    {
        $recipe = WorkshopCatalog::processing()[$request['material']];
        if ($recipe['minimum_level'] > GuildHall::questCap($guild->hall()->level)) {
            throw new GuildConflict('processing_locked', 'Upgrade the Guild Hall before processing this material.');
        }
        $quantity = (int) $request['quantity'];

        return [
            ['material_code' => $recipe['output'], 'name' => $recipe['output_name'], 'quantity' => $quantity],
            ResearchCatalog::adjust($recipe['minutes'] * 60, -$guild->researchEffect('process_time')) * $quantity,
            [$recipe['material'] => 2 * $quantity], 0,
        ];
    }

    private function forge(Guild $guild, array $request): array
    {
        $level = (int) $request['item_level'];
        if ($level > GuildHall::questCap($guild->hall()->level)) {
            throw new GuildConflict('recipe_locked', 'Upgrade the Guild Hall before forging at this item level.');
        }

        $recipe = WorkshopCatalog::recipes($level)[$request['recipe']] ?? null;
        if ($recipe === null) {
            throw ValidationException::withMessages(['recipe' => 'Choose a Blacksmith recipe at this item level.']);
        }

        return [
            ['name' => $recipe['item']['name'], 'item' => $recipe['item']],
            ResearchCatalog::adjust($recipe['minutes'] * 60, -$guild->researchEffect('forge_time')),
            $recipe['inputs'], ResearchCatalog::adjust($recipe['gold'], -$guild->researchEffect('forge_gold')),
        ];
    }

    private function consume(Guild $guild, array $inputs, int $gold): void
    {
        if ($guild->gold < $gold) {
            throw new GuildConflict('insufficient_gold', 'The guild cannot afford this recipe.');
        }
        $materials = DB::table('guild_materials')->where('guild_id', $guild->id);
        $stock = (clone $materials)->whereIn('material_code', array_keys($inputs))->pluck('quantity', 'material_code');
        foreach ($inputs as $code => $quantity) {
            if (($stock[$code] ?? 0) < $quantity) {
                throw new GuildConflict('insufficient_materials', 'The stash is missing ingredients for this recipe.');
            }
        }
        foreach ($inputs as $code => $quantity) {
            if ((int) $stock[$code] === $quantity) {
                (clone $materials)->where('material_code', $code)->delete();
            } else {
                (clone $materials)->where('material_code', $code)->decrement('quantity', $quantity);
            }
        }
        if ($gold > 0) {
            $guild->gold -= $gold;
            $guild->save();
        }
    }

    private function addMaterial(Guild $guild, string $material, int $quantity): void
    {
        $key = ['guild_id' => $guild->id, 'material_code' => $material];
        $stock = DB::table('guild_materials')->where($key)->value('quantity') ?? 0;
        DB::table('guild_materials')->updateOrInsert($key, ['quantity' => $stock + $quantity]);
    }

    private function settleLocked(Guild $guild): void
    {
        $now = now('UTC');
        $jobs = $guild->workshopJobs()->pending()->where('due_at', '<=', $now)->orderBy('due_at')->orderBy('id')->get();
        foreach ($jobs as $job) {
            $output = $job->output;
            if (isset($output['item'])) {
                $item = $output['item'];
                DB::table('item_definitions')->upsert([$item], ['code'], ['code']);
                DB::table('inventory_items')->insert(['guild_id' => $guild->id, 'item_code' => $item['code'], 'slot' => $item['slot']]);
            } else {
                $this->addMaterial($guild, $output['material_code'], $output['quantity']);
            }
            $job->completed_at = $now;
            $job->save();
        }
        if ($jobs->isEmpty()) {
            return;
        }

        $last = $jobs->last();
        $forged = $last->kind === 'forge';
        $multiple = $jobs->count() > 1;
        GuildNotifications::send($guild, "workshop:{$last->id}", 'workshop',
            $multiple ? 'Workshop Jobs Complete' : ($forged ? 'Equipment Crafted' : 'Materials Processed'),
            $multiple ? $jobs->count().' jobs finished. Their outputs were added to the stash.' : $last->output['name'].' was added to the stash.',
            $forged ? '/inventory' : '/workshop?tab=process');
        $this->achievements->board($guild, 'Workshop');
    }
}
