<?php

namespace App\Actions\Inventory;

use App\Game\Guild\GuildConflict;
use App\Game\Inventory\WorkshopCatalog;
use App\Models\Guild;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The guild material ledger. Mutations must run inside a transaction that holds the guild row lock,
 * which serializes every change to the guild's balances. Empty balances are removed.
 */
final class MaterialStash
{
    /** @param array<string, int> $quantities material code => quantity */
    public function add(Guild $guild, array $quantities): void
    {
        foreach ($quantities as $code => $quantity) {
            if ($quantity <= 0) {
                continue;
            }
            $stock = $this->stock($guild)->where('material_code', $code);
            if ($stock->increment('quantity', $quantity) === 0) {
                $this->stock($guild)->insert(['guild_id' => $guild->id, 'material_code' => $code, 'quantity' => $quantity]);
            }
        }
    }

    /**
     * @param  array<string, int>  $quantities  material code => quantity
     *
     * @throws GuildConflict when any balance is insufficient; nothing is removed in that case.
     */
    public function remove(Guild $guild, array $quantities, string $reason, string $message): void
    {
        $balances = $this->quantities($guild, array_keys($quantities));
        foreach ($quantities as $code => $quantity) {
            if ($balances->get($code, 0) < $quantity) {
                throw new GuildConflict($reason, $message);
            }
        }
        foreach ($quantities as $code => $quantity) {
            $stock = $this->stock($guild)->where('material_code', $code);
            $balances->get($code) === $quantity ? $stock->delete() : $stock->decrement('quantity', $quantity);
        }
    }

    public function quantity(Guild $guild, string $code): int
    {
        return $this->quantities($guild, [$code])->get($code, 0);
    }

    /**
     * @param  list<string>  $codes
     * @return Collection<string, int>
     */
    public function quantities(Guild $guild, array $codes): Collection
    {
        return $this->stock($guild)->whereIn('material_code', $codes)
            ->pluck('quantity', 'material_code')->map(static fn ($quantity): int => (int) $quantity);
    }

    /** @return Collection<int, object> the stashed materials with their catalog details, in source order */
    public function listing(Guild $guild): Collection
    {
        $processed = array_fill_keys(array_column(WorkshopCatalog::processing(), 'output'), true);

        return $this->stock($guild)->where('quantity', '>', 0)
            ->join('material_definitions', 'material_definitions.code', '=', 'guild_materials.material_code')
            ->orderBy('material_definitions.source_level_min')->orderBy('material_definitions.code')
            ->get(['code', 'name', 'rarity', 'quantity', 'source_level_min', 'source_level_max', 'item_level'])
            ->map(static function (object $material) use ($processed): object {
                $material->kind = isset($processed[$material->code]) ? 'processed' : 'raw';

                return $material;
            });
    }

    private function stock(Guild $guild): Builder
    {
        return DB::table('guild_materials')->where('guild_id', $guild->id);
    }
}
