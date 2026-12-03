@php
    $count = $templates->count();
    $line = $count === 0 ? 'Written once here, used by any listing on this store.' : ($count === 1 ? '1 template, used by any listing on this store.' : number_format($count).' templates, used by any listing on this store.');
@endphp
<x-channel.page title="Description Templates" :line="$line">
    @if($canManage && ! $templates->isEmpty())
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" data-dt-new data-open="dt-modal">New template</x-ui.button>
        </x-slot:actions>
    @endif

    @if($templates->isEmpty())
        <section class="sheet" aria-label="Description Templates">
            <x-ui.empty icon="file" title="No templates yet" line="Written once here, used by any listing on this store.">
                @if($canManage)
                    <x-ui.button variant="primary" icon="plus" data-dt-new data-open="dt-modal">New template</x-ui.button>
                @endif
            </x-ui.empty>
        </section>
    @else
        <x-ui.table caption="Description Templates" phone="cards" :rows="false" class="ch-dt">
            <x-slot:head>
                <tr>
                    <th>Name</th>
                    <th class="hide-phone">Description</th>
                    <th>Used by</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach($templates as $t)
                <tr>
                    <td data-label="Name">
                        @if($canManage)
                            <button type="button" class="rowlink ch-dt__name" data-dt-edit data-open="dt-modal"
                                    data-dt-url="{{ $t->update_url }}" data-dt-name="{{ $t->name }}" data-dt-body="{{ $t->body }}">{{ $t->name }}</button>
                        @else
                            <span class="rowlink">{{ $t->name }}</span>
                        @endif
                    </td>
                    <td class="hide-phone ch-dt__body" data-label="Description"><span class="ink-3">{{ \Illuminate\Support\Str::limit(trim(strip_tags((string) $t->body)), 120) }}</span></td>
                    <td data-label="Used by">@if($t->used_by !== ''){{ $t->used_by }}@else<span class="ink-3">Not used</span>@endif</td>
                    <td class="col-menu">
                        @if($canManage)
                            <x-ui.row-menu :label="'Actions for '.$t->name" :id="'dt-menu-'.$t->id">
                                <x-ui.menu-item icon="pencil" data-dt-edit data-open="dt-modal"
                                    data-dt-url="{{ $t->update_url }}" data-dt-name="{{ $t->name }}" data-dt-body="{{ $t->body }}">Edit</x-ui.menu-item>
                                <hr class="menu__sep">
                                <form method="POST" action="{{ $t->destroy_url }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger :disabled="$t->used_by !== ''"
                                        :title="$t->used_by !== '' ? 'In use: '.$t->used_by : null"
                                        :data-confirm="'Delete the template “'.$t->name.'”?'"
                                        data-confirm-text="This cannot be undone."
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
                            </x-ui.row-menu>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif

    @if($canManage)
        <x-ui.modal id="dt-modal" title="New template" size="wide" data-dt-modal>
            <form method="POST" action="{{ $createUrl }}" id="dt-form" data-dt-form novalidate>
                @csrf
                <input type="hidden" name="_method" value="POST" data-dt-method>
                <x-ui.input name="name" id="dt-name" label="Name" :required="true" maxlength="128" data-dt-field-name />
                <x-ui.field for="dt-body" label="Description">
                    <textarea id="dt-body" name="body" rows="8" maxlength="20000" data-dt-field-body @class(['input', 'textarea', 'wysiwyg' => $richText])></textarea>
                </x-ui.field>
            </form>
            <x-slot:foot>
                <x-ui.button data-close data-dt-cancel>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" form="dt-form">Save</x-ui.button>
            </x-slot:foot>
        </x-ui.modal>
        @if($richText) @include('catalog.products.partials.wysiwyg') @endif
        @if($browseUrl)
            <x-media-library />
        @endif
    @endif
</x-channel.page>
