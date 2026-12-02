<?php

namespace App\Http\Controllers;

use App\Actions\Guild\UpgradeHall;
use App\Actions\Inventory\AutoEquip;
use App\Actions\Inventory\ChangeEquipment;
use App\Actions\Inventory\FindEquipmentOptions;
use App\Actions\Inventory\FindGearSources;
use App\Actions\Inventory\ListInventory;
use App\Actions\Inventory\MaterialStash;
use App\Actions\Inventory\SalvageEquipment;
use App\Game\Inventory\EquipmentSlot;
use App\Game\Inventory\EquipmentStats;
use App\Game\Inventory\SiegeEquipment;
use App\Game\Roster\AdventurerClass;
use App\Http\Requests\EquipItemRequest;
use App\Http\Requests\InventoryPageRequest;
use App\Http\Resources\AdventurerResource;
use App\Http\Resources\InventoryItemResource;
use App\Http\Resources\RosterPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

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
            'slot' => ['sometimes', 'required', Rule::enum(EquipmentSlot::class)],
            'class_code' => ['sometimes', 'required', Rule::enum(AdventurerClass::class)],
            'rarity' => ['sometimes', 'required', Rule::in(EquipmentStats::rarities())],
        ]);
        $guild = $upgrades->completeDue($request->user()->guild()->firstOrFail());

        return response()->json(['data' => $sources->handle(
            $guild, (int) $input['level'], $input['slot'] ?? null, $input['class_code'] ?? null, $input['rarity'] ?? null,
        )]);
    }

    public function materials(Request $request, MaterialStash $materials): JsonResponse
    {
        return response()->json(['data' => $materials->listing($request->user()->guild)]);
    }

    public function index(InventoryPageRequest $request, ListInventory $inventory): JsonResponse
    {
        $page = $inventory->handle(
            $request->user()->guild,
            $request->safe()->only(['location', 'slot', 'class_code', 'rarity', 'adventurer_id']),
            $request->pageSize(),
            $request->pageCursor(),
        );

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
