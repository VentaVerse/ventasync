@php
    $brand ??= null;
    $creating = $brand === null;
    $formId = 'brand-form';
    $list = route('brands.index');
    $backUrl = $creating ? $list : \App\Support\BackTo::safe(old('_return', $returnUrl ?? null), $list);
    $title = $creating ? 'New brand' : ($brand->name ?: 'Untitled brand');
    $saveLabel = $creating ? 'Create brand' : 'Save';
    $stamp = $creating ? null : new \Illuminate\Support\HtmlString('<span>ID <span class="mono">'.e($brand->brand_id).'</span></span>');
    $failed = $errors->any();
@endphp
<x-blotter.page :title="$title" :header="true" :trail="[['Brands', $backUrl]]" :stamp="$stamp" :legacy-confirm="false" :band="false">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$title" id="brand-more">
                <form method="POST" action="{{ route('brands.destroy', $brand->brand_id) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$title.'?'"
                        data-confirm-text="This cannot be undone."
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

    <form id="{{ $formId }}" method="POST" novalidate
          action="{{ $creating ? route('brands.store') : route('brands.update', $brand->brand_id) }}"
          data-save-mode="page" @if ($failed) data-start-dirty @endif>
        @csrf
        @unless ($creating)
            @method('PUT')
            <input type="hidden" name="_return" value="{{ $backUrl }}">
        @endunless
        <div class="pform pform--record">
            <div class="pform__main">
                <section class="sheet" aria-labelledby="brand-details-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="brand-details-title">Details</h2></div>
                    <div class="grid grid--2">
                        <x-ui.input name="name" label="Name" :value="$creating ? null : $brand->name" maxlength="64" autocomplete="off" required />
                        <x-ui.input name="sort_order" label="Sort order" inputmode="numeric" mono num
                            help="Brands with a lower number come first."
                            :value="$creating ? '0' : (string) (int) $brand->sort_order" />
                    </div>
                </section>
            </div>
        </div>
    </form>
</x-blotter.page>
