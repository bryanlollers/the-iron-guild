<?php

namespace App\Game\Combat;

use App\Game\Roster\AdventurerClass;
use InvalidArgumentException;

final readonly class Combatant
{
    public function __construct(
        public string $name,
        public int $maxHp,
        public int $power,
        public int|float $armor,
        public int $speed,
        public ?AdventurerClass $class = null,
        public array $profile = [],
    ) {
        if ($name === '' || $maxHp < 1 || min($power, $armor, $speed) < 0) {
            throw new InvalidArgumentException('Combatants need a name, positive maximum HP, and nonnegative stats.');
        }
    }
}
