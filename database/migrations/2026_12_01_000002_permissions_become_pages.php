<?php

use App\Support\Permissions\LegacyPagePlan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('user_group_permissions') || ! Schema::hasTable('user_groups')) {
            return;
        }

        $pageKeys = LegacyPagePlan::keys();
        $legacyIds = DB::table('permissions')->whereNotIn('key', $pageKeys)->pluck('key', 'id')->all();

        $groups = DB::table('user_groups')->orderBy('id')->get(['id', 'name']);
        $held = [];

        foreach ($groups as $group) {
            $held[$group->id] = DB::table('user_group_permissions as ugp')
                ->join('permissions as p', 'p.id', '=', 'ugp.permission_id')
                ->where('ugp.user_group_id', $group->id)
                ->pluck('p.key')
                ->all();
        }

        if ($legacyIds !== [] && config('permission_pages.snapshot', ! app()->runningUnitTests())) {
            Storage::disk('local')->put(
                'permissions/legacy-grants-' . now()->format('Ymd-His') . '.json',
                json_encode(['groups' => $groups->map(fn ($g) => ['id' => $g->id, 'name' => $g->name, 'keys' => $held[$g->id]])->all()], JSON_PRETTY_PRINT)
            );
        }

        $partials = 0;

        DB::transaction(function () use ($pageKeys, $legacyIds, $groups, $held, &$partials) {
            $ids = [];

            foreach ($pageKeys as $key) {
                $ids[$key] = DB::table('permissions')->where('key', $key)->value('id')
                    ?? DB::table('permissions')->insertGetId(['key' => $key]);
            }

            foreach ($groups as $group) {
                $isAdmin = strtolower((string) $group->name) === 'administrator';

                if ($isAdmin) {
                    $wanted = $pageKeys;
                } elseif ($legacyIds !== []) {
                    $wanted = [];

                    $plan = LegacyPagePlan::plan($held[$group->id]);
                    $partials += count($plan['partial']);

                    foreach ($plan['levels'] as $page => $level) {
                        $wanted[] = ($level === 'rw' ? 'manage_' : 'view_') . $page;
                    }
                } else {
                    continue;
                }

                foreach ($wanted as $key) {
                    if (! isset($ids[$key])) {
                        continue;
                    }

                    DB::table('user_group_permissions')->updateOrInsert([
                        'user_group_id' => $group->id,
                        'permission_id' => $ids[$key],
                    ]);
                }

                if ($isAdmin) {
                    continue;
                }

                $keep = array_map(fn ($key) => $ids[$key], array_intersect($wanted, array_keys($ids)));
                DB::table('user_group_permissions')
                    ->where('user_group_id', $group->id)
                    ->whereIn('permission_id', array_values($ids))
                    ->whereNotIn('permission_id', $keep)
                    ->delete();

                $now = DB::table('user_group_permissions as ugp')
                    ->join('permissions as p', 'p.id', '=', 'ugp.permission_id')
                    ->where('ugp.user_group_id', $group->id)
                    ->pluck('p.key')
                    ->all();

                foreach (LegacyPagePlan::readableBefore($held[$group->id]) as $page) {
                    if (! in_array('view_' . $page, $now, true) && ! in_array('manage_' . $page, $now, true)) {
                        throw new RuntimeException("User group {$group->name} would lose Read on {$page}. Nothing was changed.");
                    }
                }
            }

            if ($legacyIds !== []) {
                $doomed = array_keys($legacyIds);

                foreach (array_chunk($doomed, 500) as $chunk) {
                    DB::table('user_group_permissions')->whereIn('permission_id', $chunk)->delete();
                    DB::table('permissions')->whereIn('id', $chunk)->delete();
                }
            }
        });

        if ($partials > 0 && app()->runningInConsole() && ! app()->runningUnitTests()) {
            fwrite(STDOUT, "  {$partials} page(s) left at Read where a group held manage on only some screens; run php artisan permissions:page-report for the list." . PHP_EOL);
        }
    }

    public function down(): void
    {
    }
};
