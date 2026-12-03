@php
    $canManage = $canManage ?? true;
    $rows = $rows ?? [];
    $saved = $saved ?? [];
@endphp
@if(!empty($rows))
    @if(($template ?? null) && $template->fetched_at)
        <p class="note chp-note">Last read from TikTok Shop <span class="mono">{{ $template->fetched_at->format('Y-m-d H:i') }}</span>.</p>
    @endif
    <div class="chp-attrs">
        @foreach($rows as $row)
            @php
                $key = (string) $row['key'];
                $value = old('attributes.' . $key, $saved[$key] ?? '');
                $controlId = 'tt-attr-' . \Illuminate\Support\Str::slug($key, '-');
                $isSelect = !empty($row['options']);
                $attrError = $errors->first('attributes.' . $key);
            @endphp
            <div class="field chp-attr">
                <span class="label">
                    <label for="{{ $controlId }}">{{ $row['name'] }}</label>
                    @if($row['required'])<span class="req" aria-hidden="true">*</span><span class="sr-only">(required)</span>@endif
                    <span class="chp-attr__key">TikTok attribute {{ $key }}</span>
                </span>
                @if($isSelect)
                    <select id="{{ $controlId }}" name="attributes[{{ $key }}]" class="select" @disabled(!$canManage)>
                        <option value="">Not set</option>
                        @foreach($row['options'] as $opt)
                            <option value="{{ $opt['id'] !== '' ? $opt['id'] : $opt['name'] }}"
                                    @selected((string) $value === (string) $opt['id'] || (string) $value === (string) $opt['name'])>{{ $opt['name'] }}</option>
                        @endforeach
                    </select>
                @else
                    <input id="{{ $controlId }}" name="attributes[{{ $key }}]" class="input"
                           value="{{ $value }}" placeholder="Not set" @disabled(!$canManage)>
                @endif
                @if($attrError)
                    <p class="field__error"><x-ui.icon name="alert" />{{ $attrError }}</p>
                @endif
            </div>
        @endforeach
    </div>
@else
    <p class="note chp-note">{{ ($template ?? null) ? 'TikTok Shop asks nothing extra for this category.' : 'Pick a category and the attributes TikTok Shop asks for it appear here.' }}</p>
@endif
