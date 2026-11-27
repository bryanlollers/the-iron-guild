<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['kind', 'description'])]
class GuildActivity extends Model
{
    public const UPDATED_AT = null;
}
