<?php

namespace App\Actions\Expeditions;

use App\Models\Quest;
use Illuminate\Database\Eloquent\Collection;

final class ListQuests
{
    /** @return Collection<int, Quest> */
    public function handle(): Collection
    {
        return Quest::query()->whereNull('raid_hall_level')->with('rewardItem')
            ->orderBy('suggested_level')->orderBy('duration_seconds')->orderBy('code')->get();
    }
}
