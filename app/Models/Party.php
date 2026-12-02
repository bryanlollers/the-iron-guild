<?php

namespace App\Models;

use App\Game\Combat\FormationType;
use App\Game\Roster\PartyKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name'])]
class Party extends Model
{
    protected $attributes = ['formation_type' => FormationType::Standard->value];

    protected function casts(): array
    {
        return [
            'kind' => PartyKind::class, 'formation_type' => FormationType::class,
            'second_formation_type' => FormationType::class, 'siege_formations' => 'array',
        ];
    }

    public function pendingExpeditions(): HasMany
    {
        return $this->hasMany(Expedition::class)->where('status', Expedition::PENDING);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Adventurer::class, 'party_members')
            ->withExists(['parties as busy' => fn ($query) => $query->has('pendingExpeditions')])
            ->withPivot('slot')
            ->orderByPivot('slot');
    }
}
