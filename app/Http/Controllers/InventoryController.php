<?php

namespace App\Http\Controllers;

use App\Actions\Guild\UpgradeHall;
use App\Actions\Inventory\AutoEquip;
use App\Actions\Inventory\ChangeEquipment;
use App\Actions\Inventory\FindEquipmentOptions;
use App\Actions\Inventory\FindGearSources;
use App\Actions\Inventory\SalvageEquipment;
use App\Game\Inventory\EquipmentStats;
use App\Game\Inventory\EquipmentType;
use App\Game\Inventory\SiegeEquipment;
use App\Game\Inventory\WorkshopCatalog;
use App\Game\Roster\AdventurerClass;
use App\Game\Roster\Progression;
use App\Http\Requests\EquipItemRequest;
use App\Http\Requests\InventoryPageRequest;
use App\Http\Resources\AdventurerResource;
use App\Http\Resources\InventoryItemResource;
use App\Http\Resources\RosterPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    public function previewSalvage(Request $request, SalvageEquipment $equipment, string $id): JsonResponse
    {
        return response()->json(['data' => $equipment->preview($request->user()->guild, $id)]);
    }

    public function salvage(Request $request, SalvageEquipment $equipment, string $id): JsonResponse
    {
        $input = $request->validate(['confirmation' => ['nullable', 'string']]);

        return response()->json(['data' => $equipment->handle($request->user()->guild, $id, $input['confirmation'] ?? null)]);
    }

    public function gearSources(Request $request, FindGearSources $sources, UpgradeHall $upgrades): JsonResponse
    {
        $input = $request->validate([
            'level' => [
                'required',
                'integer',
                'between:1,'.max(
                    EquipmentStats::MAX_RAID_ITEM_LEVEL,
                    SiegeEquipment::ITEM_LEVEL
                ),
            ],
            'slot' => ['sometimes', 'required', 'in:weapon,body,charm'],
            'class_code' => ['sometimes', 'required', 'in:warrior,ranger,mage,cleric'],
            'rarity' => ['sometimes', 'required', 'in:common,uncommon,rare,epic,legendary'],
        ]);
        $guild = $upgrades->completeDue($request->user()->guild()->firstOrFail());

        return response()->json(['data' => $sources->handle(
            $guild, (int) $input['level'], $input['slot'] ?? null, $input['class_code'] ?? null, $input['rarity'] ?? null,
        )]);
    }

    public function materials(Request $request): JsonResponse
    {
        $processed = array_fill_keys(array_column(WorkshopCatalog::processing(), 'output'), true);
        $materials = DB::table('guild_materials')->where('guild_id', $request->user()->guild->id)
            ->where('quantity', '>', 0)
            ->join('material_definitions', 'material_definitions.code', '=', 'guild_materials.material_code')
            ->orderBy('material_definitions.source_level_min')->orderBy('material_definitions.code')
            ->get(['code', 'name', 'rarity', 'quantity', 'source_level_min', 'source_level_max', 'item_level'])
            ->map(static function (object $material) use ($processed): object {
                $material->kind = isset($processed[$material->code]) ? 'processed' : 'raw';

                return $material;
            });

        return response()->json(['data' => $materials]);
    }

    public function index(InventoryPageRequest $request, ChangeEquipment $equipment): JsonResponse
    {
        $guild = $request->user()->guild;
        $query = $guild->inventoryItems()->with(['definition', 'wearer:id,name']);
        match ($request->validated('location')) {
            'stash' => $query->whereNull('equipped_adventurer_id'),
            'equipped' => $query->whereNotNull('equipped_adventurer_id'),
            default => null,
        };
        if (($slot = $request->validated('slot')) !== null) {
            $query->whereIn('slot', $slot === 'charm' ? ['charm', 'accessory'] : [$slot]);
        }
        if (($classCode = $request->validated('class_code')) !== null) {
            $class = AdventurerClass::from($classCode);
            $types = array_filter(EquipmentType::cases(), static fn (EquipmentType $type): bool => in_array($class, $type->classes(), true));
            $query->whereHas('definition', static fn ($definition) => $definition->whereIn('equipment_type', array_column($types, 'value')));
        }
        $maxLevel = Progression::MAX_LEVEL;
        $standardRaidMaxLevel = EquipmentStats::STANDARD_RAID_MAX_ITEM_LEVEL;
        $raidMaxLevel = EquipmentStats::MAX_RAID_ITEM_LEVEL;
        $siegeLevel = SiegeEquipment::ITEM_LEVEL;
        $siegeCodes = array_column([...SiegeEquipment::definitions(), ...SiegeEquipment::exchangeDefinitions()], 'code');
        $siegePlaceholders = implode(', ', array_fill(0, count($siegeCodes), '?'));
        $legendaryEligible = "minimum_level = $maxLevel AND (
            COALESCE(item_level, minimum_level) = $maxLevel
            OR (raid_code IS NOT NULL AND item_level IN ($standardRaidMaxLevel, $raidMaxLevel))
            OR (item_level = $siegeLevel AND code IN ($siegePlaceholders)))";
        if (($rarity = $request->validated('rarity')) !== null) {
            $query->whereHas('definition', static fn ($definition) => $definition->whereRaw(
                "CASE WHEN rarity = 'legendary' AND NOT ($legendaryEligible) THEN 'epic' ELSE rarity END = ?",
                [...$siegeCodes, $rarity],
            ));
        }
        $adventurerId = $request->validated('adventurer_id');
        if ($adventurerId === null) {
            $catalogOrder = DB::table('item_definitions')->select('code')
                ->selectRaw('COALESCE(item_level, minimum_level) AS sort_item_level')
                ->selectRaw("CASE rarity
                    WHEN 'legendary' THEN CASE WHEN $legendaryEligible THEN 5 ELSE 4 END
                    WHEN 'epic' THEN 4
                    WHEN 'rare' THEN 3
                    WHEN 'uncommon' THEN 2
                    ELSE 1
                END AS sort_rarity", $siegeCodes);
            $query->joinSub($catalogOrder, 'inventory_catalog', 'inventory_catalog.code', '=', 'inventory_items.item_code')
                ->select('inventory_items.*', 'sort_item_level', 'sort_rarity')
                ->orderByDesc('sort_item_level')->orderByDesc('sort_rarity');
        }
        $page = $query->orderBy('id')->cursorPaginate($request->pageSize(), cursor: $request->pageCursor());
        if ($adventurerId !== null) {
            $adventurer = $guild->adventurers()->with('equipment.definition')->findOrFail($adventurerId);
            $currentPower = $adventurer->combatPower();
            foreach ($page->items() as $item) {
                $item->setAttribute('combat_power_preview', $equipment->previewStashItem($adventurer, $item, $currentPower));
            }
        }

        return RosterPage::response($page, InventoryItemResource::collection($page->items()));
    }

    public function preview(EquipItemRequest $request, ChangeEquipment $equipment, string $id, string $slot): JsonResponse
    {
        return response()->json(['data' => $equipment->preview(
            $request->user()->guild, $id, $slot, $request->validated('item_id'), $request->boolean('details'),
        )]);
    }

    public function options(Request $request, FindEquipmentOptions $options, string $id, string $slot): JsonResponse
    {
        $input = $request->validate(['page' => ['sometimes', 'required', 'integer', 'between:1,1000000']]);
        $result = $options->handle($request->user()->guild, $id, $slot, (int) ($input['page'] ?? 1));

        return response()->json(['data' => [
            'items' => InventoryItemResource::collection($result['items']),
            'next_page' => $result['next_page'],
        ]]);
    }

    public function equip(EquipItemRequest $request, ChangeEquipment $equipment, string $id, string $slot): AdventurerResource
    {
        return new AdventurerResource($equipment->handle($request->user()->guild, $id, $slot, $request->validated('item_id')));
    }

    public function unequip(Request $request, ChangeEquipment $equipment, string $id, string $slot): Response
    {
        $equipment->handle($request->user()->guild, $id, $slot, null);

        return response()->noContent();
    }

    public function unequipAll(Request $request, ChangeEquipment $equipment): JsonResponse
    {
        return response()->json(['data' => $equipment->unequipAll($request->user()->guild)]);
    }

    public function previewAutoEquip(Request $request, AutoEquip $equipment): JsonResponse
    {
        return response()->json(['data' => $equipment->preview($request->user()->guild)]);
    }

    public function autoEquip(Request $request, AutoEquip $equipment): JsonResponse
    {
        return response()->json(['data' => $equipment->handle($request->user()->guild)]);
    }
}
