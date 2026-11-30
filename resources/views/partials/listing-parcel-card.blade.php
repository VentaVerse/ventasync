@php
    $weightMin = (string) ($weightMin ?? '0.001');
@endphp
<section class="fm-section" data-filled-scope>
    <div class="fm-section__head">
        <h2 class="fm-section__title">Parcel</h2>
        <x-channel.filled-mark :listing="$listing ?? null" key="parcel" />
    </div>
    <div class="fm-fields">
        <x-blotter.field label="Weight in kg" for="{{ $id }}-weight" name="weight">
            <x-blotter.input id="{{ $id }}-weight" name="weight" type="number" step="0.001" min="{{ $weightMin }}"
                        :value="old('weight', $listing->weight ?? '')"
                        placeholder="{{ (float) ($catalog->weight ?? 0) }}"
                        :disabled="! $canManage" />
        </x-blotter.field>
        <x-blotter.field label="Length in cm" for="{{ $id }}-length" name="package_length">
            <x-blotter.input id="{{ $id }}-length" name="package_length" type="number" step="0.01" min="0.01"
                        :value="old('package_length', $listing->package_length ?? '')"
                        placeholder="{{ (float) ($catalog->length ?? 0) }}"
                        :disabled="! $canManage" />
        </x-blotter.field>
        <x-blotter.field label="Width in cm" for="{{ $id }}-width" name="package_width">
            <x-blotter.input id="{{ $id }}-width" name="package_width" type="number" step="0.01" min="0.01"
                        :value="old('package_width', $listing->package_width ?? '')"
                        placeholder="{{ (float) ($catalog->width ?? 0) }}"
                        :disabled="! $canManage" />
        </x-blotter.field>
        <x-blotter.field label="Height in cm" for="{{ $id }}-height" name="package_height">
            <x-blotter.input id="{{ $id }}-height" name="package_height" type="number" step="0.01" min="0.01"
                        :value="old('package_height', $listing->package_height ?? '')"
                        placeholder="{{ (float) ($catalog->height ?? 0) }}"
                        :disabled="! $canManage" />
        </x-blotter.field>
    </div>
</section>
