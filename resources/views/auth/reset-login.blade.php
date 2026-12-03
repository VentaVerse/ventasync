<x-guest-layout title="Reset your sign-in">
    <x-slot:head>
        <meta name="referrer" content="no-referrer">
    </x-slot:head>
    @if ($expired)
        <x-ui.banner state="bad" class="auth__status">This link has expired or was already used.</x-ui.banner>
        <p class="auth__links"><a class="link" href="{{ route('login') }}">Sign in</a></p>
    @else
        <form class="auth__form" method="POST" action="{{ request()->getRequestUri() }}">
            @csrf

            <x-ui.input name="username" id="username" label="Username" :value="$user->username" autocomplete="username" required />
            <div class="grid grid--2">
                <x-ui.input name="password" id="password" type="password" label="New password" autocomplete="new-password" required autofocus />
                <x-ui.input name="password_confirmation" id="password_confirmation" type="password" label="Confirm password" autocomplete="new-password" required />
            </div>

            <x-ui.button type="submit" variant="primary" class="auth__submit">Save</x-ui.button>
        </form>
    @endif
</x-guest-layout>
