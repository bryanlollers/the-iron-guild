<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['schema_version', 'events', 'replay'])]
class ExpeditionJournal extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'expedition_id';

    protected function casts(): array
    {
        return ['events' => 'array', 'replay' => 'array'];
    }
}
