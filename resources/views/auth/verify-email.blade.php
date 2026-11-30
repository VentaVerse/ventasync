<x-guest-layout title="Verify your email">
    @if (session('status') == 'verification-link-sent')
        <x-ui.banner state="good" class="auth__status">A new verification link is sent to your email address.</x-ui.banner>
    @endif

    <p class="auth__line">Open the link we emailed you to verify your address. If it did not arrive, send another.</p>

    <form class="auth__form" method="POST" action="{{ route('verification.send') }}">
        @csrf
        <x-ui.button type="submit" variant="primary" class="auth__submit">Send another link</x-ui.button>
    </form>

    <form class="auth__form" method="POST" action="{{ route('logout') }}">
        @csrf
        <x-ui.button type="submit" variant="ghost" class="auth__submit">Sign out</x-ui.button>
    </form>
</x-guest-layout>
