{{-- The theme switch: three buttons in a group, each pressed or not; no cycling button. The
     choice lives in this browser only. Drawn pressed for the configured default, and synced to
     the stored choice by the script. --}}
@props(['theme' => 'light'])
@php $default = (string) $theme; @endphp
<div {{ $attributes->class('theme') }} role="group" aria-label="Theme">
    @foreach (['light' => ['Light', 'sun'], 'dark' => ['Dark', 'moon'], 'system' => ['Match system', 'monitor']] as $mode => [$label, $icon])
        <button type="button" class="theme__opt" aria-pressed="{{ $mode === $default ? 'true' : 'false' }}" aria-label="{{ $label }}" title="{{ $label }}" data-theme-set="{{ $mode }}"><x-ui.icon :name="$icon" /></button>
    @endforeach
</div>
