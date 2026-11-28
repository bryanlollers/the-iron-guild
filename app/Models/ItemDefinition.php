<?php

namespace App\Models;

use App\Game\Inventory\EquipmentStats;
use App\Game\Inventory\EquipmentType;
use App\Game\Inventory\SiegeEquipment;
use App\Game\Roster\AdventurerClass;
use App\Game\Roster\Progression;
use Illuminate\Database\Eloquent\Model;

class ItemDefinition extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['equipment_type' => EquipmentType::class];
    }

    public function itemLevel(): int
    {
        return (int) ($this->item_level ?? $this->minimum_level);
    }

    public function effectiveRarity(): string
    {
        if ($this->itemLevel() === SiegeEquipment::ITEM_LEVEL && (int) $this->minimum_level === Progression::MAX_LEVEL
            && SiegeEquipment::bonuses($this->code) !== null) {
            return $this->rarity;
        }

        return EquipmentStats::rarity($this->rarity, $this->itemLevel(), (int) $this->minimum_level, raid: $this->raid_code !== null);
    }

    public function combatBonuses(): array
    {
        if ($this->itemLevel() === SiegeEquipment::ITEM_LEVEL && ($bonuses = SiegeEquipment::bonuses($this->code)) !== null) {
            return $bonuses;
        }

        $crafted = str_starts_with($this->code, 'forge-');
        $charmFocus = match (true) {
            $crafted && str_ends_with($this->code, '-ember-charm') => 'int',
            $crafted && str_ends_with($this->code, '-starfall-charm') => 'agi',
            default => null,
        };

        return EquipmentStats::calculate(
            $this->itemLevel(),
            $this->effectiveRarity(),
            $this->slot,
            $this->equipment_type,
            raid: $this->raid_code !== null,
            crafted: $crafted,
            charmFocus: $charmFocus,
            itemCode: $this->code,
        );
    }

    public function equipmentDetails(bool $legacyEligibility = false): array
    {
        $rarity = $this->effectiveRarity();

        return [
            'name' => $this->name,
            'rarity' => $rarity,
            'item_level' => $this->itemLevel(),
            'minimum_level' => $legacyEligibility && $rarity !== 'legendary' ? 1 : (int) $this->minimum_level,
            'raid_code' => $this->raid_code,
            'allowed_classes' => array_map(static fn (AdventurerClass $class): string => $class->value, $this->equipment_type?->classes() ?? []),
            'combat_bonuses' => $this->combatBonuses(),
        ];
    }
}
