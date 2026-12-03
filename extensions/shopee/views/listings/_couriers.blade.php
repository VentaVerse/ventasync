<div class="chp-couriers" id="{{ $id }}" data-couriers data-filled-scope>
    <div class="chp-couriers__head">
        <span class="label">
            <span>Couriers</span>
            @if($required)<span class="req" aria-hidden="true">*</span><span class="sr-only">(required)</span>
                <x-channel.help label="About the couriers">Which of Shopee's couriers this listing is offered on. Pick at least one.</x-channel.help>
            @endif
            <x-channel.filled-mark :listing="$listing ?? null" key="couriers" />
        </span>
        @if($refreshUrl)
            <x-ui.button size="row" data-list-refresh="{{ $refreshUrl }}">Refresh</x-ui.button>
        @endif
    </div>
    @if($refreshUrl)
        <p class="note chp-say" role="status" aria-live="polite" data-list-refresh-say></p>
    @endif
    @if($errors->has('logistic_ids'))
        <p class="field__error"><x-ui.icon name="alert" />{{ $errors->first('logistic_ids') }}</p>
    @endif
    <div class="chp-checks" data-courier-list data-savebar-part="couriers" @if($required) data-must-pick="Pick at least one courier." @endif @if(empty($logistics)) hidden @endif>
        @foreach($logistics as $l)
            <label class="checkline chp-check">
                <input type="checkbox" class="check" name="logistic_ids[]" value="{{ $l['logistic_id'] }}"
                       @checked(in_array((int) $l['logistic_id'], $selected, true)) @disabled(! $canManage)>
                <span class="gf-check__name">{{ $l['logistic_name'] }}</span>
                <span class="gf-check__id mono">{{ $l['logistic_id'] }}</span>
                @unless($l['enabled'])
                    <span class="gf-check__off">Off in Seller Centre</span>
                @endunless
            </label>
        @endforeach
    </div>
    <p class="note" data-courier-empty @unless(empty($logistics)) hidden @endunless>No couriers yet</p>
    <template data-courier-row>
        <label class="checkline chp-check">
            <input type="checkbox" class="check" name="logistic_ids[]" @disabled(! $canManage)>
            <span class="gf-check__name"></span>
            <span class="gf-check__id mono"></span>
            <span class="gf-check__off">Off in Seller Centre</span>
        </label>
    </template>
</div>
