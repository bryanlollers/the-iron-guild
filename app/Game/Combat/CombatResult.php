<?php

namespace App\Game\Combat;

final readonly class CombatResult
{
    public const VICTORY = 'victory';

    public const DEFEAT = 'defeat';

    /**
     * @param  list<array{kind: string, move: ?string, round: int, actor: string, target: string, hp_before: int, hp_after: int}>  $events
     */
    public function __construct(public string $outcome, public array $events, public array $clearedWaves = []) {}
}
