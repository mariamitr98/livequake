<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

class EarthquakesSynced implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    /**
     * Create a new event instance.
     */
    public function __construct(public readonly int $processed)
    {
        //
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel('earthquakes'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'earthquakes.synced';
    }

    /**
     * Get the data that should be broadcast.
     *
     * @return array{processed: int}
     */
    public function broadcastWith(): array
    {
        return [
            'processed' => $this->processed,
        ];
    }
}
