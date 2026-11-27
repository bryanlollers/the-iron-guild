<?php

namespace Tests\Unit;

use App\Game\Combat\Combatant;
use App\Game\Combat\CombatSimulator;
use App\Game\Combat\JournalRenderer;
use App\Game\Roster\AdventurerClass;
use PHPUnit\Framework\TestCase;

class JournalRendererTest extends TestCase
{
    public function test_journal_keeps_numbered_combat_details_and_quest_specific_copy(): void
    {
        $allies = [new Combatant('Rowan', 30, 12, 0, 10, AdventurerClass::Warrior)];
        $enemies = [new Combatant('Rat', 8, 2, 0, 2)];
        $seed = str_repeat("\0", 32);
        $simulator = new CombatSimulator;
        $renderer = new JournalRenderer;

        $journal = $renderer->render($simulator->simulate($allies, $enemies, $seed), 'The cellar door opens.', 'The innkeeper pours a round.', 'The party falls back.');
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
            $simulator->simulate($allies, [new Combatant('Shade', 40, 99, 0, 20)], $seed),
            'The passage opens.',
            'The sexton is relieved.',
            'The party falls back.',
        );
        $this->assertSame('Defeat. The party falls back.', $defeat[3]['text']);
        $this->assertSame(0, $defeat[1]['hp_after']);
    }
}
