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

    public function minimumLevel(): int
    {
        return (int) $this->minimum_level;
    }

    public function effectiveRarity(): string
    {
        if ($this->itemLevel() === SiegeEquipment::ITEM_LEVEL && $this->minimumLevel() === Progression::MAX_LEVEL
            && SiegeEquipment::bonuses($this->code) !== null) {
            return $this->rarity;
        }

        return EquipmentStats::rarity($this->rarity, $this->itemLevel(), $this->minimumLevel(), raid: $this->raid_code !== null);
    }

    /**
     * The SQL form of effectiveRarity() over item_definitions columns, for filtering and sorting in the database.
     * Keep it in step with effectiveRarity() and EquipmentStats::rarity().
     *
     * @return array{0: string, 1: list<string>} the expression and its bindings
     */
    public static function effectiveRaritySql(): array
    {
        $maxLevel = Progression::MAX_LEVEL;
        $raidLevels = EquipmentStats::STANDARD_RAID_MAX_ITEM_LEVEL.', '.EquipmentStats::MAX_RAID_ITEM_LEVEL;
        $siegeLevel = SiegeEquipment::ITEM_LEVEL;
        $siegeCodes = array_column([...SiegeEquipment::definitions(), ...SiegeEquipment::exchangeDefinitions()], 'code');
        $placeholders = implode(', ', array_fill(0, count($siegeCodes), '?'));
        $eligible = "minimum_level = $maxLevel AND (
            COALESCE(item_level, minimum_level) = $maxLevel
            OR (raid_code IS NOT NULL AND item_level IN ($raidLevels))
            OR (item_level = $siegeLevel AND code IN ($placeholders)))";

        return ["CASE WHEN rarity = 'legendary' AND NOT ($eligible) THEN 'epic' ELSE rarity END", $siegeCodes];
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

    public function equipmentDetails(): array
    {
        return [
            'name' => $this->name,
            'rarity' => $this->effectiveRarity(),
            'item_level' => $this->itemLevel(),
            'minimum_level' => $this->minimumLevel(),
            'raid_code' => $this->raid_code,
            'allowed_classes' => array_map(static fn (AdventurerClass $class): string => $class->value, $this->equipment_type?->classes() ?? []),
            'combat_bonuses' => $this->combatBonuses(),
        ];
    }
}
