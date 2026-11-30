<x-guest-layout title="Choose a new password">
    <form class="auth__form" method="POST" action="{{ route('password.store') }}">
        @csrf

        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <x-ui.input name="email" id="email" type="email" label="Email" :value="$request->email" autocomplete="username" required autofocus />
        <x-ui.input name="password" id="password" type="password" label="New password" autocomplete="new-password" required />
        <x-ui.input name="password_confirmation" id="password_confirmation" type="password" label="Confirm new password" autocomplete="new-password" required />

        <x-ui.button type="submit" variant="primary" class="auth__submit">Save new password</x-ui.button>
    </form>
</x-guest-layout>
