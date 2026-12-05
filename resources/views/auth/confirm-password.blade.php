<x-guest-layout title="Confirm your password">
    <form class="auth__form" method="POST" action="{{ route('password.confirm') }}">
        @csrf

        <x-ui.input name="password" id="password" type="password" label="Password" autocomplete="current-password" required autofocus />

        <x-ui.button type="submit" variant="primary" class="auth__submit">Confirm</x-ui.button>
    </form>
</x-guest-layout>
