<?php

namespace App\Actions\Workshop;

use App\Actions\Guild\UpgradeHall;
use App\Game\Guild\GuildConflict;
use App\Game\Guild\GuildHall;
use App\Game\Inventory\SiegeEquipment;
use App\Models\Guild;
use App\Models\ItemDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ExchangeSiegeSigils
{
    private const COST = 5;

    private const RECEIPT_KIND = 'exchange';

    public function __construct(private UpgradeHall $upgrades) {}

    public function catalog(Guild $guild): array
    {
        $guild = $this->upgrades->completeDue($guild);
        $this->ensureUnlocked($guild);

        return [
            'balance' => (int) $this->stock($guild)->value('quantity'),
            'cost' => self::COST,
            'items' => array_map(static function (array $definition): array {
                $item = (new ItemDefinition)->forceFill($definition);

                return ['code' => $item->code, 'slot' => $item->slot, 'equipment_type' => $item->equipment_type?->value, ...$item->equipmentDetails()];
            }, SiegeEquipment::exchangeDefinitions()),
        ];
    }

    /** @return array{balance: int, item: array{id: string, code: string, name: string}, created: bool} */
    public function handle(Guild $guild, string $itemCode, string $key): array
    {
        return DB::transaction(function () use ($guild, $itemCode, $key): array {
            $guild = Guild::query()->lockForUpdate()->findOrFail($guild->id);
            $guild = $this->upgrades->completeDue($guild);
            $this->ensureUnlocked($guild);
            $existing = $guild->workshopJobs()->where('request_key', $key)->first();
            $hash = hash('sha256', $itemCode);
            $stock = $this->stock($guild);
            $balance = (int) $stock->value('quantity');
            if ($existing !== null) {
                if ($existing->kind !== self::RECEIPT_KIND || $existing->request_hash !== $hash) {
                    throw new GuildConflict('idempotency_conflict', 'This request key was used for a different assignment.');
                }

                return ['balance' => $balance, 'item' => $existing->output['item'], 'created' => false];
            }

            $definition = array_column(SiegeEquipment::exchangeDefinitions(), null, 'code')[$itemCode] ?? null;
            if ($definition === null) {
                throw ValidationException::withMessages(['item_code' => 'Choose equipment from the Iron Crown Sigil exchange.']);
            }
            if ($balance < self::COST) {
                throw new GuildConflict('insufficient_sigils', 'You need five Iron Crown Sigils for this exchange.');
            }

            $stock->decrement('quantity', self::COST);
            $id = DB::table('inventory_items')->insertGetId([
                'guild_id' => $guild->id,
                'item_code' => $itemCode,
                'slot' => $definition['slot'],
            ]);
            $item = ['id' => (string) $id, 'code' => $itemCode, 'name' => $definition['name']];

            $now = now('UTC');
            $receipt = $guild->workshopJobs()->make([
                'kind' => self::RECEIPT_KIND,
                'request_key' => $key,
                'request_hash' => $hash,
                'output' => ['name' => $item['name'], 'item' => $item],
                'starts_at' => $now,
                'due_at' => $now,
            ]);
            $receipt->completed_at = $now;
            $receipt->save();

            return ['balance' => $balance - self::COST, 'item' => $item, 'created' => true];
        }, 3);
    }

    private function ensureUnlocked(Guild $guild): void
    {
        if ($guild->hall_level < GuildHall::MAX_LEVEL) {
            throw new GuildConflict('sigil_exchange_locked', 'The Iron Crown Sigil exchange unlocks at the maximum Guild Hall level.');
        }
    }

    private function stock(Guild $guild): Builder
    {
        return DB::table('guild_materials')->where('guild_id', $guild->id)->where('material_code', SiegeEquipment::SIGIL_CODE);
    }
}
