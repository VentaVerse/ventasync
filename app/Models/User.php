<?php

namespace App\Models;

use App\Models\Admin\UserGroup;
use App\Services\PermissionCatalog;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected static function booted(): void
    {
        static::updated(function (User $user) {
            if ($user->wasChanged('password')) {
                \App\Support\SignOutEverywhere::apps($user);
                \App\Support\Auth\AccountLock::clear($user);
            }
        });
    }

    protected $fillable = [
        'name',
        'username',
        'email',
        'user_group_id',
        'password',
        'last_login_at',
        'last_login_ip',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
        'locked_until' => 'datetime',
        'password' => 'hashed',
    ];

    public function userGroup()
    {
        return $this->belongsTo(UserGroup::class, 'user_group_id');
    }

    public function isAdministrator(): bool
    {
        return strtolower((string) $this->userGroup?->name) === 'administrator';
    }

    public function hasPermission(string $key, ?string $tier = null): bool
    {
        $group = $this->userGroup;
        if (!$group) {
            return false;
        }

        if ($tier !== 'view' && $tier !== 'manage') {
            $tier = str_starts_with($key, 'manage_') ? 'manage' : 'view';
        }

        $page = app(PermissionCatalog::class)->pageFor($key);

        if ($page === null) {
            return $this->isAdministrator();
        }

        $keys = $tier === 'manage' ? ['manage_' . $page] : ['view_' . $page, 'manage_' . $page];

        return $group->permissions()->whereIn('key', $keys)->exists();
    }

    public function getEffectivePermissions(): array
    {
        $group = $this->userGroup;
        if (!$group) {
            return [];
        }

        $effective = $group->permissions()->pluck('key')->toArray();

        $aliases = [];

        foreach ($effective as $key) {
            if (! str_contains($key, '/')) {
                continue;
            }

            [$tier, $base] = explode('_', $key, 2);

            $aliases[] = match ($base) {
                'sales/order' => $tier . '_orders',
                'catalog/product' => $tier . '_products',
                default => null,
            };

            if (str_starts_with($base, 'channel/')) {
                $channel = substr($base, strlen('channel/'));
                $aliases[] = $tier . '_' . $channel . '/order';
                $aliases[] = $tier . '_' . $channel . '_orders';
                $aliases[] = 'view_marketplace_api';
            }
        }

        return array_values(array_unique(array_merge($effective, array_filter($aliases))));
    }
}
