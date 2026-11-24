<?php

namespace App\Channels\GroupMove;

class GroupMoveRegistry
{
    /** @var array<string, GroupMoveChannel> */
    private array $channels = [];

    public function register(GroupMoveChannel $channel): void
    {
        $this->channels[$channel->channel()] = $channel;
    }

    public function channel(string $id): ?GroupMoveChannel
    {
        return $this->channels[$id] ?? null;
    }

    /** @return array<string, GroupMoveChannel> */
    public function channels(): array
    {
        $channels = $this->channels;
        ksort($channels);

        return $channels;
    }
}
