{{-- The permission grid of a user group: rows grouped by section, each row a None / Read /
     Read/Write choice posted as name[key], a set-all for the whole grid and for each section, and
     a tally of the rows open in each section. A row that is not writable offers None and Read
     only. locked disables every choice and hides the set-alls. id names the grid for its set-all;
     a section is named ug-sec-{its id}. fit sizes each choice to its own label, for levels
     with longer names. --}}
@props([
    'sections' => [],
    'name' => 'perm',
    'locked' => false,
    'levels' => ['none' => 'None', 'read' => 'Read', 'rw' => 'Read/Write'],
    'title' => 'Pages',
    'id' => 'ug-all',
    'fit' => false,
])
@php
    $titleLower = mb_strtolower($title);
    $readOnly = array_intersect_key($levels, ['none' => true, 'read' => true]);
    $tiers = ['none' => null, 'read' => 'view', 'rw' => 'manage'];
@endphp
<div {{ $attributes->class(['ug-pages', 'ug-pages--fit' => $fit]) }} id="{{ $id }}">
    <div class="ug-pages__head">
        <div class="ug-pages__text">
            <h2 class="ug-pages__title">{{ $title }}</h2>
        </div>
        @unless ($locked)
            <div class="ug-pages__tools">
                <x-ui.permission-set-all :target="$id" :label="'Set all ' . $titleLower" :aria="'Set all ' . $titleLower . ' in this group'" :levels="$levels" />
            </div>
        @endunless
    </div>

    <div class="ug-list">
        @foreach ($sections as $section)
            @php
                $open = collect($section['rows'])->where('level', '!=', 'none')->count();
                $solo = ! empty($section['solo']) && count($section['rows']) === 1;
                $sectionId = 'ug-sec-' . $section['id'];
                $lastGroup = null;
            @endphp
            <section class="ug-block ug-sec @if ($solo) ug-sec--solo @endif" id="{{ $sectionId }}" data-ug-sec aria-label="{{ $section['label'] }}">
                @unless ($solo)
                    <div class="ug-block__head">
                        <div class="ug-block__text">
                            <h2 class="ug-block__title">{{ $section['label'] }} <span class="ug-sec__tally mono" data-ug-tally>{{ $open }} of {{ count($section['rows']) }}</span></h2>
                        </div>
                        @unless ($locked)
                            <div class="ug-block__tools">
                                <x-ui.permission-set-all :target="$sectionId" label="Set all" :aria="'Set all in ' . $section['label']" :levels="$levels" />
                            </div>
                        @endunless
                    </div>
                @endunless
                <div class="ug-block__body">
                    @foreach ($section['rows'] as $row)
                        @if (($row['group'] ?? null) !== null && $row['group'] !== $lastGroup)
                            <p class="ug-sub">{{ $row['group'] }}</p>
                            @php $lastGroup = $row['group']; @endphp
                        @endif
                        @php
                            $label = $solo ? $row['label'] : $section['label'] . ': ' . $row['label'];
                            $choices = $row['writable'] ? $levels : $readOnly;
                        @endphp
                        <div class="ug-row" data-ug-row data-level="{{ $row['level'] }}" data-key="{{ $row['key'] }}">
                            <div class="ug-row__text">
                                <span class="ug-row__name">{{ $row['label'] }}</span>
                            </div>
                            <div class="ug-seg @unless ($row['writable']) ug-seg--ro @endunless" role="radiogroup" aria-label="{{ $label }}">
                                @foreach ($choices as $value => $text)
                                    @php
                                        $tier = $tiers[$value] ?? null;
                                        $disabled = $locked || ($tier !== null && ! in_array($tier, $row['allow'] ?? [], true));
                                    @endphp
                                    <label class="ug-seg__opt" data-level="{{ $value }}">
                                        <input type="radio" class="ug-seg__input" name="{{ $name }}[{{ $row['key'] }}]" value="{{ $value }}"
                                               @checked($row['level'] === $value) @disabled($disabled)>
                                        <span>{{ $text }}</span>
                                    </label>
                                @endforeach
                                @unless ($row['writable'])
                                    <span class="ug-seg__none">Nothing to change</span>
                                @endunless
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
</div>
