<?php

namespace App\Http\Controllers;

use App\Actions\Guild\UpgradeHall;
use App\Actions\Workshop\ExchangeSiegeSigils;
use App\Actions\Workshop\ManageWorkshop;
use App\Game\Combat\CombatResult;
use App\Game\Guild\GuildHall;
use App\Game\Guild\ResearchCatalog;
use App\Game\Inventory\WorkshopCatalog;
use App\Http\Requests\ExchangeSiegeSigilsRequest;
use App\Http\Requests\StartWorkshopJobRequest;
use App\Models\Expedition;
use App\Models\ItemDefinition;
use App\Models\Quest;
use App\Models\WorkshopJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class WorkshopController extends Controller
{
    public function sigilExchange(Request $request, ExchangeSiegeSigils $exchange): JsonResponse
    {
        return response()->json(['data' => $exchange->catalog($request->user()->guild()->firstOrFail())]);
    }

    public function exchangeSigils(ExchangeSiegeSigilsRequest $request, ExchangeSiegeSigils $exchange): JsonResponse
    {
        $result = $exchange->handle($request->user()->guild, $request->validated('item_code'), $request->validated('request_key'));

        return response()->json(['data' => ['balance' => $result['balance'], 'item' => $result['item']]], $result['created'] ? 201 : 200);
    }

    public function materialSources(Request $request, UpgradeHall $upgrades): JsonResponse
    {
        $code = $request->validate(['material' => ['required', 'string', 'max:80']])['material'];
        $guild = $upgrades->completeDue($request->user()->guild()->firstOrFail());
        $catalog = WorkshopCatalog::materials();
        $materials = [$code => $catalog[$code]['name'] ?? $code];
        foreach (WorkshopCatalog::processing() as $recipe) {
            if ($recipe['output'] === $code) {
                $materials[$recipe['material']] = $recipe['name'];
            }
        }
        $cleared = $guild->expeditions()->where('status', Expedition::COMPLETED)->where('outcome', CombatResult::VICTORY)
            ->where('quest_code', 'like', 'raid-%')->pluck('quest_code')->flip();
        $quests = Quest::query()->where(static fn ($query) => $query->whereNull('raid_hall_level')
            ->orWhereIn('raid_hall_level', GuildHall::raidUnlockLevels()))
            ->orderBy('suggested_level')->orderBy('title')->get(['code', 'title', 'suggested_level', 'difficulty', 'raid_hall_level', 'loot_table']);
        $sources = [];
        foreach ($quests as $quest) {
            $drops = array_intersect_key($materials, array_fill_keys(array_column($quest->loot_table['materials'] ?? [], 'code'), true));
            if ($drops === []) {
                continue;
            }
            $normal = $quest->normalRaidCode();
            $raid = $quest->raid_hall_level !== null;
            $sources[] = [
                'code' => $quest->code, 'title' => $quest->title, 'level' => $quest->suggested_level,
                'raid' => $raid, 'mode' => $raid ? ($normal === null ? 'normal' : 'hard') : $quest->difficulty,
                'hall_level' => $quest->requiredHallLevel(), 'needs_normal_clear' => $normal !== null && ! $cleared->has($normal),
                'materials' => array_values($drops),
            ];
        }

        return response()->json(['data' => ['hall_level' => $guild->hall_level, 'sources' => $sources]]);
    }

    public function index(Request $request, ManageWorkshop $workshop, UpgradeHall $upgrades): JsonResponse
    {
        $query = $request->validate([
            'level' => ['sometimes', 'required', 'integer', 'between:1,60'],
            'ready' => ['sometimes', 'boolean'],
        ]);
        $guild = $upgrades->completeDue($request->user()->guild()->firstOrFail());
        $workshop->completeDue($guild);

        $cap = GuildHall::questCap($guild->hall()->level);
        $level = min($cap, (int) ($query['level'] ?? $cap));
        $catalog = WorkshopCatalog::materials();
        $processing = WorkshopCatalog::processing();
        $processDiscount = $guild->researchEffect('process_time');
        $forgeDiscount = $guild->researchEffect('forge_time');
        $goldDiscount = $guild->researchEffect('forge_gold');
        $stock = DB::table('guild_materials')->where('guild_id', $guild->id)->whereIn('material_code', [...array_keys($catalog), ...array_keys($processing)])
            ->pluck('quantity', 'material_code')->map(static fn ($quantity): int => (int) $quantity);
        $jobs = $guild->workshopJobs()->whereIn('kind', ['smelt', 'process', 'forge'])->pending()->orderBy('due_at')->orderBy('id')->get()
            ->concat($guild->workshopJobs()->whereIn('kind', ['smelt', 'process', 'forge'])->whereNotNull('completed_at')->orderByDesc('completed_at')->orderByDesc('id')->limit(6)->get());
        $gold = $guild->refresh()->gold;
        $recipes = WorkshopCatalog::recipes($level);
        if ($query['ready'] ?? false) {
            $recipes = [];
            for ($itemLevel = $cap; $itemLevel >= 1; $itemLevel--) {
                foreach (WorkshopCatalog::recipes($itemLevel) as $recipe) {
                    if ($gold >= ResearchCatalog::adjust($recipe['gold'], -$goldDiscount)
                        && collect($recipe['inputs'])->every(static fn (int $quantity, string $code): bool => $stock->get($code, 0) >= $quantity)) {
                        $recipes[] = $recipe;
                    }
                }
            }
        }

        return response()->json(['data' => [
            'cap' => $cap, 'level' => $level, 'gold' => $gold, 'stock' => (object) $stock->all(),
            'ready_only' => (bool) ($query['ready'] ?? false),
            'processing' => array_values(array_map(static fn (array $entry): array => [
                ...$entry, 'minutes' => ResearchCatalog::adjust($entry['minutes'] * 60, -$processDiscount) / 60,
            ], array_filter($processing, static fn (array $entry): bool => $entry['minimum_level'] <= $cap))),
            'batch_sizes' => WorkshopCatalog::BATCH_SIZES,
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
            'waiting_limit' => $workshop->waitingLimit($guild),
            'jobs' => $jobs->map(static fn (WorkshopJob $job): array => $job->summary())->values(),
        ]]);
    }

    public function cancel(Request $request, string $job, ManageWorkshop $workshop): JsonResponse
    {
        return response()->json(['data' => $workshop->cancel($request->user()->guild, $job)->summary()]);
    }

    public function moveUp(Request $request, string $job, ManageWorkshop $workshop): JsonResponse
    {
        return response()->json(['data' => $workshop->moveUp($request->user()->guild, $job)->summary()]);
    }

    public function store(StartWorkshopJobRequest $request, ManageWorkshop $workshop): JsonResponse
    {
        $job = $workshop->start($request->user()->guild, $request->safe()->except('request_key'), $request->validated('request_key'));

        return response()->json(['data' => $job->summary()], $job->wasRecentlyCreated ? 201 : 200);
    }
}
