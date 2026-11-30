{{-- The account menu: who is signed in, the account page, change password, sign out, and
     (below 640px) the theme switch. Each of the account page, change password and sign out is
     drawn only when the layout is given its address: Change password puts to passwordUrl, Sign
     out posts to logoutUrl. --}}
@props(['user', 'theme' => 'light', 'accountUrl' => null, 'passwordUrl' => null, 'logoutUrl' => null])
@php
    $name = trim((string) ($user->name ?? ''));
    $email = (string) ($user->email ?? '');
    $words = preg_split('/\s+/', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $initials = mb_strtoupper(mb_substr($words[0] ?? '?', 0, 1).(count($words) > 1 ? mb_substr(end($words), 0, 1) : ''));
    $canChangePassword = $passwordUrl !== null;
    $canSignOut = $logoutUrl !== null;
    $accountPage = $accountUrl;
    $passwordCameBack = old('_form') === 'account-password-form' && ($errors ?? null)?->any();
@endphp
<div class="menu-wrap">
    <button type="button" class="account" aria-haspopup="true" aria-expanded="false" aria-controls="account-menu" data-menu>
        <span class="avatar" aria-hidden="true">{{ $initials }}</span>
        <span class="account__name">{{ $name }}</span>
        <span class="sr-only">Account</span>
        <x-ui.icon name="chevron-down" />
    </button>
    <div class="menu" id="account-menu" hidden>
        <div class="account-menu__who">
            <strong>{{ $name }}</strong>
            @if ($email !== '')<span>{{ $email }}</span>@endif
        </div>
        <div class="account-menu__theme">
            <span>Theme</span>
            <x-layouts::admin.theme-switch :theme="$theme" />
        </div>
        @if ($accountPage !== null)
            <x-ui.menu-item icon="settings" :href="$accountPage">Account</x-ui.menu-item>
        @endif
        @if ($canChangePassword)
            <x-ui.menu-item icon="key" data-open="account-password">Change password</x-ui.menu-item>
        @endif
        @if ($canSignOut)
            <form method="POST" action="{{ $logoutUrl }}">
                @csrf
                <x-ui.menu-item icon="log-out" type="submit">Sign out</x-ui.menu-item>
            </form>
        @endif
    </div>
</div>
@if ($canChangePassword)
    <x-ui.modal id="account-password" title="Change password" :open="$passwordCameBack">
        <x-ui.form id="account-password-form" mode="unguarded" method="PUT" :action="$passwordUrl">
            <input type="text" value="{{ (string) ($user->username ?? $email) }}" autocomplete="username" aria-hidden="true" tabindex="-1" hidden>
            <div class="grid">
                <x-ui.input name="current_password" type="password" label="Current password" autocomplete="current-password" required />
                <x-ui.input name="password" type="password" label="New password" autocomplete="new-password" required />
                <x-ui.input name="password_confirmation" type="password" label="Confirm new password" autocomplete="new-password" required />
            </div>
        </x-ui.form>
        <x-slot:foot>
            <x-ui.button data-close>Cancel</x-ui.button>
            <x-ui.button type="submit" variant="primary" form="account-password-form">Change password</x-ui.button>
        </x-slot:foot>
    </x-ui.modal>
@endif
