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
use App\Http\Requests\EquipItemRequest;
use App\Http\Requests\EquipmentOptionsRequest;
use App\Http\Requests\GearSourcesRequest;
use App\Http\Requests\InventoryPageRequest;
use App\Http\Requests\SalvageEquipmentRequest;
use App\Http\Resources\AdventurerResource;
use App\Http\Resources\InventoryItemResource;
use App\Http\Resources\RosterPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class InventoryController extends Controller
{
    public function previewSalvage(Request $request, SalvageEquipment $equipment, string $id): JsonResponse
    {
        return response()->json(['data' => $equipment->preview($request->user()->guild, $id)]);
    }

    public function salvage(SalvageEquipmentRequest $request, SalvageEquipment $equipment, string $id): JsonResponse
    {
        return response()->json(['data' => $equipment->handle($request->user()->guild, $id, $request->validated('confirmation'))]);
    }

    public function gearSources(GearSourcesRequest $request, FindGearSources $sources, UpgradeHall $upgrades): JsonResponse
    {
        $guild = $upgrades->completeDue($request->user()->guild()->firstOrFail());

        return response()->json(['data' => $sources->handle(
            $guild, $request->level(), $request->validated('slot'), $request->validated('class_code'), $request->validated('rarity'),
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

    public function options(EquipmentOptionsRequest $request, FindEquipmentOptions $options, string $id, string $slot): JsonResponse
    {
        $result = $options->handle($request->user()->guild, $id, $slot, $request->pageNumber());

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
