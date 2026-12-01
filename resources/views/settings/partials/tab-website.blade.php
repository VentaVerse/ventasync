@php
    $marks = [
        [
            'key' => 'logo', 'title' => 'Logo', 'line' => 'Shown in the sidebar and on the sign-in screen.',
            'path' => $setting->logo_path, 'accept' => 'image/png,image/jpeg,image/webp,image/svg+xml',
            'maxKb' => 2048, 'kinds' => 'PNG, JPG, WebP or SVG', 'help' => 'PNG, JPG, WebP or SVG, up to 2 MB.',
            'remove' => 'Remove logo', 'confirm' => 'Remove the uploaded logo?', 'confirmText' => 'The sidebar and the sign-in screen go back to the VentaSync logo.',
        ],
        [
            'key' => 'favicon', 'title' => 'Browser icon', 'line' => 'The small icon on the browser tab.',
            'path' => $setting->favicon_path, 'accept' => 'image/png,image/jpeg,image/webp,image/svg+xml,image/x-icon,image/vnd.microsoft.icon,.ico',
            'maxKb' => 512, 'kinds' => 'PNG, SVG or ICO', 'help' => 'A square PNG, SVG or ICO, up to 512 KB.',
            'remove' => 'Remove browser icon', 'confirm' => 'Remove the uploaded browser icon?', 'confirmText' => 'The browser tab goes back to the VentaSync icon.',
        ],
    ];
@endphp
@foreach ($marks as $mark)
    <x-ui.settings-sheet :title="$mark['title']" :line="$mark['line']" :id="'sheet-'.$mark['key']">
        <div class="set-sheet__row">
            <span class="set-mark__now">
                <span class="set-mark__pic">
                    <span class="st-brandnow" @unless ($mark['path']) hidden @endunless>
                        <img id="st-{{ $mark['key'] }}-img" alt="{{ $mark['title'] }}" src="{{ $mark['path'] ? asset('storage/'.$mark['path']) : '' }}">
                        <span class="st-brand__cap sr-only">{{ $mark['path'] ? 'Saved' : 'Not saved yet' }}</span>
                    </span>
                    @unless ($mark['path'])<span class="set-mark__none">None</span>@endunless
                </span>
                <span class="set-mark__what">{{ $mark['path'] ? 'Saved '.strtolower($mark['title']) : 'The VentaSync '.($mark['key'] === 'logo' ? 'logo' : 'icon').' is shown.' }}</span>
            </span>
            @if ($mark['path'] && ! $ro)
                <x-ui.button size="row" variant="ghost" type="submit" name="remove" :value="$mark['key']"
                    :data-confirm="$mark['confirm']" :data-confirm-text="$mark['confirmText']" data-confirm-label="Remove">{{ $mark['remove'] }}</x-ui.button>
            @endif
        </div>
        @unless ($ro)
            <div class="set-sheet__pad">
                <span class="set-file">
                    <label class="btn btn--secondary btn--row" for="st-{{ $mark['key'] }}"><x-ui.icon name="upload" />Choose file</label>
                    <span class="set-file__name" data-file-name-for="st-{{ $mark['key'] }}">No file chosen</span>
                    <button type="button" class="btn btn--ghost btn--row" data-file-reset="st-{{ $mark['key'] }}" hidden>Undo</button>
                    <input type="file" id="st-{{ $mark['key'] }}" name="{{ $mark['key'] }}" accept="{{ $mark['accept'] }}" class="st-file__input sr-only"
                        data-image-preview="st-{{ $mark['key'] }}-img" data-max-kb="{{ $mark['maxKb'] }}" data-kinds="{{ $mark['kinds'] }}"
                        aria-describedby="st-{{ $mark['key'] }}-error">
                </span>
                <p class="field__error" id="st-{{ $mark['key'] }}-error" role="status" hidden></p>
                @error($mark['key'])<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                <p class="note">{{ $mark['help'] }}</p>
            </div>
        @endunless
    </x-ui.settings-sheet>
@endforeach

<x-ui.settings-sheet title="Logo sizes" line="How tall the logo is drawn. Its width follows the column.">
    @foreach ([
        \App\Services\Media\LogoImage::NAV => 'In the sidebar',
        \App\Services\Media\LogoImage::LOGIN => 'On the sign-in screen',
    ] as $place => $label)
        <x-ui.input name="logo_{{ $place }}_h" id="st-logo-{{ $place }}-h" type="number" :label="$label" num mono suffix="px"
            :value="\App\Services\Media\LogoImage::height($place)"
            :min="\App\Services\Media\LogoImage::LIMITS['h'][0]" :max="\App\Services\Media\LogoImage::LIMITS['h'][1]" :readonly="$ro" />
    @endforeach
</x-ui.settings-sheet>

<x-ui.settings-sheet title="Picture sizes" line="The square copies pages and pushes use. Originals are never changed.">
    @foreach ([
        \App\Services\Media\ImageCache::THUMB => 'Thumbnail',
        \App\Services\Media\ImageCache::PREVIEW => 'Preview',
        \App\Services\Media\ImageCache::PUSH => 'Product',
    ] as $kind => $label)
        @php [$min, $max] = \App\Services\Media\ImageCache::LIMITS[$kind]; @endphp
        <x-ui.input name="image_{{ $kind }}_size" id="st-image-{{ $kind }}" type="number" :label="$label" num mono suffix="px"
            :value="$setting->{'image_' . $kind . '_size'} ?? \App\Services\Media\ImageCache::DEFAULTS[$kind]"
            :min="$min" :max="$max" :readonly="$ro" />
    @endforeach
</x-ui.settings-sheet>
