<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** «Está escribiendo…»: efímero (sin cola) y sin contenido. */
class UserTyping implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public string $channel, public int $userId, public string $name) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel($this->channel)];
    }

    public function broadcastAs(): string
    {
        return 'typing';
    }

    public function broadcastWith(): array
    {
        return ['user' => ['id' => $this->userId, 'name' => $this->name]];
    }
}
