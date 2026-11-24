<?php

namespace App\Console\Commands;

use App\Channels\GroupMove\GroupMoveChannel;
use App\Channels\GroupMove\GroupMoveRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class GroupMoveCommand extends Command
{
    protected $signature = 'ventasync:group-move
        {--channel= : Only this channel, for example shopee}
        {--run : Move the group rows onto listings}
        {--dry-run : Show what --run would move, and change nothing}';

    protected $description = 'Report what product group rows still hold, per channel, and with --run copy them onto listings before groups are removed';

    public function handle(GroupMoveRegistry $registry): int
    {
        $only = $this->option('channel');
        $channels = $registry->channels();

        if (filled($only)) {
            $channel = $registry->channel((string) $only);
            if ($channel === null) {
                $this->error("No product groups on {$only}.");
                $this->line('Channels with groups: ' . (implode(', ', array_keys($channels)) ?: 'none') . '.');

                return self::FAILURE;
            }
            $channels = [$channel->channel() => $channel];
        }

        if ($channels === []) {
            $this->info('No channel holds product groups.');

            return self::SUCCESS;
        }

        if ($this->option('run') || $this->option('dry-run')) {
            return $this->move($registry, $channels, (bool) $this->option('dry-run'));
        }

        $total = 0;
        $notEnabled = [];
        foreach ($channels as $id => $channel) {
            $state = $registry->state($id);
            if ($state !== 'enabled') {
                $notEnabled[] = $id;
            }
            $this->newLine();
            $this->info($id . $this->stateLabel($state));
            foreach ($channel->report() as $key => $rows) {
                $this->line("  {$key}: " . count($rows));
                $this->rows($rows);
                $total += $key === 'group_names' ? 0 : count($rows);
            }
        }

        $this->newLine();
        $this->line($total === 0
            ? 'Nothing to move outside the group names.'
            : "{$total} rows to look at, outside the group names. Nothing was changed.");
        if ($notEnabled !== []) {
            $this->line('Reported although not enabled: ' . implode(', ', $notEnabled) . '.');
        }

        return self::SUCCESS;
    }

    /** @param array<string, GroupMoveChannel> $channels */
    private function move(GroupMoveRegistry $registry, array $channels, bool $dryRun): int
    {
        foreach ($channels as $id => $channel) {
            $result = $channel->move($dryRun);
            $this->newLine();
            $this->info($id . $this->stateLabel($registry->state($id)) . ($dryRun ? ' (dry run)' : ''));
            foreach ($result as $key => $count) {
                $this->line("  {$key}: " . (int) $count);
            }
        }

        $this->newLine();
        $this->line($dryRun ? 'Dry run: nothing was changed.' : 'Done. Run without --run to see what is left.');

        return self::SUCCESS;
    }

    private function stateLabel(string $state): string
    {
        return match ($state) {
            'enabled' => '',
            'installed' => ' (installed but not enabled)',
            default => ' (not installed, its tables are still here)',
        };
    }

    private function rows(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $headers = array_keys((array) reset($rows));
        $this->table($headers, array_map(
            fn ($row) => array_map(
                fn ($value) => $value === null ? '' : Str::limit(str_replace(["\r", "\n"], ' ', (string) $value), 60),
                array_values(array_replace(array_fill_keys($headers, null), array_intersect_key((array) $row, array_flip($headers))))
            ),
            $rows
        ));
    }
}
