<?php

namespace App\Game\Guild;

use RuntimeException;

class GuildConflict extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
