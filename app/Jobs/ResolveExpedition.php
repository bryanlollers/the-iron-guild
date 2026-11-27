<?php

namespace App\Jobs;

use App\Actions\Expeditions\SettleExpedition;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ResolveExpedition implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(public int $expeditionId) {}

    public function backoff(): array
    {
        return [5, 30];
    }

    public function handle(SettleExpedition $settlement): void
    {
        $settlement->handle($this->expeditionId);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Expedition settlement attempts exhausted.', ['expedition_id' => $this->expeditionId, 'exception' => $exception]);
    }
}
