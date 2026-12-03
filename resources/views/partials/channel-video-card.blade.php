@php
    $cvOff = (bool) ($videoOff ?? false);
    $cvVideo = $video ?? null;
@endphp
<section class="sheet" @isset($anchor) id="{{ $anchor }}" @endisset aria-labelledby="{{ $anchor ?? 'cv' }}-title">
    <div class="sheet__head">
        <h2 class="sheet__title" id="{{ $anchor ?? 'cv' }}-title">Video on {{ $storeName }}</h2>
    </div>
    @if(! empty($videoError))
        <p class="chp-bad">{{ $videoError }}</p>
    @endif

    <div class="cv" data-listing-video
         data-upload="{{ $uploadUrl }}"
         data-product="{{ (int) $productId }}">

        <input type="hidden" name="video_path" value="{{ $cvVideo && $cvVideo['own'] ? $cvVideo['path'] : '' }}" data-cv-path>
        <input type="hidden" name="video_off" value="{{ $cvOff ? '1' : '0' }}" data-cv-off>

        @if($cvOff)
            <p class="note cv__none" data-cv-none>This store sends no video.</p>
        @elseif($cvVideo)
            <div class="cv__now" data-cv-now>
                <video class="cv__player" data-cv-player controls preload="metadata" src="{{ $cvVideo['url'] }}"></video>
                <div class="cv__facts">
                    <span class="cv__fact">{{ $cvVideo['length'] ?? 'Length unknown' }}</span>
                    <span class="cv__fact">{{ $cvVideo['size'] }}</span>
                    <span class="cv__fact cv__fact--from">{{ $cvVideo['own'] ? 'This store\'s own' : 'From the Master Catalog' }}</span>
                </div>
            </div>
        @else
            <p class="note cv__none" data-cv-none>No video on the Master Catalog product.</p>
        @endif

        @if($canManage)
            <div class="cv__verbs">
                <label class="btn btn--secondary btn--row cv__replace" for="cv-file-{{ (int) $productId }}"><x-ui.icon name="upload" />Upload</label>
                <input type="file" id="cv-file-{{ (int) $productId }}" class="cv__input"
                       accept="video/mp4,video/quicktime" data-cv-input>

                @if($cvVideo && $cvVideo['own'])
                    <button type="button" class="btn btn--ghost btn--row cv__verb" data-cv-revert>Back to the Master Catalog's</button>
                @endif

                @if($cvOff)
                    <button type="button" class="btn btn--ghost btn--row cv__verb" data-cv-send>Send the Master Catalog video</button>
                @elseif($cvVideo)
                    <button type="button" class="btn btn--ghost btn--row cv__verb" data-cv-drop>Send no video here</button>
                @endif
            </div>
            <p class="note cv__say" role="status" aria-live="polite" data-cv-say hidden></p>
        @endif
    </div>
</section>
