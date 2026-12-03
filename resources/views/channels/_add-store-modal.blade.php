<x-ui.modal id="add-store-modal" title="Add a store" :open="request()->boolean('add')" data-add-store-modal :data-add-store-auto="request()->boolean('add') ? '1' : null">
    <div class="ch-add" data-add-step="channel">
        <p class="note">Which channel is this store on?</p>
        <div class="ch-add__grid">
            @foreach($addable as $c)
                <button type="button" class="ch-add__tile" data-add-pick="{{ $c['id'] }}">
                    <span class="ch-logo" aria-hidden="true">
                        <span class="ch-logo__ltr">{{ mb_substr($c['name'], 0, 1) }}</span>
                        <img class="ch-logo__img" src="{{ \App\Extensions\ExtensionImages::url($c['id'], 'logo.png') }}" alt="" data-ch-logo>
                    </span>
                    <span class="ch-add__name">{{ $c['name'] }}</span>
                </button>
            @endforeach
        </div>
    </div>

    @foreach($addable as $c)
        <form method="POST" action="{{ $c['route'] }}" class="ch-add" data-add-form="{{ $c['id'] }}" data-slow-action novalidate hidden>
            @csrf
            <button type="button" class="link ch-add__back" data-add-back>
                <x-ui.icon name="chevron-left" />Choose a different channel
            </button>
            <div class="ch-add__head">
                <span class="ch-logo ch-logo--sm" aria-hidden="true">
                    <span class="ch-logo__ltr">{{ mb_substr($c['name'], 0, 1) }}</span>
                    <img class="ch-logo__img" src="{{ \App\Extensions\ExtensionImages::url($c['id'], 'logo.png') }}" alt="" data-ch-logo>
                </span>
                <span class="ch-add__title">New {{ $c['name'] }} store</span>
            </div>
            <x-ui.input name="store_name" :id="'add-'.$c['id'].'-store_name'" label="Store name" :required="true"
                help="Your own name for this connection, how you and the reports will recognize it." />
            @foreach($c['fields'] as $field)
                <x-ui.input :name="$field['name']" :id="'add-'.$c['id'].'-'.$field['name']" :label="$field['label']" :type="$field['type'] ?? 'text'" :required="true"
                    :help="$field['hint'] ?? null" :placeholder="$field['placeholder'] ?? ''" />
            @endforeach
            <div class="form-acts">
                <x-ui.button data-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary">Create store</x-ui.button>
            </div>
        </form>
    @endforeach
</x-ui.modal>
