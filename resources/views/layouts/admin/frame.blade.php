{{-- The minimal admin frame: the brand and the page body only. Used where the user is not
     known, so it shows no nav and no user data, and renders the same for everyone. --}}
@props(['title' => '', 'brand' => null, 'theme' => 'light', 'themeKey' => 'admin-theme', 'styles' => []])
@php $appName = (string) ($brand ?? config('app.name')); @endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $theme === 'dark' ? 'dark' : 'light' }}">
<head>
    <x-layouts::admin.head :title="$title" :theme="$theme" :theme-key="$themeKey" :styles="$styles" />
</head>
<body>
<div class="frame">
    <header class="frame__bar">
        <span class="nav__home">
            <span class="nav__mark" aria-hidden="true">{{ mb_strtoupper(mb_substr($appName, 0, 1)) }}</span>
            <span class="nav__name">{{ $appName }}</span>
        </span>
    </header>
    <main class="frame__body" id="content">
        <div class="phead">
            <div class="phead__body"><h1 class="phead__title">{{ $title }}</h1></div>
        </div>
        {{ $slot }}
    </main>
</div>
</body>
</html>
