# Equipment and Workshop

This reference covers quest equipment, equip rules, and Workshop recipes. See the [quest drop tables](QUEST.md#quests-and-loot-tables) and [material sources](MATERIALS.md) for acquisition details.

## Quest equipment

Each quest rolls one item from its own pool, using the item-level range and rarity odds listed in the [quest catalog](QUEST.md#quests-and-loot-tables). Every region also has named gear sets, starting at the region's first level and then every five levels: Trail sets are Common, Vanguard sets are Uncommon (Rare from level 31), and Relic sets are Rare (Epic from level 31). Lantern March Trail Sword of the Dawn is one example. The Contract Board and Gear Sources tab show each quest's exact item pool.

## Equipment rules

- An adventurer has one Weapon, one Armor, and one Accessory slot. The existing API uses `weapon`, `body`, and `charm`.
- Warriors use swords, warhammers, and heavy armor. Rangers use bows, crossbows, and leather armor. Mages use staves, wands, and cloth armor. Clerics use maces, scepters, and mail. Each class has a dedicated accessory type, and every class can equip charms.
- Quest drops use the catalog minimum equip level. Gear above the holder's level may be stored in the stash.
- Gear grants flat bonuses. Eligible gear also gains a core percentage or flat Speed line from item level 40 and an advanced modifier from item level 50. Each drop creates one independent item instance. Loadout changes remain locked during expeditions. The dispatch snapshot captures effective stats.

## Workshop recipes

The Workshop has a Craft Equipment tab for forging and a Process Materials tab for preparing materials. Guild-forged equipment is made only by the Blacksmith. It uses the same equip-level and class requirements as standard equipment.

### Recipe costs

The highest unlocked quest level is the highest item level the guild can forge. Each recipe uses material from its item-level band. Standard material counts below apply to metal, wood, leather, and cloth. Accessories use processed curios. Gold costs add 3 per item level to the listed amount. For each item level above 20, Rare recipes add another 10 gold, Epic add 20, and Legendary add 30.

| Rarity | First item level | First Guild Hall | Processed material | Refined curio | Raid catalysts | Time | Base gold |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Common | 1 | 1 | 2 | 2 | 0 | 15 min | 15 |
| Uncommon | 1 | 1 | 3 | 3 | 0 | 30 min | 25 |
| Rare | 10 | 3 | 3 | 4 | 1 | 1 hr | 45 |
| Epic | 20 | 9 | 4 | 6 | 2 | 2 hr | 75 |
| Legendary | 60 | 30 | 6 | 10 | 4 | 4 hr | 125 |

Rare and higher recipes use the catalyst from the latest dungeon available when the item's level unlocks. A level-20 Epic sword uses four Fenward Iron Ingots, two Hollow Husk Catalysts, and 135 gold.

Level 3–4 Ember Charms use Cut Ember Shards and favor INT. Level 9–10 Starfall Charms use Polished Starfall Fragments and favor AGI. Both variants use the same stat budget and rarity rules as standard crafted accessories.

### Material processing

| Raw quest material | Processed material | Equipment |
| --- | --- | --- |
| Ore | Ingots | Plate, mail, swords, and maces |
| Timber | Planks | Bows, crossbows, and staves |
| Hide | Leather | Leather armor |
| Fiber or raw cloth | Woven cloth | Robes |

Processing consumes two raw materials per unit in batches of 1, 2, 4, 8, 16, 32, or 64. Processing and forging share one active slot. Workshop Queue research can add waiting slots. The base queue holds two waiting jobs, with up to three more from Workshop Scheduling research. Waiting jobs must match the active job type and can be reordered or cancelled for a refund. Inputs are reserved on acceptance. Completed outputs go into the stash even while the player is offline. See [Crafting Materials](MATERIALS.md) for the quest sources.

Ember Steel also smelts into Embersteel Ingots. Frost Silver also smelts into Starforged Ingots. Both use the same rate and time as the corresponding ore.
