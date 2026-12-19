<x-guest-layout title="Sign in">
    @if (session('status'))
        <x-ui.banner state="good" class="auth__status">{{ session('status') }}</x-ui.banner>
    @endif

    <form class="auth__form" method="POST" action="{{ route('login') }}">
        @csrf

        <x-ui.input name="username" id="username" label="Username" autocomplete="username" required autofocus />
        <x-ui.input name="password" id="password" type="password" label="Password" autocomplete="current-password" required />
        <x-ui.checkbox name="remember" label="Remember me" />

        <x-ui.button type="submit" variant="primary" class="auth__submit">Sign in</x-ui.button>
    </form>

    <p class="auth__links"><a class="link" href="{{ route('password.request') }}">Forgot password?</a></p>

    <x-slot:under>
        <p class="auth__version">{{ \App\Support\AppVersion::label() }}</p>
    </x-slot:under>
</x-guest-layout>
