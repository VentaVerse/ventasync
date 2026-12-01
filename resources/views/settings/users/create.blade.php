@extends('layouts.settings')
@section('settings-item', 'users')
@section('title', 'New user')
@section('breadcrumb', 'New')

@section('content')
<form method="POST" action="{{ route('users.store') }}" class="fm-page" data-guard-unsaved>
    @csrf

    @include('partials.flash')

    @if($errors->any())
        <div class="fm-flash" role="status" aria-live="polite">
            <div class="fm-note fm-note--fail">
                <div class="fm-note__body">Nothing was saved. Check the fields marked below.</div>
            </div>
        </div>
    @endif

    <div class="fm-head">
        <div class="fm-head__main">
            <a class="fm-back" href="{{ route('users.index') }}" data-guard-leave>
                <x-blotter.icon name="chevron-left" size="14" /> Users
            </a>
            <h1 class="fm-title">New user</h1>
        </div>
    </div>

    <div class="fm-body">
        <div class="fm-col fm-col--main">

            <section class="fm-section">
                <div class="fm-section__head">
                    <h2 class="fm-section__title">Who they are</h2>
                </div>

                <div class="fm-fields fm-fields--2">
                    <x-blotter.field label="Name" for="st-user-name" name="name" :required="true">
                        <x-blotter.input id="st-user-name" name="name" maxlength="255" required
                                    autocomplete="name" value="{{ old('name') }}" />
                    </x-blotter.field>

                    <x-blotter.field label="Username" for="st-user-username" name="username" :required="true"
                                hint="What they type to sign in. Must be unique.">
                        <x-blotter.input id="st-user-username" name="username" maxlength="255" required
                                    autocomplete="off" value="{{ old('username') }}" />
                    </x-blotter.field>

                    <x-blotter.field label="Email" for="st-user-email" name="email" :required="true" wide>
                        <x-blotter.input type="email" id="st-user-email" name="email" maxlength="255" required
                                    autocomplete="email" value="{{ old('email') }}" />
                    </x-blotter.field>
                </div>
            </section>

            <section class="fm-section">
                <div class="fm-section__head">
                    <h2 class="fm-section__title">Password</h2>
                </div>
                <p class="fm-section__note">
                    At least 6 characters. Both boxes have to match. Nothing is ever shown back
                    here afterwards, so if it is forgotten the only way forward is to set a new one.
                </p>

                <div class="fm-fields fm-fields--2">
                    {{-- Never set a value attribute: a password box must not repopulate from old(). --}}
                    <x-blotter.field label="Password" for="st-user-password" name="password" :required="true">
                        <x-blotter.input type="password" id="st-user-password" name="password"
                                    required autocomplete="new-password" />
                    </x-blotter.field>

                    <x-blotter.field label="Confirm password" for="st-user-password2" name="password_confirmation" :required="true">
                        <x-blotter.input type="password" id="st-user-password2" name="password_confirmation"
                                    required autocomplete="new-password" />
                    </x-blotter.field>
                </div>
            </section>
        </div>

        <div class="fm-col fm-col--side">
            <div class="fm-card">
                <div class="fm-card__head"><h2 class="fm-card__title">Access</h2></div>
                <div class="fm-card__body">
                    <x-blotter.field label="User group" for="st-user-group" name="user_group_id" :required="true" wide
                                hint="The group decides what this person may open and change.">
                        <x-blotter.select id="st-user-group" name="user_group_id" required>
                            @foreach($groups as $g)
                                <option value="{{ $g->id }}" @selected((string) old('user_group_id') === (string) $g->id)>{{ $g->name }}</option>
                            @endforeach
                        </x-blotter.select>
                    </x-blotter.field>
                </div>
            </div>
        </div>
    </div>

    <x-blotter.form-bar :cancel="route('users.index')">
        <x-slot:note>Nothing is saved until you create the user.</x-slot:note>
        <x-slot:primary><x-blotter.button type="submit" variant="primary">Create user</x-blotter.button></x-slot:primary>
    </x-blotter.form-bar>
</form>
@endsection
