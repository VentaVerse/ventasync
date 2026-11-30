<x-guest-layout title="Forgot password">
    @if (session('status'))
        <x-ui.banner state="good" class="auth__status">{{ session('status') }}</x-ui.banner>
    @endif

    <p class="auth__line">Enter the email address on your account and we will send you a link to choose a new password.</p>

    <form class="auth__form" method="POST" action="{{ route('password.email') }}">
        @csrf

        <x-ui.input name="email" id="email" type="email" label="Email" autocomplete="email" required autofocus />

        <x-ui.button type="submit" variant="primary" class="auth__submit">Email reset link</x-ui.button>
    </form>

    <p class="auth__links"><a class="link" href="{{ route('login') }}">Back to sign in</a></p>
</x-guest-layout>
