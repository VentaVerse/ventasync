@php
    $category ??= null;
    $creating = $category === null;
    $formId = 'category-form';
    $list = route('categories.index');
    $backUrl = $creating ? $list : \App\Support\BackTo::safe(old('_return', $returnUrl ?? null), $list);
    $decode = fn ($v) => html_entity_decode((string) ($v ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $name = $creating ? '' : $decode($category->name);
    $title = $creating ? 'New category' : ($name !== '' ? $name : 'Untitled category');
    $saveLabel = $creating ? 'Create category' : 'Save';
    $stamp = $creating ? null : new \Illuminate\Support\HtmlString('<span>ID <span class="mono">'.e($category->category_id).'</span></span>');
    $parentOptions = ['0' => 'No parent'];
    foreach ($parents as $p) {
        $parentOptions[(string) $p->category_id] = $decode($p->name);
    }
    $descError = $errors->first('description') ?: null;
    $failed = $errors->any();
@endphp
<x-blotter.page :title="$title" :header="true" :trail="[['Categories', $backUrl]]" :stamp="$stamp" :legacy-confirm="false" :band="false">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$title" id="category-more">
                <form method="POST" action="{{ route('categories.destroy', $category->category_id) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$title.'?'"
                        data-confirm-text="This cannot be undone. Its products stay in the catalog without it."
                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                </form>
            </x-ui.row-menu>
        @endunless
        <x-ui.save-actions :form="$formId" :save-label="$saveLabel" />
    </x-slot:actions>
    <x-slot:savebar>
        <x-ui.savebar :form="$formId" :cancel="$creating ? $list : null" :save-label="$saveLabel" />
    </x-slot:savebar>
    @if ($failed)
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <form id="{{ $formId }}" method="POST" novalidate data-taxonomy-form
          action="{{ $creating ? route('categories.store') : route('categories.update', $category->category_id) }}"
          data-save-mode="page" @if ($failed) data-start-dirty @endif>
        @csrf
        @unless ($creating)
            @method('PUT')
            <input type="hidden" name="_return" value="{{ $backUrl }}">
        @endunless
        <div class="pform pform--record">
            <div class="pform__main">
                <section class="sheet" aria-labelledby="category-details-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="category-details-title">Details</h2></div>
                    <div class="grid grid--2">
                        <div class="span-all">
                            <x-ui.input name="name" label="Name" :value="$creating ? null : $name" maxlength="255" autocomplete="off" required />
                        </div>
                        <x-ui.select name="parent_id" label="Parent" :options="$parentOptions"
                            :value="$creating ? '0' : (string) (int) $category->parent_id" />
                        <x-ui.input name="sort_order" label="Sort order" inputmode="numeric" mono num
                            help="Categories with a lower number come first."
                            :value="$creating ? '0' : (string) (int) $category->sort_order" />
                        <x-ui.field class="span-all" for="f-description" label="Description" :error="$descError" error-id="f-description-error">
                            <textarea class="input textarea wysiwyg" id="f-description" name="description" rows="8"
                                @if ($descError) aria-invalid="true" aria-describedby="f-description-error" @endif>{{ old('description', $creating ? '' : $category->description) }}</textarea>
                        </x-ui.field>
                    </div>
                </section>
            </div>
            <aside class="pform__side" aria-label="Status">
                <section class="sheet card" aria-labelledby="category-status-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="category-status-title">Status</h2></div>
                    <x-ui.switch name="status" label="Enabled" :checked="$creating ? true : (string) $category->status === '1'" />
                    <p class="note note--after">Off hides this category from the storefront.</p>
                    @error('status')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                </section>
            </aside>
        </div>
    </form>

    @include('catalog.products.partials.wysiwyg')
    @push('admin-head')
        @stack('styles')
    @endpush
    @push('admin-scripts')
        @stack('scripts')
    @endpush
</x-blotter.page>
