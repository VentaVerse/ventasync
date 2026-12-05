@php
    $appIconPath = rescue(fn () => \App\Models\Setting::singleton()->favicon_path, null, false);
@endphp
<link rel="icon" href="{{ filled($appIconPath) ? asset('storage/' . ltrim($appIconPath, '/')) : asset('images/brand/ventasync-icon.png') }}">
