@php
    $anchor = $anchor ?? null;
    $tiles = $tiles ?? array_map(fn ($url) => ['path' => '', 'url' => $url], $images ?? []);
    $editable = ($editable ?? false) && ($canManage ?? false);
    $imageCount = count($tiles);
    $imageOff = array_values(array_filter((array) ($imagesOff ?? [])));
    $imageWords = $imageCount === 0
        ? ($editable
            ? 'No pictures yet.'
            : 'The Master Catalog product has no images, so none go up.')
        : ''
            . ($fetchesOverWeb ? ' ' . $storeName . ' fetches them from VentaSync\'s address.' : '');

    $ownPaths = array_column($tiles, 'path');
    $catalogPaths = array_column($catalogTiles ?? [], 'path');
    $arrangement = $editable && $ownPaths !== $catalogPaths ? json_encode($ownPaths) : '';

@endphp
@if($editable)
    <x-media-library />
@endif
<section class="sheet chp-images"
         @if(!empty($anchor)) id="{{ $anchor }}" @endif
         @if($editable)
             data-listing-images
             data-browse-url="{{ $browseUrl }}"
             data-catalog="{{ json_encode(array_values($catalogTiles ?? [])) }}"
         @endif
         aria-labelledby="{{ ($anchor ?? 'lc-images') }}-title">
    <div class="sheet__head">
        <h2 class="sheet__title" id="{{ ($anchor ?? 'lc-images') }}-title">Images that go up</h2>
        @if($editable)
            <div class="sheet__tools">
                <x-ui.button size="row" icon="image" data-images-add>Add from library</x-ui.button>
                <x-ui.button size="row" data-images-reset hidden>Follow the Master Catalog</x-ui.button>
            </div>
        @endif
    </div>
    @if(! empty($imagesError))
        <p class="chp-bad">{{ $imagesError }}</p>
    @endif

    <p class="note chp-note" data-images-words>{{ $imageWords }}</p>

    @isset($watermarkOptions)
        <div class="chp-mark">
            <x-ui.field label="Watermark" for="{{ ($anchor ?? 'lc-images') }}-watermark" :error="$errors->first('watermark_template_id') ?: null" error-id="{{ ($anchor ?? 'lc-images') }}-watermark-error" data-filled-scope="">
                <x-slot:mark><x-channel.filled-mark :listing="$listing ?? null" key="watermark" /></x-slot:mark>
                <select id="{{ ($anchor ?? 'lc-images') }}-watermark" name="watermark_template_id" class="select" @disabled(!($canManage ?? false))>
                    <option value="">None</option>
                    @foreach($watermarkOptions as $option)
                        <option value="{{ $option->id }}" @selected((int) ($watermarkTemplateId ?? 0) === (int) $option->id)>{{ $option->name }}</option>
                    @endforeach
                </select>
            </x-ui.field>
            <label class="checkline">
                <input type="checkbox" class="check" name="watermark_all_images" value="1"
                       @checked($watermarkAllImages ?? false) @disabled(!($canManage ?? false))>
                <span>Apply to all images in a product</span>
            </label>
        </div>
    @endisset

    @if($editable)
        <input type="hidden" name="image_order" value="{{ $arrangement }}" data-images-input>
        <input type="hidden" name="image_off" value="{{ $imageOff === [] ? '' : json_encode($imageOff) }}" data-images-off-input>
        <ul class="lc-images lc-images--arrange" data-images-list
            aria-label="The pictures this listing sends, in order"
            aria-describedby="lc-images-help">
            @foreach($tiles as $i => $tile)
                @php $tileOff = in_array($tile['path'], $imageOff, true); @endphp
                <li class="lc-images__item{{ $tileOff ? ' lc-images__item--held' : '' }}"
                    data-path="{{ $tile['path'] }}" tabindex="{{ $i === 0 ? 0 : -1 }}"
                    @if($tileOff) data-off @endif
                    aria-label="Picture {{ $i + 1 }} of {{ $imageCount }}">
                    <img src="{{ $tile['url'] }}" alt="" loading="lazy" draggable="false">
                    <span class="lc-images__rank">{{ $i + 1 }}</span>
                    <span class="lc-images__held">Off</span>
                    <span class="lc-images__verbs">
                        <button type="button" class="lc-images__verb lc-images__verb--drop" data-images-drop tabindex="-1"
                                aria-label="Remove picture {{ $i + 1 }} from this listing">
                            <x-ui.icon name="x" />
                        </button>
                        <button type="button" class="lc-images__verb lc-images__verb--off" data-images-off tabindex="-1"
                                aria-label="{{ $tileOff ? 'Send picture ' . ($i + 1) . ' again' : 'Hold picture ' . ($i + 1) . ' back' }}">
                            <x-ui.icon name="eye" />
                        </button>
                    </span>
                </li>
            @endforeach
        </ul>
        <p class="sr-only" id="lc-images-help">Hold a picture and drag it where you want it. From the keyboard: the arrow keys move between pictures, the space bar picks one up and the arrow keys then move it, and Delete removes it.</p>
        <p class="sr-only" role="status" aria-live="polite" data-images-say></p>
    @elseif($imageCount > 0)
        <ul class="lc-images">
            @foreach($tiles as $i => $tile)
                <li class="lc-images__item{{ in_array($tile['path'], $imageOff, true) ? ' lc-images__item--held' : '' }}"><img src="{{ $tile['url'] }}" alt="" loading="lazy"></li>
            @endforeach
        </ul>
    @endif
</section>
