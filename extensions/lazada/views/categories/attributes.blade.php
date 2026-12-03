@php
    $canManageLazada = auth()->user()?->hasPermission('manage_lazada/category_attribute') ?? false;

    $attributes = $attributes ?? [];
    $requiredCount = collect($attributes)->filter(fn ($a) => !empty($a['required']))->count();
    $raw = $template && $template->template_body ? $template->template_body : null;
    $stamp = new \Illuminate\Support\HtmlString(
        '<span>Category <span class="mono">' . e($category->category_id) . '</span></span>'
        . '<span aria-hidden="true">&middot;</span><span>Region ' . e($region !== '' ? $region : 'Not set') . '</span>'
        . '<span aria-hidden="true">&middot;</span><span><span class="mono">' . count($attributes) . '</span> ' . (count($attributes) === 1 ? 'attribute' : 'attributes') . ($requiredCount > 0 ? ', <span class="mono">' . $requiredCount . '</span> required' : '') . '</span>'
        . '<span aria-hidden="true">&middot;</span><span>Last read ' . ($template && $template->fetched_at ? '<span class="mono">' . e($template->fetched_at->format('Y-m-d H:i')) . '</span>' : 'Never') . '</span>'
    );
@endphp
<x-channel.page :title="$category->name" line="What Lazada asks for on every product in this category." :stamp="$stamp"
    :trail="[['Categories', route('ext.lazada.categories.index')]]">
    @if($canManageLazada)
        <x-slot:actions>
            <form method="POST" action="{{ route('ext.lazada.categories.attributes.fetch', $category->category_id) }}" data-slow-action>
                @csrf
                <x-ui.button type="submit" variant="primary" icon="history">Read them from Lazada</x-ui.button>
            </form>
        </x-slot:actions>
    @endif

    @if(empty($attributes))
        <section class="sheet" aria-label="Attributes">
            <x-ui.empty icon="list" title="Nothing cached for this category yet"
                :line="$canManageLazada
                    ? 'Read them from Lazada and they will be listed here, ready to fill in on a listing.'
                    : 'Someone with the Lazada manage permission needs to read them from Lazada first.'" />
        </section>
    @else
        <x-ui.table caption="Attributes" :rows="false" class="ch-cats ch-attrs">
            <x-slot:head>
                <tr>
                    <th>Attribute</th>
                    <th class="ch-attrs__flag">Required</th>
                    <th class="ch-attrs__type hide-phone">Type</th>
                    <th class="num">Choices</th>
                </tr>
            </x-slot:head>
            @foreach($attributes as $attribute)
                <tr>
                    <td data-label="Attribute">
                        <span class="ch-cats__name">{{ $attribute['name'] }}</span>
                        <span class="ch-cats__sub mono">{{ $attribute['key'] }}</span>
                    </td>
                    <td class="ch-attrs__flag" data-label="Required">
                        @if($attribute['required'])<x-ui.badge state="warn">Required</x-ui.badge>@else<span class="ink-3">Optional</span>@endif
                    </td>
                    <td class="ch-attrs__type hide-phone" data-label="Type">{{ $attribute['input_type'] }}</td>
                    <td class="num" data-label="Choices">
                        @if(!empty($attribute['options']))<span class="mono">{{ count($attribute['options']) }}</span>@else<span class="ink-3">Free text</span>@endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif

    <section class="sheet ch-attrs__debug" aria-labelledby="attrs-debug-title">
        <div class="sheet__head"><h2 class="sheet__title" id="attrs-debug-title">If the list looks wrong</h2></div>
        <details class="ch-fold">
            <summary>Exactly what Lazada sent back</summary>
            @if($raw)
                <pre class="ch-pre">{{ json_encode($raw, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
            @else
                <p class="note">Nothing cached yet.</p>
            @endif
        </details>
        <details class="ch-fold">
            <summary>The last few times we asked ({{ $logs->count() }})</summary>
            @if($logs->isEmpty())
                <p class="note">No calls recorded yet.</p>
            @else
                <div class="tscroll">
                    <table class="table ch-attrs__log">
                        <caption class="sr-only">Recent calls for this category</caption>
                        <thead>
                            <tr>
                                <th class="ch-attrs__when">When</th>
                                <th>Result</th>
                                <th>Status</th>
                                <th>What we asked for</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($logs as $log)
                                <tr>
                                    <td class="ch-attrs__when"><span class="mono">{{ $log->created_at }}</span></td>
                                    <td>@if($log->ok)<x-ui.badge state="good">OK</x-ui.badge>@else<x-ui.badge state="bad">Failed</x-ui.badge>@endif</td>
                                    <td><span class="mono">{{ $log->response_status ?? 'None' }}</span></td>
                                    <td><pre class="ch-pre">{{ json_encode($log->request_params, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </details>
    </section>

    <x-channel.progress id="lazada-page-progress" title="Talking to Lazada" />
</x-channel.page>
