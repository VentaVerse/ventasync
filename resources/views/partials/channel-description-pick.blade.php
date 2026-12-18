<x-ui.field :label="$label" :for="$id" :error="$errors->first($name) ?: null" :error-id="$id.'-error'" data-filled-scope="">
    <x-slot:mark><x-channel.filled-mark :listing="$listing ?? null" :key="str_replace('_id', '', $name)" /></x-slot:mark>
    <div class="dt-pick">
        <select id="{{ $id }}" name="{{ $name }}" class="select" data-dtp-select>
            <option value="">None</option>
            @foreach($options as $option)
                <option value="{{ $option->id }}" @selected((int) $selected === (int) $option->id)>{{ $option->name }}</option>
            @endforeach
        </select>
        <x-ui.button icon="plus" label="New template" data-dtp-add data-dtp-for="{{ $id }}" />
    </div>
</x-ui.field>
