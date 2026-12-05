@props(['keys' => null, 'portal' => null, 'portalName' => null])
@php($docs = config('app.docs_url'))
<div {{ $attributes->class('kvs ch-source') }} role="group" aria-label="Where to get the keys">
    @if($keys && $portal)
        <div class="kv">
            <span class="ink-3">Get your keys</span>
            <span><a class="link" href="{{ $portal }}" target="_blank" rel="noopener">{{ $portalName }}</a></span>
        </div>
    @endif
    <div class="kv">
        <span class="ink-3">Documentation</span>
        <span><a class="link" href="{{ $docs }}" target="_blank" rel="noopener">VentaSync docs</a></span>
    </div>
</div>
