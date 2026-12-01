{{-- The Images tab: the product's pictures in order, the first marked Main, picked from the shared
     media library (product-images.js keeps images_json), then the product's one video. --}}
@php
    $pimOld = json_decode((string) old('images_json', ''), true);
    $pimInitial = is_array($pimOld) && $pimOld !== []
        ? array_values(array_filter(array_map(fn ($i) => is_array($i) ? (string) ($i['path'] ?? '') : (string) $i, $pimOld)))
        : ($productImages ?? []);
    $pimBrandId = (int) ($creating ? old('brand_id', 0) : $product->brand_id);
    $pimFolder = app(\App\Support\Media\MediaLibrary::class)->productFolder($pimBrandId > 0 ? $pimBrandId : null);
@endphp
<x-media-library />
<section class="sheet" aria-labelledby="product-photos-title"
         data-product-images
         data-initial="{{ json_encode(array_values($pimInitial)) }}"
         data-folder="{{ $pimFolder }}"
         data-folder-brand="{{ $pimBrandId > 0 ? $pimBrandId : '' }}"
         data-folder-url="{{ route('products.media_folder') }}">
    <div class="sheet__head">
        <h2 class="sheet__title" id="product-photos-title">Images</h2>
        <span class="help" tabindex="0" role="img" data-tip="Drag a picture to reorder. The first is the one the catalog and the stores show, marked Main."
            aria-label="About image order: drag a picture to reorder. The first is the one the catalog and the stores show, marked Main.">?</span>
        <div class="sheet__tools">
            <x-ui.button size="row" icon="plus" aria-haspopup="dialog" data-pim-browse data-media-pick="products">Add images</x-ui.button>
        </div>
    </div>
    <input type="hidden" name="images_json" data-pim-json value="{{ json_encode(array_values($pimInitial)) }}">
    @error('images_json')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
    <ol class="photos" data-pim-grid aria-label="Images, in order"></ol>
    <x-ui.empty icon="image" title="No images yet" line="Add images from the media library." class="empty--flush" data-pim-empty />
</section>

@include('catalog.products.partials.video_manager', $creating
    ? ['videoToken' => (string) \Illuminate\Support\Str::uuid(), 'videoProductId' => 0, 'productVideo' => null]
    : ['videoToken' => '', 'videoProductId' => (int) $product->product_id])

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"
        integrity="sha384-BSxuMLxX+FCbTdYec3TbXlnMGEEM2QXTFdtDaveen71o+jswm2J36+xFqp8k4VHM"
        crossorigin="anonymous" referrerpolicy="no-referrer"></script>
@endpush
