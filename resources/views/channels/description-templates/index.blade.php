@extends('layouts.channel')
@section('title', $channelName . ' Description Templates')
@section('breadcrumb', 'Description Templates')

@section('content')
<div class="x-list-head">
    <div>
        <h1 class="x-page-title">Description Templates</h1>
        <p class="x-page-sub">Written once here, used by any listing on this store.</p>
    </div>
    @if($canManage)
        <x-blotter.button variant="primary" data-dt-new>New template</x-blotter.button>
    @endif
</div>

@if($templates->isEmpty())
    <x-blotter.empty title="No templates yet">
        @if($canManage)
            <x-slot:action>
                <x-blotter.button variant="primary" data-dt-new>New template</x-blotter.button>
            </x-slot:action>
        @endif
    </x-blotter.empty>
@else
    <x-blotter.table>
        <x-slot:head>
            <tr>
                <th scope="col">Name</th>
                <th scope="col">Description</th>
                <th scope="col">Used by</th>
                <th scope="col" class="x-td-actions"><span class="x-sr">Actions</span></th>
            </tr>
        </x-slot:head>
        @foreach($templates as $t)
            <tr>
                <td data-label="Name">{{ $t->name }}</td>
                <td data-label="Description">{{ \Illuminate\Support\Str::limit(trim(strip_tags((string) $t->body)), 120) }}</td>
                <td data-label="Used by">{{ $t->used_by !== '' ? $t->used_by : 'Not used' }}</td>
                <td class="x-td-actions">
                    @if($canManage)
                        <x-blotter.button size="sm" data-dt-edit
                                     data-dt-url="{{ $t->update_url }}"
                                     data-dt-name="{{ $t->name }}"
                                     data-dt-body="{{ $t->body }}">Edit</x-blotter.button>
                        <form method="POST" action="{{ $t->destroy_url }}"
                              data-confirm="Delete the template &quot;{{ $t->name }}&quot;?" data-confirm-verb="Delete">
                            @csrf @method('DELETE')
                            <x-blotter.button type="submit" size="sm" :disabled="$t->used_by !== ''">Delete</x-blotter.button>
                        </form>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-blotter.table>
@endif

@if($canManage)
    <div class="modal-backdrop" data-dt-modal>
        <div class="modal">
            <form method="POST" action="{{ $createUrl }}" data-dt-form>
                @csrf
                <input type="hidden" name="_method" value="POST" data-dt-method>
                <div class="modal-header">
                    <h3 data-dt-title>New template</h3>
                    <button type="button" class="modal-close" data-dt-cancel aria-label="Close">&times;</button>
                </div>
                <div class="dt-modal__body">
                    <div class="fm-fields">
                        <x-blotter.field label="Name" for="dt-name" name="name" :required="true" wide>
                            <x-blotter.input id="dt-name" name="name" maxlength="128" data-dt-field-name />
                        </x-blotter.field>
                        <x-blotter.field label="Description" for="dt-body" name="body" wide>
                            <x-blotter.textarea id="dt-body" name="body" rows="8" maxlength="20000" data-dt-field-body
                                           :class="$richText ? 'wysiwyg' : ''"></x-blotter.textarea>
                        </x-blotter.field>
                    </div>
                </div>
                <div class="dt-modal__foot">
                    <x-blotter.button type="button" data-dt-cancel>Cancel</x-blotter.button>
                    <x-blotter.button type="submit" variant="primary">Save</x-blotter.button>
                </div>
            </form>
        </div>
    </div>
    @if($richText) @include('catalog.products.partials.wysiwyg') @endif
    @if($browseUrl)
        @include('partials.image-library-pick', ['browseUrl' => $browseUrl])
    @endif
@endif
@endsection
