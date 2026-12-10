<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

class MessageReacted implements ShouldBroadcast
{
    use Dispatchable;

    public int $tries = 2;

    public int $timeout = 10;

    /** @param  list<array<string, mixed>>  $reactions */
    public function __construct(public string $channel, public int $messageId, public array $reactions) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel($this->channel)];
    }

    public function broadcastAs(): string
    {
        return 'message.reacted';
    }

    public function broadcastWith(): array
    {
        return ['id' => $this->messageId, 'reactions' => $this->reactions];
    }
}
