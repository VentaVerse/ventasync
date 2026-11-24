<?php

namespace App\Channels\GroupMove;

interface GroupMoveChannel
{
    public const KEYS = [
        'missing_listing',
        'tiktok_ids',
        'tiktok_conflicts',
        'two_memberships',
        'null_store',
        'duplicate_listings',
        'history_only_on_member',
        'id_without_link',
        'group_names',
    ];

    public function channel(): string;

    /** @return array<string, list<array<string, mixed>>> keyed by self::KEYS in that order, then any keys of the channel's own (Lazada: stale_member_link) */
    public function report(): array;

    public function move(bool $dryRun): array;
}
