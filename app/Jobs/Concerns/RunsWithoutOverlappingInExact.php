<?php

namespace App\Jobs\Concerns;

use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Exact Online refresh tokens can be used only once, so jobs that talk to Exact must never run
 * at the same time, no matter how many workers process the queue.
 */
trait RunsWithoutOverlappingInExact
{
    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('exact-online'))
                ->releaseAfter(10)
                ->expireAfter(300),
        ];
    }
}
