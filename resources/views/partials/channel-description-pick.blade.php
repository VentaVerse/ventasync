<x-blotter.field :label="$label" :for="$id" :name="$name" wide data-filled-scope="">
    <x-slot:mark><x-channel.filled-mark :listing="$listing ?? null" :key="str_replace('_id', '', $name)" /></x-slot:mark>
    <div class="dt-pick">
        <div class="x-select-wrap">
            <select id="{{ $id }}" name="{{ $name }}" class="x-input" data-dtp-select @disabled(!$canManage)>
                <option value="">None</option>
                @foreach($options as $option)
                    <option value="{{ $option->id }}" @selected((int) $selected === (int) $option->id)>{{ $option->name }}</option>
                @endforeach
            </select>
            <x-blotter.icon name="chevron-down" size="14" class="x-select-wrap__chevron" />
        </div>
        @if($canManage)
            <x-blotter.button type="button" size="sm" data-dtp-add data-dtp-for="{{ $id }}" aria-label="New template">+</x-blotter.button>
        @endif
    </div>
</x-blotter.field>
