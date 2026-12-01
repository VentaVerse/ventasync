<?php

namespace App\Console\Commands;

use App\Support\Permissions\LegacyPagePlan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PermissionsPageReport extends Command
{
    protected $signature = 'permissions:page-report
                            {--snapshot= : A legacy-grants JSON file under storage/app/permissions to compare with}';

    protected $description = 'Show each user group\'s pages at Read and Read/Write, and what the move to page permissions changes';

    public function handle(): int
    {
        $groups = DB::table('user_groups')->orderBy('name')->get(['id', 'name']);
        $before = $this->snapshot();
        $pageKeys = LegacyPagePlan::keys();
        $converted = $before !== null;

        if (! $converted) {
            $this->line('Before the migration: the levels below are what each group WILL get.');
        } else {
            $this->line('After the migration: the levels below are what each group holds, compared with ' . $this->snapshotName() . '.');
        }

        $partials = [];

        foreach ($groups as $group) {
            $keys = DB::table('user_group_permissions as ugp')
                ->join('permissions as p', 'p.id', '=', 'ugp.permission_id')
                ->where('ugp.user_group_id', $group->id)
                ->pluck('p.key')
                ->all();

            $legacy = $converted ? ($before[$group->id] ?? []) : $keys;
            $plan = LegacyPagePlan::plan($legacy);

            if ($converted) {
                $levels = [];
                foreach ($keys as $key) {
                    if (preg_match('/^(view|manage)_(.+)$/', $key, $m) && in_array($key, $pageKeys, true)) {
                        $levels[$m[2]] = ($levels[$m[2]] ?? null) === 'rw' || $m[1] === 'manage' ? 'rw' : 'read';
                    }
                }
                ksort($levels);
            } else {
                $levels = strtolower($group->name) === 'administrator'
                    ? array_fill_keys(LegacyPagePlan::pages(), 'rw')
                    : $plan['levels'];
                foreach (LegacyPagePlan::VIEW_ONLY as $page) {
                    if (isset($levels[$page])) {
                        $levels[$page] = 'read';
                    }
                }
            }

            $rw = array_keys(array_filter($levels, fn ($l) => $l === 'rw'));
            $read = array_keys(array_filter($levels, fn ($l) => $l === 'read'));

            $this->newLine();
            $this->line(sprintf('== %s (id %d): %d old permissions, %d pages', $group->name, $group->id, count($legacy), count($levels)));
            $this->line('  Read/Write (' . count($rw) . '): ' . ($rw === [] ? '-' : implode(', ', $rw)));
            $this->line('  Read (' . count($read) . '): ' . ($read === [] ? '-' : implode(', ', $read)));

            if (strtolower($group->name) === 'administrator') {
                $this->line('  Administrator holds everything.');
                continue;
            }

            $lost = array_diff(LegacyPagePlan::readableBefore($legacy), array_keys($levels));
            if ($lost !== []) {
                $this->error('  LOSES Read on: ' . implode(', ', $lost));
            }

            foreach ($plan['partial'] as $page => $part) {
                $partials[] = [$group->name, $page, implode(', ', $part['held']), implode(', ', $part['missing'])];
                $this->warn('  PARTIAL ' . $page . ': Read only, it held manage on ' . implode(', ', $part['held'])
                    . ' but not on ' . implode(', ', $part['missing']));
            }

            if ($plan['ignored'] !== []) {
                $this->line('  Not carried (never checked on a page): ' . implode(', ', $plan['ignored']));
            }

            if ($plan['unknown'] !== []) {
                $this->warn('  Not carried (no page): ' . implode(', ', $plan['unknown']));
            }
        }

        $this->newLine();
        $this->line('Partial Read/Write: ' . count($partials) . ' page(s) left at Read because the group held manage on only some of the screens behind them. Re-grant Read/Write by hand where it is meant.');

        if ($partials !== []) {
            $this->table(['Group', 'Page', 'Manage held on', 'Manage not held on'], $partials);
        }

        return self::SUCCESS;
    }

    private function snapshot(): ?array
    {
        $name = $this->snapshotName();

        if ($name === null) {
            return null;
        }

        $data = json_decode((string) Storage::disk('local')->get($name), true);
        $out = [];

        foreach ($data['groups'] ?? [] as $group) {
            $out[(int) $group['id']] = (array) $group['keys'];
        }

        return $out;
    }

    private function snapshotName(): ?string
    {
        $chosen = $this->option('snapshot');

        if (is_string($chosen) && $chosen !== '') {
            $name = 'permissions/' . basename($chosen);

            return Storage::disk('local')->exists($name) ? $name : null;
        }

        if (DB::table('permissions')->whereNotIn('key', LegacyPagePlan::keys())->exists()) {
            return null;
        }

        $files = Storage::disk('local')->files('permissions');
        $files = array_values(array_filter($files, fn ($f) => str_starts_with(basename($f), 'legacy-grants-')));
        sort($files);

        return $files === [] ? null : end($files);
    }
}
