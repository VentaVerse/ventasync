{{-- The theme boot, inline in <head> so the theme is set before the first paint. The choice
     (light, dark or system) is kept in this browser only, under themeKey; "system" follows the
     device live. theme is the default before a choice is kept.

     It sets no global. The mode is on <html> as data-theme-mode; a script asks for another with
     a ui:theme-set event on document (detail: { mode }), and every change dispatches ui:theme
     (detail: { mode }).

     Content Security Policy: the script carries Vite::cspNonce() when one is set. An app
     with a strict policy calls Vite::useCspNonce() (in a middleware, before the response is
     built); without a nonce such a policy blocks it, the page shows the default theme, and the
     theme buttons do nothing. --}}
@props(['theme' => 'light', 'themeKey' => 'admin-theme'])
@php
    $themeDefault = in_array($theme, ['light', 'dark', 'system'], true) ? $theme : 'light';
    $themeKey = (string) $themeKey;
    $nonce = \Illuminate\Support\Facades\Vite::cspNonce();
@endphp
<script @if ($nonce) nonce="{{ $nonce }}" @endif>
(function () {
    var key = @json($themeKey), fallback = @json($themeDefault), modes = ['light', 'dark', 'system'];
    var root = document.documentElement, mode = null;
    try { mode = window.localStorage.getItem(key); } catch (e) { mode = null; }
    if (modes.indexOf(mode) < 0) mode = fallback;
    var query = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
    function apply() {
        var dark = mode === 'dark' || (mode === 'system' && !!query && query.matches);
        root.setAttribute('data-theme', dark ? 'dark' : 'light');
        root.setAttribute('data-theme-mode', mode);
        document.dispatchEvent(new CustomEvent('ui:theme', { detail: { mode: mode } }));
    }
    apply();
    if (query) {
        var follow = function () { if (mode === 'system') apply(); };
        if (query.addEventListener) query.addEventListener('change', follow); else query.addListener(follow);
    }
    document.addEventListener('ui:theme-set', function (ev) {
        var next = ev.detail && ev.detail.mode;
        if (modes.indexOf(next) < 0) return;
        mode = next;
        try { window.localStorage.setItem(key, next); } catch (e) { /* kept for this page only */ }
        apply();
    });
})();
</script>
