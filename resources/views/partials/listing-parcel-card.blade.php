@php
    $weightMin = (string) ($weightMin ?? '0.001');
@endphp
<section class="sheet card" data-filled-scope aria-labelledby="{{ $id }}-parcel-title">
    <div class="sheet__head">
        <h2 class="sheet__title" id="{{ $id }}-parcel-title">Parcel</h2>
        <x-channel.filled-mark :listing="$listing ?? null" key="parcel" />
    </div>
    <div class="chp-grid2">
        <x-channel.field label="Weight in kg" for="{{ $id }}-weight" name="weight">
            <x-channel.input id="{{ $id }}-weight" name="weight" type="number" step="0.001" min="{{ $weightMin }}" class="mono num"
                        :value="old('weight', $listing->weight ?? '')"
                        placeholder="{{ (float) ($catalog->weight ?? 0) }}"
                        :disabled="! $canManage" />
        </x-channel.field>
        <x-channel.field label="Length in cm" for="{{ $id }}-length" name="package_length">
            <x-channel.input id="{{ $id }}-length" name="package_length" type="number" step="0.01" min="0.01" class="mono num"
                        :value="old('package_length', $listing->package_length ?? '')"
                        placeholder="{{ (float) ($catalog->length ?? 0) }}"
                        :disabled="! $canManage" />
        </x-channel.field>
        <x-channel.field label="Width in cm" for="{{ $id }}-width" name="package_width">
            <x-channel.input id="{{ $id }}-width" name="package_width" type="number" step="0.01" min="0.01" class="mono num"
                        :value="old('package_width', $listing->package_width ?? '')"
                        placeholder="{{ (float) ($catalog->width ?? 0) }}"
                        :disabled="! $canManage" />
        </x-channel.field>
        <x-channel.field label="Height in cm" for="{{ $id }}-height" name="package_height">
            <x-channel.input id="{{ $id }}-height" name="package_height" type="number" step="0.01" min="0.01" class="mono num"
                        :value="old('package_height', $listing->package_height ?? '')"
                        placeholder="{{ (float) ($catalog->height ?? 0) }}"
                        :disabled="! $canManage" />
        </x-channel.field>
    </div>
</section>
