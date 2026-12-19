@php
    $authCompany = ($appSetting->company_name ?? null) ?: 'VentaSync';
    $authLogo = filled($appSetting->logo_path ?? null) || \App\Services\Media\LogoImage::hasShipped()
        ? \App\Services\Media\LogoImage::show($appSetting->logo_path ?? null, \App\Services\Media\LogoImage::LOGIN)
        : null;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light">
<head>
    <x-layouts::admin.head :title="$title.' - '.$authCompany" :theme-key="\App\Support\AdminShell::THEME_KEY" />
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.app-icon')
    {{ $head ?? '' }}
</head>
<body class="auth">
<a class="skip" href="#content">Skip to content</a>
<div class="auth__theme"><x-layouts::admin.theme-switch /></div>
<main class="auth__main" id="content" tabindex="-1">
    <div class="auth__brand">
        @if ($authLogo)
            <img class="auth__logo" src="{{ $authLogo['url'] }}" @if ($authLogo['srcset']) srcset="{{ $authLogo['srcset'] }}" @endif width="{{ $authLogo['width'] }}" height="{{ $authLogo['height'] }}" alt="{{ $authCompany }}">
        @endif
        @if (filled($appSetting->company_name ?? null))
            <span class="auth__name">{{ $appSetting->company_name }}</span>
        @endif
    </div>
    <div class="auth__panel">
        <h1 class="auth__title">{{ $title }}</h1>
        {{ $slot }}
    </div>
    @isset($under)
        {{ $under }}
    @endisset
</main>
</body>
</html>
