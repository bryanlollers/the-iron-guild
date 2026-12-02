<?php

namespace App\Models;

use App\Game\Combat\CombatPower;
use App\Game\Guild\GuildHall;
use App\Game\Roster\AdventurerClass;
use App\Game\Roster\CharacterAttributes;
use App\Game\Roster\Progression;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

#[Fillable(['name', 'class_code'])]
class Adventurer extends Model
{
    use SoftDeletes;

    protected $attributes = ['xp' => 0];

    protected function casts(): array
    {
        return ['class_code' => AdventurerClass::class, 'trait_codes' => 'array', 'recovering_until' => 'immutable_datetime', 'special_recruit' => 'boolean'];
    }

    public function recoveryDeadline(): ?CarbonImmutable
    {
        return $this->recovering_until?->isFuture() ? $this->recovering_until : null;
    }

    /** Adds `busy`: the adventurer belongs to a party with a pending expedition. */
    public function scopeWithBusy(Builder $query): Builder
    {
        return $query->withExists(['parties as busy' => fn ($parties) => $parties->has('pendingExpeditions')]);
    }

    public function guild(): BelongsTo
    {
        return $this->belongsTo(Guild::class);
    }

    public function parties(): BelongsToMany
    {
        return $this->belongsToMany(Party::class, 'party_members');
    }

    public function equipment(): HasMany
    {
        return $this->hasMany(InventoryItem::class, 'equipped_adventurer_id');
    }

    public function effectiveStats(): array
    {
        $stats = $this->class_code->statsAtLevel($this->level(), $this->trait_codes ?? []);
        foreach ($this->equipment as $item) {
            foreach ($item->bonuses() as $stat => $amount) {
                $stats[$stat] += $amount;
            }
        }

        return $stats;
    }

    public function level(): int
    {
        return min($this->levelCap(), Progression::levelForXp($this->xp));
    }

    public function levelCap(): int
    {
        return GuildHall::questCap($this->guild->hall()->level);
    }

    public function combatPower(?array $profile = null, ?Collection $equipment = null): int
    {
        return $this->combatPowerBreakdown($profile, $equipment)['combat_power'];
    }

    /** @return array{general_combat_power: int, combat_stat_bonus: float, combat_power: int} */
    public function combatPowerBreakdown(?array $profile = null, ?Collection $equipment = null): array
    {
        $equipment ??= $this->equipment;
        $profile ??= $this->combatProfile($equipment->map(static fn (InventoryItem $item): array => $item->definition->combatBonuses())->all());
        $equipmentPoints = $equipment->sum(static fn (InventoryItem $item): int => CombatPower::equipmentContribution(
            $item->definition->itemLevel(), $item->definition->effectiveRarity(),
        ));

        return CombatPower::breakdown($this->level(), $profile['non_equipment_attribute_points'], $equipmentPoints, $profile['derived']);
    }

    public function combatProfile(?array $equipment = null): array
    {
        return CharacterAttributes::profile(
            $this->class_code,
            $this->level(),
            $this->trait_codes ?? [],
            $equipment ?? $this->equipment->map(static fn ($item): array => $item->definition->combatBonuses())->all(),
            research: $this->guild->combatResearch(),
            specialRecruit: (bool) $this->special_recruit,
            turnBased: true,
        );
    }
}
