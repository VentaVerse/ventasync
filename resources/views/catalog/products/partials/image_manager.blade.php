@php
  $pimOld = json_decode((string) old('images_json', ''), true);
  $pimInitial = is_array($pimOld) && $pimOld !== []
      ? array_values(array_filter(array_map(fn ($i) => is_array($i) ? (string) ($i['path'] ?? '') : (string) $i, $pimOld)))
      : ($productImages ?? []);
  $pimBrandId = (int) ($pimBrandId ?? 0);
  $pimFolder = app(\App\Support\Media\MediaLibrary::class)->productFolder($pimBrandId > 0 ? $pimBrandId : null);
@endphp

<x-media-library />
<section class="fm-section" aria-labelledby="sec-images"
         data-product-images
         data-initial="{{ json_encode(array_values($pimInitial)) }}"
         data-folder="{{ $pimFolder }}"
         data-folder-brand="{{ $pimBrandId > 0 ? $pimBrandId : '' }}"
         data-folder-url="{{ route('products.media_folder') }}">
    <div class="fm-section__head">
        <h2 class="fm-section__title" id="sec-images">Images</h2>
        <x-blotter.hint label="How image order works">Drag a tile to reorder. The first image is the one the
            catalog and the stores show, and it is marked Main.</x-blotter.hint>
        <div class="fm-section__aside">
            <x-blotter.button type="button" size="sm" data-pim-browse data-media-pick="products">
                <x-blotter.icon name="image" size="14" /> Browse library
            </x-blotter.button>
        </div>
    </div>

    <div class="fm-img">
        <input type="hidden" name="images_json" data-pim-json value="{{ json_encode(array_values($pimInitial)) }}">

        <div class="fm-img__grid" data-pim-grid></div>
        <div class="fm-img__empty" data-pim-empty>No images yet. Browse the library to add some.</div>
        @error('images_json')<div class="fm-error">{{ $message }}</div>@enderror
    </div>
</section>

<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"
        integrity="sha384-BSxuMLxX+FCbTdYec3TbXlnMGEEM2QXTFdtDaveen71o+jswm2J36+xFqp8k4VHM"
        crossorigin="anonymous" referrerpolicy="no-referrer"></script>
