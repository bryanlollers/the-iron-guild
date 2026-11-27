<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['kind', 'adventurer_id', 'request_key', 'request_hash', 'output', 'due_at', 'starts_at', 'reserved_cost'])]
class WorkshopJob extends Model
{
    protected $table = 'crafting_jobs';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'output' => 'array', 'reserved_cost' => 'array', 'due_at' => 'immutable_datetime',
            'starts_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime',
        ];
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('completed_at')->whereNull('cancelled_at');
    }

    public function summary(): array
    {
        return [
            'id' => (string) $this->id, 'kind' => $this->kind,
            'name' => $this->output['name'], 'quantity' => $this->output['quantity'] ?? 1,
            'starts_at' => $this->starts_at?->toISOString(), 'due_at' => $this->due_at->toISOString(),
            'completed_at' => $this->completed_at?->toISOString(), 'cancelled_at' => $this->cancelled_at?->toISOString(),
            'status' => match (true) {
                $this->cancelled_at !== null => 'cancelled',
                $this->completed_at !== null => 'completed',
                $this->starts_at?->isFuture() => 'queued',
                default => 'active',
            },
        ];
    }
}
