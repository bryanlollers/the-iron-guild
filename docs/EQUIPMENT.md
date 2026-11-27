# Equipment and Workshop

This reference covers quest equipment, equip rules, and Workshop recipes. See the [quest drop tables](QUEST.md#quests-and-loot-tables) and [material sources](MATERIALS.md) for acquisition details.

## Named early quest equipment

| Item code | Item | Equip level | Rarity | Slot | Type | Class | Bonuses |
| --- | --- | --- | --- | --- | --- | --- | --- |
| iron-sidearm | Iron Sidearm | 1 | Common | Weapon | Sword | Warrior | +2 STR, +7 Weapon Damage |
| padded-coat | Padded Coat | 1 | Common | Armor | Leather | Ranger | +3 DEX, +3 Defense |
| apprentice-staff | Apprentice Staff | 1 | Common | Weapon | Staff | Mage | +2 INT, +7 Weapon Damage |
| pilgrim-mail | Pilgrim Mail | 1 | Common | Armor | Mail | Cleric | +3 INT, +3 Defense, +2 Magic Defense |
| ashwood-charm | Ashwood Charm | 1 | Common | Accessory | Charm | All | +4 VIT, +1 HP |
| tempered-sidearm | Tempered Sidearm | 3 | Uncommon | Weapon | Sword | Warrior | +3 STR, +10 Weapon Damage |
| warden-crossbow | Warden Crossbow | 3 | Uncommon | Weapon | Crossbow | Ranger | +3 DEX, +10 Weapon Damage |
| emberweave-robe | Emberweave Robe | 3 | Uncommon | Armor | Cloth | Mage | +4 INT, +2 Defense, +3 Magic Defense, +2 HP |
| ringmail | Ringmail | 3 | Uncommon | Armor | Mail | Cleric | +4 INT, +5 Defense, +3 Magic Defense, +1 HP |
| gravesilk-charm | Gravesilk Charm | 3 | Uncommon | Accessory | Charm | All | +5 VIT, +3 HP |
| cinderplate-harness | Cinderplate Harness | 5 | Rare | Armor | Heavy | Warrior | +4 VIT, +2 STR, +7 Defense, +2 HP |
| frostreed-bow | Frostreed Bow | 5 | Rare | Weapon | Bow | Ranger | +3 DEX, +1 AGI, +12 Weapon Damage |
| rimeweave-robe | Rimeweave Robe | 5 | Rare | Armor | Cloth | Mage | +4 INT, +2 AGI, +3 Defense, +4 Magic Defense, +3 HP |
| reliquary-mace | Reliquary Mace | 5 | Rare | Weapon | Mace | Cleric | +3 INT, +1 VIT, +12 Weapon Damage |
| rimeglass-talisman | Rimeglass Talisman | 5 | Rare | Accessory | Charm | All | +5 VIT, +2 AGI, +5 HP |
| stormglass-sword | Stormglass Sword | 7 | Epic | Weapon | Sword | Warrior | +4 STR, +2 VIT, +15 Weapon Damage |
| stormline-coat | Stormline Coat | 7 | Epic | Armor | Leather | Ranger | +6 DEX, +2 AGI, +6 Defense, +3 HP |
| moonweave-staff | Moonweave Staff | 7 | Epic | Weapon | Staff | Mage | +4 INT, +2 AGI, +15 Weapon Damage |
| spirewarden-mail | Spirewarden Mail | 7 | Epic | Armor | Mail | Cleric | +6 INT, +2 VIT, +8 Defense, +5 Magic Defense, +2 HP |
| starbound-seal | Starbound Seal | 7 | Epic | Accessory | Charm | All | +6 VIT, +3 AGI, +7 HP |
| oathkeeper-blade | Oathkeeper Blade | 10 | Epic | Weapon | Sword | Warrior | +5 STR, +2 VIT, +19 Weapon Damage |
| horizon-stalker-coat | Horizon Stalker Coat | 10 | Epic | Armor | Leather | Ranger | +6 DEX, +3 AGI, +8 Defense, +4 HP |
| starfall-vestment | Starfall Vestment | 10 | Epic | Armor | Cloth | Mage | +6 INT, +3 AGI, +5 Defense, +6 Magic Defense, +6 HP |
| crownforged-mace | Crownforged Mace | 10 | Epic | Weapon | Mace | Cleric | +5 INT, +2 VIT, +19 Weapon Damage |
| watchfire-emblem | Watchfire Emblem | 10 | Epic | Accessory | Charm | All | +8 VIT, +3 AGI, +10 HP |

## Equipment rules

- An adventurer has one Weapon, one Armor, and one Accessory slot. The existing API uses `weapon`, `body`, and `charm`.
- Warriors use swords, warhammers, and heavy armor. Rangers use bows, crossbows, and leather armor. Mages use staves, wands, and cloth armor. Clerics use maces, scepters, and mail. Each class has a dedicated accessory type, and every class can equip charms.
- New quest drops use the catalog minimum equip level. Existing items and rewards from expeditions dispatched under the prior rules retain their original level eligibility. Gear above the holder's level may be stored in the stash.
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

Processing consumes two raw materials per unit in batches of 1, 2, 4, or 8. Processing and forging share one active slot. Workshop Queue research can add waiting slots. The base queue holds two waiting jobs, with up to three more from Workshop Scheduling research. Waiting jobs must match the active job type and can be reordered or cancelled for a refund. Inputs are reserved on acceptance. Completed outputs go into the stash even while the player is offline. See [Crafting Materials](MATERIALS.md) for the quest sources.

Ember Steel also smelts into Embersteel Ingots. Frost Silver also smelts into Starforged Ingots. Both use the same rate and time as the corresponding ore.
