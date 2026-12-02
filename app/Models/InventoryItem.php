<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryItem extends Model
{
    public $timestamps = false;

    public function definition(): BelongsTo
    {
        return $this->belongsTo(ItemDefinition::class, 'item_code');
    }

    public function wearer(): BelongsTo
    {
        return $this->belongsTo(Adventurer::class, 'equipped_adventurer_id');
    }

    public function bonuses(): array
    {
        return $this->definition->only(['max_hp', 'power', 'armor']);
    }
}
