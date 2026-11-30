@extends('layouts.blotter')
@section('title', 'New brand')

@section('content')
<form method="POST" action="{{ route('brands.store') }}" class="fm-page" data-guard-unsaved>
    @csrf

    <div class="fm-flash" role="status" aria-live="polite">
        @if($errors->any())
            <div class="fm-note fm-note--fail">
                <div class="fm-note__body">Nothing was saved. Check the fields marked below.</div>
            </div>
        @endif
    </div>

    <div class="fm-head">
        <div class="fm-head__main">
            <a class="fm-back" href="{{ route('brands.index') }}" data-guard-leave>
                <x-blotter.icon name="chevron-left" size="14" /> Brands
            </a>
            <h1 class="fm-title">New brand</h1>
        </div>
    </div>

    <div class="fm-body">
        <div class="fm-col fm-col--main">

            <section class="fm-section">
                <div class="fm-section__head">
                    <h2 class="fm-section__title">General</h2>
                </div>

                <div class="fm-fields">
                    <x-blotter.field label="Name" for="brand_name_field" name="name" :required="true" wide>
                        <x-blotter.input id="brand_name_field" name="name" value="{{ old('name') }}" />
                    </x-blotter.field>
                </div>
            </section>
        </div>

        <div class="fm-col fm-col--side">

            <div class="fm-card">
                <div class="fm-card__head"><h2 class="fm-card__title">Details</h2></div>
                <div class="fm-card__body">
                    <x-blotter.field label="Sort order" for="sort_order" name="sort_order" hint="Lower numbers show first.">
                        <x-blotter.input id="sort_order" name="sort_order" class="fm-input--num" value="{{ old('sort_order', 0) }}" />
                    </x-blotter.field>
                </div>
            </div>
        </div>
    </div>

    <x-blotter.form-bar :cancel="route('brands.index')">
        <x-slot:note>Nothing is saved until you create the brand.</x-slot:note>
        <x-slot:primary><x-blotter.button type="submit" variant="primary">Create brand</x-blotter.button></x-slot:primary>
    </x-blotter.form-bar>
</form>
@endsection
