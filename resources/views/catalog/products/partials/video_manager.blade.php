@php
    $pvSaved = $productVideo ?? null;
    $pvPath = (string) old('video_path', $pvSaved['path'] ?? '');
    $pvName = (string) old('video_name', $pvSaved['name'] ?? '');
    $pvAi = (bool) old('video_ai', $pvSaved['aiGenerated'] ?? false);
    $pvHas = $pvPath !== '';
@endphp

<section class="sheet" aria-labelledby="sec-video">
    <div class="sheet__head">
        <h2 class="sheet__title" id="sec-video">Video</h2>
    </div>

    <div class="pv" data-product-video
         data-upload="{{ route('products.video.upload') }}"
         data-remove="{{ route('products.video.delete') }}"
         data-product="{{ (int) ($videoProductId ?? 0) }}"
         data-token="{{ (string) ($videoToken ?? '') }}">
        <input type="hidden" name="video_path" value="{{ $pvPath }}" data-pv-path>
        <input type="hidden" name="video_name" value="{{ $pvName }}" data-pv-name>

        <div class="pv__pick">
            <label class="btn btn--secondary btn--row" for="pv-file"><x-ui.icon name="video" />Choose file</label>
            <span class="pv__file mono" data-pv-readout>{{ $pvHas ? $pvName : 'No file chosen' }}</span>
            <x-ui.button variant="ghost" size="row" data-pv-remove :hidden="! $pvHas">Remove</x-ui.button>
            <input type="file" id="pv-file" class="sr-only" accept="video/mp4,video/quicktime" data-pv-input>
        </div>
        <p class="note note--under">MP4 or MOV.</p>
        <p class="field__error" id="pv-error" role="status" hidden></p>

        <div class="pv__now" data-pv-now @unless($pvHas) hidden @endunless>
            <video class="pv__player" data-pv-player controls preload="metadata"
                   src="{{ $pvSaved['url'] ?? '' }}"></video>
            <div class="pv__facts">
                <span class="pv__fact mono" data-pv-length>{{ $pvSaved['length'] ?? '' }}</span>
                <span class="pv__fact mono" data-pv-size>{{ $pvSaved['size'] ?? '' }}</span>
            </div>
        </div>

        <x-ui.checkbox name="video_ai" label="This video was made or helped by AI" :checked="$pvAi" />
    </div>
</section>
