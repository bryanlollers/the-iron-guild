<?php

namespace App\Game\Inventory;

use App\Game\Roster\AdventurerClass;

enum EquipmentType: string
{
    case Sword = 'sword';
    case Warhammer = 'warhammer';
    case Bow = 'bow';
    case Crossbow = 'crossbow';
    case Staff = 'staff';
    case Wand = 'wand';
    case Mace = 'mace';
    case Scepter = 'scepter';
    case Heavy = 'heavy';
    case Leather = 'leather';
    case Cloth = 'cloth';
    case Mail = 'mail';
    case Charm = 'charm';
    case Signet = 'signet';
    case Brooch = 'brooch';
    case Focus = 'focus';
    case Reliquary = 'reliquary';

    /** @return list<self> */
    public static function accessories(): array
    {
        return [self::Charm, self::Signet, self::Brooch, self::Focus, self::Reliquary];
    }

    public function slot(): EquipmentSlot
    {
        return match ($this) {
            self::Heavy, self::Leather, self::Cloth, self::Mail => EquipmentSlot::Body,
            self::Charm, self::Signet, self::Brooch, self::Focus, self::Reliquary => EquipmentSlot::Accessory,
            self::Sword, self::Warhammer, self::Bow, self::Crossbow,
            self::Staff, self::Wand, self::Mace, self::Scepter => EquipmentSlot::Weapon,
        };
    }

    public function isClassAccessory(): bool
    {
        return in_array($this, self::accessories(), true) && $this !== self::Charm;
    }

    /** @return list<AdventurerClass> */
    public function classes(): array
    {
        return match ($this) {
            self::Sword, self::Warhammer, self::Heavy, self::Signet => [AdventurerClass::Warrior],
            self::Bow, self::Crossbow, self::Leather, self::Brooch => [AdventurerClass::Ranger],
            self::Staff, self::Wand, self::Cloth, self::Focus => [AdventurerClass::Mage],
            self::Mace, self::Scepter, self::Mail, self::Reliquary => [AdventurerClass::Cleric],
            self::Charm => AdventurerClass::cases(),
        };
    }
}
