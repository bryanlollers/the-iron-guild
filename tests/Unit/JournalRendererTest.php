<?php

namespace Tests\Unit;

use App\Game\Combat\CombatResult;
use App\Game\Combat\JournalRenderer;
use PHPUnit\Framework\TestCase;

class JournalRendererTest extends TestCase
{
    public function test_journal_keeps_numbered_combat_details_and_quest_specific_copy(): void
    {
        $attack = [
            'kind' => 'attack', 'move' => 'strike', 'round' => 1, 'actor' => 'Rowan', 'target' => 'Rat',
            'actor_ally' => true, 'target_ally' => false, 'actor_slot' => 1, 'target_slot' => 1,
            'hp_before' => 8, 'hp_after' => 0,
        ];
        $renderer = new JournalRenderer;
        $result = new CombatResult(CombatResult::VICTORY, [$attack, [...$attack, 'kind' => 'defeat', 'move' => null, 'hp_before' => 0]]);
        $journal = $renderer->render($result, 'The cellar door opens.', 'The innkeeper pours a round.', 'The party falls back.');
        $this->assertSame([1, 2, 3, 4], array_column($journal, 'sequence'));
        $this->assertSame(['briefing', 'attack', 'defeat', 'outcome'], array_column($journal, 'kind'));
        $this->assertSame('The cellar door opens.', $journal[0]['text']);
        $this->assertSame([
            'sequence' => 2,
            'kind' => 'attack',
            'text' => 'Rowan strikes Rat. HP falls from 8 to 0.',
            'round' => 1,
            'actor' => 'Rowan',
            'target' => 'Rat',
            'hp_before' => 8,
            'hp_after' => 0,
            'move' => 'strike',
            'actor_ally' => true,
            'target_ally' => false,
            'actor_slot' => 1,
            'target_slot' => 1,
        ], $journal[1]);
        $this->assertSame('Victory. The innkeeper pours a round.', $journal[3]['text']);

        $defeat = $renderer->render(
            new CombatResult(CombatResult::DEFEAT, [
                [...$attack, 'actor' => 'Shade', 'target' => 'Rowan', 'actor_ally' => false, 'target_ally' => true],
                [...$attack, 'kind' => 'defeat', 'move' => null, 'actor' => 'Shade', 'target' => 'Rowan', 'actor_ally' => false, 'target_ally' => true, 'hp_before' => 0],
            ]),
            'The passage opens.',
            'The sexton is relieved.',
            'The party falls back.',
        );
        $this->assertSame('Defeat. The party falls back.', $defeat[3]['text']);
        $this->assertSame(0, $defeat[1]['hp_after']);
    }
}
