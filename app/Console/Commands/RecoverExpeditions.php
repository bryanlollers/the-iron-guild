<?php

namespace App\Console\Commands;

use App\Actions\Expeditions\PublishExpedition;
use App\Models\Expedition;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RecoverExpeditions extends Command
{
    protected $signature = 'expeditions:recover';

    protected $description = 'Queue due expeditions that have not settled';

    public function handle(PublishExpedition $publisher): int
    {
        $now = now('UTC')->toImmutable();
        $query = DB::table('expeditions')->where('status', Expedition::PENDING)
            ->where('due_at', '<=', $now->format('Y-m-d H:i:s.u'))
            ->orderBy('due_at')->orderBy('id');
        $cursor = null;

        do {
            $page = $query->clone()->cursorPaginate(100, ['id', 'due_at'], cursor: $cursor);
            foreach ($page as $expedition) {
                $publisher->publish($expedition->id);
            }
            $cursor = $page->nextCursor();
        } while ($cursor !== null);

        $oldest = $query->first(['id', 'due_at']);
        if ($oldest !== null && $oldest->due_at <= $now->subMinutes(5)->format('Y-m-d H:i:s.u')) {
            Log::warning('An expedition is more than five minutes overdue.', ['expedition_id' => $oldest->id, 'due_at' => $oldest->due_at]);
        }

        return self::SUCCESS;
    }
}
