<?php

namespace App\Channels\GroupMove;

use App\Extensions\ExtensionManager;

class GroupMoveRegistry
{
    /** @var array<string, GroupMoveChannel>|null */
    private ?array $discovered = null;

    public function __construct(private readonly ExtensionManager $extensions)
    {
    }

    public function channel(string $id): ?GroupMoveChannel
    {
        return $this->channels()[$id] ?? null;
    }

    /** @return array<string, GroupMoveChannel> every extension on disk that holds group tables, enabled or not */
    public function channels(): array
    {
        $channels = $this->discover();
        ksort($channels);

        return $channels;
    }

    public function state(string $id): string
    {
        if (in_array($id, $this->extensions->getEnabledIds(), true)) {
            return 'enabled';
        }

        return in_array($id, $this->extensions->getInstalledIds(), true) ? 'installed' : 'not installed';
    }

    private function discover(): array
    {
        if ($this->discovered !== null) {
            return $this->discovered;
        }

        $this->discovered = [];
        foreach (array_keys($this->extensions->getManifests()) as $id) {
            $class = $this->extensions->getProviderClass((string) $id);
            if ($class === null || ! class_exists($class) || ! is_subclass_of($class, ProvidesGroupMove::class)) {
                continue;
            }
            $mover = $class::groupMove();
            if ($mover instanceof MemberGroupMove && ! $mover->available()) {
                continue;
            }
            $this->discovered[$mover->channel()] = $mover;
        }

        return $this->discovered;
    }
}
