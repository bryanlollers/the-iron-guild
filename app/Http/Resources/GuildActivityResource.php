<?php

namespace App\Http\Resources;

use App\Models\GuildActivity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin GuildActivity */
class GuildActivityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'kind' => $this->kind,
            'description' => $this->description,
            'occurred_at' => $this->created_at->toISOString(),
        ];
    }
}
