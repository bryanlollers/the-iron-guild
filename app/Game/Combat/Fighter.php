<?php

namespace App\Game\Combat;

final class Fighter
{
    public int $hp;

    public int $nextHeal = 0;

    public int $actions = 0;

    public int $mp;

    public int $healingReceivedPercent = 100;

    public int $nextTick = 0;

    public readonly int $initiativeInterval;

    public bool $delayed = false;

    public bool $boss = false;

    public bool $stunned = false;

    public int $successfulStuns = 0;

    public int $pendingDelay = 0;

    public int $defensePercent = 100;

    public int $incomingPhysicalPercent = 100;

    public int $incomingMagicPercent = 100;

    public array $cooldowns = [];

    public array $triggered = [];

    public array $effects = [];

    public function __construct(
        public readonly Combatant $combatant,
        public readonly int $slot,
        public readonly bool $ally,
        public readonly string $label,
    ) {
        $this->boss = ! $ally && (($combatant->profile['boss'] ?? false) || isset($combatant->profile['enrage_round']));
        $this->hp = $combatant->maxHp;
        $this->initiativeInterval = CombatRules::initiativeInterval($combatant->speed);
        $this->mp = $combatant->profile['max_mp'] ?? 0;
    }

    public function isAlive(): bool
    {
        return $this->hp > 0;
    }

    public function resetForWave(): void
    {
        $this->nextHeal = $this->actions = $this->nextTick = $this->successfulStuns = $this->pendingDelay = 0;
        $this->healingReceivedPercent = 100;
        $this->delayed = $this->stunned = false;
        $this->cooldowns = $this->triggered = $this->effects = [];
    }

    public function stunChance(int $percent): int
    {
        if ($this->stunned || ($this->combatant->profile['stun_immune'] ?? false)) {
            return 0;
        }

        $basisPoints = $this->boss ? intdiv($percent, 2) * 100 : $percent * 100;

        return $this->boss ? ($this->successfulStuns >= 3 ? 0 : intdiv($basisPoints, 2 ** $this->successfulStuns)) : $basisPoints;
    }

    public function delayCapacity(): int
    {
        if ($this->combatant->profile['delay_immune'] ?? false) {
            return 0;
        }

        return $this->boss ? intdiv($this->initiativeInterval * 30, 100) - $this->pendingDelay
            : ($this->delayed ? 0 : PHP_INT_MAX);
    }

    public function effect(string $code): ?array
    {
        $effect = $this->effects[$code] ?? null;

        return $effect !== null && $effect['owner']->isAlive() && $effect['owner']->actions < $effect['expires'] ? $effect : null;
    }

    public function applyEffect(string $code, int $amount, Fighter $owner, int $turns, int $hits = 1): void
    {
        $previous = $this->effect($code);
        $this->effects[$code] = [
            'amount' => max($amount, $previous['amount'] ?? 0), 'owner' => $owner,
            'expires' => $owner->actions + $turns, 'hits' => max($hits, $previous['hits'] ?? 0),
        ];
    }

    public function damage(int $damage, int $ward = 0): void
    {
        if ($damage <= 0) {
            return;
        }
        if (($guard = $this->effect('guard')) !== null) {
            $damage = intdiv($damage * (100 - $guard['amount']) + 99, 100);
            if (--$this->effects['guard']['hits'] === 0) {
                unset($this->effects['guard']);
            }
        }
        if ($ward > 0) {
            $damage = max(1, intdiv($damage * (100 - $ward), 100));
        }
        if (($barrier = $this->effect('barrier')) !== null) {
            $absorbed = min($damage, $barrier['amount']);
            $damage -= $absorbed;
            $this->effects['barrier']['amount'] -= $absorbed;
            if ($this->effects['barrier']['amount'] === 0) {
                unset($this->effects['barrier']);
            }
        }
        $this->hp = max(0, $this->hp - $damage);
    }
}
