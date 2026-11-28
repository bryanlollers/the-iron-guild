<?php

namespace App\Http\Controllers;

use App\Actions\Guild\UpgradeHall;
use App\Game\Combat\CombatResult;
use App\Game\Guild\GuildHall;
use App\Game\SiegeCatalog;
use App\Http\Resources\QuestResource;
use App\Models\Expedition;
use App\Models\Quest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class QuestController extends Controller
{
    public function siege(): QuestResource
    {
        return new QuestResource(Quest::query()->findOrFail(SiegeCatalog::CODE));
    }

    public function raids(Request $request, UpgradeHall $upgrades): AnonymousResourceCollection
    {
        $guild = $upgrades->completeDue($request->user()->guild()->firstOrFail());

        $hard = $request->query('mode') === 'hard';
        if ($hard && $guild->hall()->level < GuildHall::MAX_LEVEL) {
            return QuestResource::collection([]);
        }
        $raids = Quest::query()->with('rewardItem')
            ->where('code', '<>', SiegeCatalog::CODE)
            ->where('code', $hard ? 'like' : 'not like', '%-hard')
            ->whereIn('raid_hall_level', GuildHall::raidUnlockLevels())
            ->where('raid_hall_level', '<=', $guild->hall()->level)
            ->orderByDesc('suggested_level')->orderByDesc('raid_hall_level')->get();

        if ($hard) {
            $cleared = $guild->expeditions()->where('status', Expedition::COMPLETED)
                ->where('outcome', CombatResult::VICTORY)->distinct()
                ->whereIn('quest_code', $raids->map->normalRaidCode()->all())->pluck('quest_code')->flip();
            foreach ($raids as $raid) {
                $raid->setAttribute('normal_cleared', $cleared->has($raid->normalRaidCode()));
            }
        }

        return QuestResource::collection($raids);
    }

    public function index(): AnonymousResourceCollection
    {
        return QuestResource::collection(
            Quest::query()->whereNull('raid_hall_level')->with('rewardItem')->orderBy('suggested_level')->orderBy('duration_seconds')->orderBy('code')->get()
        );
    }
}
