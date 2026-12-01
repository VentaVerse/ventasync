<x-guest-layout title="Nothing to open yet">
    <p class="auth__line">Your user group cannot open any page yet. Ask an administrator to give your group Read on the pages you need.</p>

    <form class="auth__form" method="POST" action="{{ route('logout') }}">
        @csrf
        <x-ui.button type="submit" variant="primary" class="auth__submit">Sign out</x-ui.button>
    </form>
</x-guest-layout>
