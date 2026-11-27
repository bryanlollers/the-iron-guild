<?php

namespace App\Actions\Expeditions;

use App\Jobs\ResolveExpedition;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Throwable;

class PublishExpedition
{
    public function publish(int $id, ?DateTimeInterface $dueAt = null): void
    {
        // Redis delays use whole seconds. Round up to keep dispatch ahead of settlement.
        if ($dueAt !== null && $dueAt->format('u') !== '000000') {
            $dueAt = (new DateTimeImmutable)->setTimestamp($dueAt->getTimestamp() + 1);
        }

        try {
            Bus::dispatch((new ResolveExpedition($id))->delay($dueAt));
        } catch (Throwable $exception) {
            Log::error('Could not enqueue expedition settlement.', ['expedition_id' => $id, 'exception' => $exception]);
        }
    }
}
