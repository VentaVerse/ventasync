{{-- Everything an admin page's <head> holds: the same for the shell, the minimal frame and the
     sign-in pages. --}}
@props(['title' => '', 'theme' => 'light', 'themeKey' => 'admin-theme', 'styles' => []])
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ trim(strip_tags((string) $title)) }}</title>
<x-layouts::admin.theme-boot :theme="$theme" :theme-key="$themeKey" />
<x-layouts::admin.assets :styles="$styles" />
