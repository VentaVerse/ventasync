@php
    $positions = \App\Services\Media\Watermarker::POSITIONS;
    $stamp = $mode === 'edit' ? new \Illuminate\Support\HtmlString('<span>ID <span class="mono">'.e((string) $template->id).'</span></span>') : null;
@endphp
<x-channel.page :title="$mode === 'create' ? 'New watermark template' : $template->name" :stamp="$stamp" :trail="[['Watermarks', $indexUrl]]">
    <x-slot:actions>
        <x-ui.save-actions form="wm-form" save-label="Save template" />
    </x-slot:actions>
    <x-slot:savebar>
        <x-ui.savebar form="wm-form" save-label="Save template" :cancel="$mode === 'create' ? $indexUrl : null" />
    </x-slot:savebar>
    @if($errors->any())
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <form id="wm-form" method="POST" action="{{ $action }}" data-save-mode="page" novalidate
          data-wm-preview-url="{{ $previewUrl }}" @if($errors->any()) data-start-dirty @endif>
        @csrf
        @if($mode !== 'create') @method('PUT') @endif

        <div class="pform pform--record pform--main-first">
            <div class="pform__main">
                <section class="sheet" aria-labelledby="wm-mark-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="wm-mark-title">The mark</h2></div>
                    <div class="stack">
                        <x-ui.input name="name" id="wm-name" label="Name" :required="true" maxlength="120"
                            :value="$template->name" placeholder="Shop logo, bottom right"
                            help="What you will call it when choosing it on a listing." />

                        @php $wmPath = old('image_path', $template->image_path); @endphp
                        <x-ui.field for="wm-browse" label="Picture" :required="true" :error="$errors->first('image_path') ?: null"
                            help="A PNG with a transparent background. Where it is clear, the photograph shows through.">
                            <div class="wm-pick" data-wm-pick data-browse-url="{{ $browseUrl }}">
                                <input type="hidden" name="image_path" data-wm-path value="{{ $wmPath }}">
                                <span class="wm-chip wm-chip--lg" data-wm-mark>
                                    @if($wmPath)
                                        <img src="{{ \App\Support\Catalog\ProductImages::url($wmPath) }}" alt="">
                                    @endif
                                </span>
                                <x-ui.button id="wm-browse" icon="image" data-wm-browse>Choose from the library</x-ui.button>
                            </div>
                        </x-ui.field>
                    </div>
                </section>

                <section class="sheet" aria-labelledby="wm-where-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="wm-where-title">Where it sits</h2></div>
                    <div class="stack">
                        <x-ui.field for="wm-pos-{{ $positions[0] ?? 'top-left' }}" label="Position" :required="true" :error="$errors->first('position') ?: null">
                            <div class="wm-grid" role="radiogroup" aria-label="Position">
                                @foreach($positions as $p)
                                    <label class="wm-grid__cell">
                                        <input type="radio" id="wm-pos-{{ $p }}" name="position" value="{{ $p }}"
                                               @checked(old('position', $template->position ?: 'bottom-right') === $p)>
                                        <span class="sr-only">{{ ucfirst(str_replace('-', ' ', $p)) }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </x-ui.field>

                        @foreach([
                            ['wm-size', 'size_percent', 'Size', 1, 100, 1, false, old('size_percent', (int) round((float) $template->size_percent)), "How wide the mark is, as a share of the picture's shorter edge, so it looks the same on a square photo and a tall one. 100 fills the frame, which is how a border is made.", null],
                            ['wm-offset-x', 'offset_x_percent', 'Offset across', -50, 50, 0.5, true, old('offset_x_percent', (float) $template->offset_x_percent), 'Moves the mark left or right from its position, as a share of the shorter edge. Zero sits it flush against the position you picked.', ['Left', 'Right']],
                            ['wm-offset-y', 'offset_y_percent', 'Offset down', -50, 50, 0.5, true, old('offset_y_percent', (float) $template->offset_y_percent), 'Moves the mark up or down from its position, as a share of the shorter edge. Zero sits it flush against the position you picked.', ['Up', 'Down']],
                            ['wm-transparency', 'transparency', 'Transparency', 0, \App\Models\WatermarkTemplate::MAX_TRANSPARENCY, 5, false, old('transparency', $template->transparencyPercent()), '0 is the mark exactly as drawn. Higher lets more of the photograph show through it, without editing the file.', null],
                        ] as [$sId, $sName, $sLabel, $sMin, $sMax, $sStep, $sSigned, $sValue, $sHelp, $sEnds])
                            <x-ui.field :for="$sId" :label="$sLabel" :required="true" :help="$sHelp" :error="$errors->first($sName) ?: null">
                                <div @class(['wm-slider', 'wm-slider--signed' => $sSigned])>
                                    <input id="{{ $sId }}" class="wm-slider__range" type="range" name="{{ $sName }}"
                                           min="{{ $sMin }}" max="{{ $sMax }}" step="{{ $sStep }}" required data-wm-unit="%" @if($sSigned) data-wm-signed @endif
                                           value="{{ $sValue }}">
                                    <output class="wm-slider__value mono" for="{{ $sId }}" data-wm-readout></output>
                                    @if($sEnds)
                                        <span class="wm-slider__ends" aria-hidden="true"><span>{{ $sEnds[0] }}</span><span>{{ $sEnds[1] }}</span></span>
                                    @endif
                                </div>
                            </x-ui.field>
                        @endforeach
                    </div>
                </section>
            </div>

            <aside class="pform__side">
                <section class="sheet card" aria-labelledby="wm-preview-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="wm-preview-title">What the customer sees</h2></div>
                    <p class="note" data-wm-preview-note>A real photograph from your catalog, marked exactly as a push would mark it.</p>
                    <div class="wm-preview"><img data-wm-preview alt="" hidden></div>
                </section>
            </aside>
        </div>
    </form>
    <x-media-library />
</x-channel.page>
