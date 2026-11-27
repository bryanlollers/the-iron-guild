<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'user' => [
                'id' => (string) $this->id,
                'display_name' => $this->display_name,
                'email' => $this->email,
            ],
            'guild' => new GuildResource($this->guild),
        ];
    }
}
