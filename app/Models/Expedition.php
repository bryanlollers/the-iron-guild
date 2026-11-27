<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Hidden(['seed', 'input_snapshot', 'dispatch_key', 'request_hash'])]
class Expedition extends Model
{
    public const PENDING = 'pending';

    public const COMPLETED = 'completed';

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'due_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'input_snapshot' => 'array',
            'reward_summary' => 'array',
        ];
    }

    public function journal(): HasOne
    {
        return $this->hasOne(ExpeditionJournal::class);
    }
}
