<x-guest-layout title="Sign in">
    @if (session('status'))
        <x-ui.banner state="good" class="auth__status">{{ session('status') }}</x-ui.banner>
    @endif

    <form class="auth__form" method="POST" action="{{ route('login') }}">
        @csrf

        <x-ui.input name="username" id="username" label="Username" autocomplete="username" placeholder="Your assigned username" required autofocus />
        <x-ui.input name="password" id="password" type="password" label="Password" autocomplete="current-password" placeholder="Your password" required />
        <x-ui.checkbox name="remember" label="Remember me" />

        <x-ui.button type="submit" variant="primary" class="auth__submit">Sign in</x-ui.button>
    </form>

    <p class="auth__links"><a class="link" href="{{ route('password.request') }}">Forgot password?</a></p>
    <p class="auth__links note">Use your assigned username, not your email address.</p>
</x-guest-layout>
