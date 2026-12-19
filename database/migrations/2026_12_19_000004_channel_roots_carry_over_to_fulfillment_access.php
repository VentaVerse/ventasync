<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['fulfillment_access', 'permissions', 'user_group_permissions', 'user_groups', 'users'] as $table) {
            if (! Schema::hasTable($table)) {
                return;
            }
        }

        try {
            $stores = app(\App\Channels\ChannelRegistry::class)->fulfillmentStores();
        } catch (\Throwable) {
            return;
        }

        if ($stores === []) {
            return;
        }

        $roots = [];

        foreach (DB::table('user_group_permissions as gp')
            ->join('permissions as p', 'p.id', '=', 'gp.permission_id')
            ->join('user_groups as g', 'g.id', '=', 'gp.user_group_id')
            ->whereRaw('LOWER(g.name) <> ?', ['administrator'])
            ->where(fn ($q) => $q->where('p.key', 'like', 'view_channel/%')->orWhere('p.key', 'like', 'manage_channel/%'))
            ->get(['gp.user_group_id', 'p.key']) as $row) {
            if (! preg_match('#^(view|manage)_channel/([a-z0-9_]+)$#', (string) $row->key, $m)) {
                continue;
            }

            [, $tier, $channel] = $m;

            if (! isset($stores[$channel])) {
                continue;
            }

            $level = $tier === 'manage' ? 'pack' : 'orders';
            $held = $roots[(int) $row->user_group_id][$channel] ?? null;
            $roots[(int) $row->user_group_id][$channel] = $held === 'pack' ? 'pack' : $level;
        }

        if ($roots === []) {
            return;
        }

        $door = [
            'orders' => $this->permissionId('view_fulfillment'),
            'pack' => $this->permissionId('manage_fulfillment'),
        ];

        DB::transaction(function () use ($roots, $stores, $door) {
            $now = now();

            foreach ($roots as $groupId => $channels) {
                $levels = array_values($channels);
                $grant = [$door['orders']];

                if (in_array('pack', $levels, true)) {
                    $grant[] = $door['pack'];
                }

                foreach ($grant as $permissionId) {
                    DB::table('user_group_permissions')->updateOrInsert(['user_group_id' => $groupId, 'permission_id' => $permissionId]);
                }

                foreach (DB::table('users')->where('user_group_id', $groupId)->pluck('id') as $userId) {
                    foreach ($channels as $channel => $level) {
                        foreach ($stores[$channel] as $store) {
                            $match = ['user_id' => (int) $userId, 'channel' => $channel, 'store_id' => (int) $store['store_id']];
                            $current = DB::table('fulfillment_access')->where($match)->value('level');

                            if ($current === 'pack' || $current === $level) {
                                continue;
                            }

                            if ($current === null) {
                                DB::table('fulfillment_access')->insert($match + ['level' => $level, 'created_at' => $now, 'updated_at' => $now]);
                            } else {
                                DB::table('fulfillment_access')->where($match)->update(['level' => $level, 'updated_at' => $now]);
                            }
                        }
                    }
                }
            }
        });
    }

    public function down(): void
    {
    }

    private function permissionId(string $key): int
    {
        return (int) (DB::table('permissions')->where('key', $key)->value('id')
            ?? DB::table('permissions')->insertGetId(['key' => $key]));
    }
};
