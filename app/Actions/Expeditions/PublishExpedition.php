<?php

namespace App\Actions\Expeditions;

use App\Jobs\ResolveExpedition;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class PublishExpedition
{
    private const RECOVERY_LEASE_SECONDS = 120;

    public function publish(int $id, ?DateTimeInterface $dueAt = null): void
    {
        if ($dueAt !== null && $dueAt->format('u') !== '000000') {
            $dueAt = (new DateTimeImmutable)->setTimestamp($dueAt->getTimestamp() + 1);
        }

        try {
            $delay = $dueAt === null ? 0 : max(0, $dueAt->getTimestamp() - now('UTC')->getTimestamp());
            $lease = Cache::lock("expedition-publication:$id", $delay + self::RECOVERY_LEASE_SECONDS);
            if (! $lease->get()) {
                return;
            }

            try {
                Bus::dispatch((new ResolveExpedition($id))->delay($dueAt));
            } catch (Throwable $exception) {
                $lease->release();
                throw $exception;
            }
        } catch (Throwable $exception) {
            Log::error('Could not enqueue expedition settlement.', ['expedition_id' => $id, 'exception' => $exception]);
        }
    }
}
