@php
    $weightMin = (string) ($weightMin ?? '0.001');
@endphp
<section class="sheet card" data-filled-scope aria-labelledby="{{ $id }}-parcel-title">
    <div class="sheet__head">
        <h2 class="sheet__title" id="{{ $id }}-parcel-title">Parcel</h2>
        <x-channel.filled-mark :listing="$listing ?? null" key="parcel" />
    </div>
    <div class="chp-grid2">
        <x-ui.input name="weight" id="{{ $id }}-weight" label="Weight in kg" mono num type="number" step="0.001" min="{{ $weightMin }}" :value="old('weight', $listing->weight ?? '')" placeholder="{{ (float) ($catalog->weight ?? 0) }}" :disabled="! $canManage" />
        <x-ui.input name="package_length" id="{{ $id }}-length" label="Length in cm" mono num type="number" step="0.01" min="0.01" :value="old('package_length', $listing->package_length ?? '')" placeholder="{{ (float) ($catalog->length ?? 0) }}" :disabled="! $canManage" />
        <x-ui.input name="package_width" id="{{ $id }}-width" label="Width in cm" mono num type="number" step="0.01" min="0.01" :value="old('package_width', $listing->package_width ?? '')" placeholder="{{ (float) ($catalog->width ?? 0) }}" :disabled="! $canManage" />
        <x-ui.input name="package_height" id="{{ $id }}-height" label="Height in cm" mono num type="number" step="0.01" min="0.01" :value="old('package_height', $listing->package_height ?? '')" placeholder="{{ (float) ($catalog->height ?? 0) }}" :disabled="! $canManage" />
    </div>
</section>
