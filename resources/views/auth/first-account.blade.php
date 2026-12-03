<x-guest-layout title="Create your account">
    <form class="auth__form" method="POST" action="{{ route('first-account.store') }}">
        @csrf

        <x-ui.input name="company_name" id="company_name" label="Business name" autocomplete="organization" autofocus />
        <x-ui.input name="name" id="name" label="Your name" autocomplete="name" required />
        <div class="grid grid--2">
            <x-ui.input name="username" id="username" label="Username" autocomplete="username" required />
            <x-ui.input name="email" id="email" type="email" label="Email" autocomplete="email" required />
        </div>
        <div class="grid grid--2">
            <x-ui.input name="password" id="password" type="password" label="Password" autocomplete="new-password" required />
            <x-ui.input name="password_confirmation" id="password_confirmation" type="password" label="Confirm password" autocomplete="new-password" required />
        </div>

        <x-ui.button type="submit" variant="primary" class="auth__submit">Create account</x-ui.button>
    </form>
</x-guest-layout>
