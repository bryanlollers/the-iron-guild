<?php

namespace App\Game\Inventory;

/** The equipment slots an adventurer can fill. */
enum EquipmentSlot: string
{
    case Weapon = 'weapon';
    case Body = 'body';
    case Accessory = 'accessory';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
