<?php

namespace App\Actions\Workshop;

use App\Actions\Guild\TrackAchievements;
use App\Actions\Guild\UpgradeHall;
use App\Actions\Inventory\MaterialStash;
use App\Actions\Notifications\GameNotification;
use App\Actions\Notifications\NotificationSection;
use App\Game\Guild\GuildConflict;
use App\Game\Guild\GuildHall;
use App\Game\Guild\ResearchCatalog;
use App\Game\Inventory\WorkshopCatalog;
use App\Models\Guild;
use App\Models\ItemDefinition;
use App\Models\WorkshopJob;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManageWorkshop
{
    private const BASE_WAITING_LIMIT = 2;

    /** Job kinds that occupy the workshop queue; sigil exchange receipts share the table but not the queue. */
    private const QUEUE_KINDS = ['process', 'forge'];

    private const RECENT_JOBS = 6;

    public function __construct(
        private UpgradeHall $upgrades,
        private TrackAchievements $achievements,
        private MaterialStash $materials,
    ) {}

    /** The workshop screen: recipes up to the hall's level cap, processing options, stock, and the job queue. */
    public function board(Guild $guild, ?int $level, bool $readyOnly): array
    {
        $guild = $this->upgrades->completeDue($guild);
        $this->completeDue($guild);
        $guild->refresh();

        $cap = GuildHall::questCap($guild->hall()->level);
        $level = min($cap, $level ?? $cap);
        $catalog = WorkshopCatalog::materials();
        $processing = WorkshopCatalog::processing();
        $processDiscount = $guild->researchEffect('process_time');
        $forgeDiscount = $guild->researchEffect('forge_time');
        $goldDiscount = $guild->researchEffect('forge_gold');
        $stock = $this->materials->quantities($guild, [...array_keys($catalog), ...array_keys($processing)]);
        $jobs = $this->pendingJobs($guild)->concat($guild->workshopJobs()->whereIn('kind', self::QUEUE_KINDS)
            ->whereNotNull('completed_at')->orderByDesc('completed_at')->orderByDesc('id')->limit(self::RECENT_JOBS)->get());
        $recipes = WorkshopCatalog::recipes($level);
        if ($readyOnly) {
            $recipes = [];
            for ($itemLevel = $cap; $itemLevel >= 1; $itemLevel--) {
                foreach (WorkshopCatalog::recipes($itemLevel) as $recipe) {
                    if ($guild->gold >= ResearchCatalog::adjust($recipe['gold'], -$goldDiscount)
                        && collect($recipe['inputs'])->every(static fn (int $quantity, string $code): bool => $stock->get($code, 0) >= $quantity)) {
                        $recipes[] = $recipe;
                    }
                }
            }
        }

        return [
            'cap' => $cap, 'level' => $level, 'gold' => $guild->gold, 'stock' => (object) $stock->all(),
            'ready_only' => $readyOnly,
            'processing' => array_values(array_map(static fn (array $entry): array => [
                ...$entry, 'minutes' => ResearchCatalog::adjust($entry['minutes'] * 60, -$processDiscount) / 60,
            ], array_filter($processing, static fn (array $entry): bool => $entry['minimum_level'] <= $cap))),
            'batch_sizes' => WorkshopCatalog::BATCH_SIZES,
            'process_input_per_output' => WorkshopCatalog::PROCESS_INPUT_PER_OUTPUT,
            'recipes' => array_values(array_map(static function (array $recipe) use ($catalog, $forgeDiscount, $goldDiscount): array {
                $item = (new ItemDefinition)->forceFill($recipe['item']);
                $inputs = [];
                foreach ($recipe['inputs'] as $code => $quantity) {
                    $inputs[] = ['code' => $code, 'name' => $catalog[$code]['name'], 'quantity' => $quantity];
                }

                return [
                    'code' => $item->code, 'slot' => $item->slot,
                    ...$item->equipmentDetails(),
                    'inputs' => $inputs, 'gold' => ResearchCatalog::adjust($recipe['gold'], -$goldDiscount),
                    'minutes' => ResearchCatalog::adjust($recipe['minutes'] * 60, -$forgeDiscount) / 60,
                ];
            }, $recipes)),
            'waiting_limit' => $this->waitingLimit($guild),
            'jobs' => $jobs->map(static fn (WorkshopJob $job): array => $job->summary())->values(),
        ];
    }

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

    public function activeJob(Guild $guild): ?array
    {
        $this->completeDue($guild);

        return $this->pendingJobs($guild)->first()?->summary();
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
            if ($active !== null && $active->kind !== $kind) {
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
            $job = $guild->workshopJobs()->whereIn('kind', self::QUEUE_KINDS)->findOrFail($id);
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
                $this->materials->add($guild, $job->reserved_cost['materials']);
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
        return $guild->workshopJobs()->whereIn('kind', self::QUEUE_KINDS)->pending()->orderBy('due_at')->orderBy('id')->get();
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
            [$recipe['material'] => WorkshopCatalog::PROCESS_INPUT_PER_OUTPUT * $quantity], 0,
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
        $this->materials->remove($guild, $inputs, 'insufficient_materials', 'The stash is missing ingredients for this recipe.');
        if ($gold > 0) {
            $guild->gold -= $gold;
            $guild->save();
        }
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
                $this->materials->add($guild, [$output['material_code'] => $output['quantity']]);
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
        GameNotification::send($guild, "workshop:{$last->id}", NotificationSection::Workshop,
            $multiple ? 'Workshop Jobs Complete' : ($forged ? 'Equipment Crafted' : 'Materials Processed'),
            $multiple ? $jobs->count().' jobs finished. Their outputs were added to the stash.' : $last->output['name'].' was added to the stash.',
            $forged ? '/inventory' : '/workshop?tab=process');
        $this->achievements->record($guild, 'Workshop');
    }
}
