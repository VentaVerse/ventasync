@php
    $creating = $group === null;
    $locked = ! $creating && strtolower((string) $group->name) === 'administrator';
    $formId = 'group-form';
    $list = route('user_groups.index');
    $title = $creating ? 'New user group' : $group->name;
    $saveLabel = $creating ? 'Create user group' : 'Save';
    $failed = $errors->any();
    $line = $creating ? null : ($locked ? 'Full access. ' : '') . match ((int) $members) {
        0 => 'No users hold this access yet.',
        1 => '1 user holds this access.',
        default => number_format((int) $members) . ' users hold this access.',
    };

    $count = ['rw' => 0, 'read' => 0, 'none' => 0];
    $total = 0;
    foreach ($sections as $section) {
        foreach ($section['rows'] as $row) {
            $count[$row['level']]++;
            $total++;
        }
    }

    $levels = [
        'none' => 'None',
        'read' => 'Read',
        'rw' => 'Read/Write',
    ];
@endphp
<x-settings.shell active="user_groups" :heading="$title" :line="$line" :trail="[['User groups', $list]]" wide>
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$title" id="group-more">
                <form method="POST" action="{{ route('user_groups.duplicate', $group->id) }}">
                    @csrf
                    <x-ui.menu-item icon="copy" type="submit">Duplicate</x-ui.menu-item>
                </form>
                @if (! $locked && (int) $members === 0)
                    <hr class="menu__sep">
                    <form method="POST" action="{{ route('user_groups.destroy', $group->id) }}">
                        @csrf
                        @method('DELETE')
                        <x-ui.menu-item icon="trash" type="submit" danger
                            :data-confirm="'Delete '.$title.'?'"
                            data-confirm-text="This cannot be undone."
                            data-confirm-label="Delete">Delete</x-ui.menu-item>
                    </form>
                @endif
            </x-ui.row-menu>
        @endunless
        @unless ($locked)
            <x-ui.save-actions :form="$formId" :save-label="$saveLabel" />
        @endunless
    </x-slot:actions>
    @unless ($locked)
        <x-slot:savebar>
            <x-ui.savebar :form="$formId" :cancel="$creating ? $list : null" :save-label="$saveLabel" />
        </x-slot:savebar>
    @endunless
    @if ($failed || $locked)
        <x-slot:banners>
            @if ($failed)
                <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved.</strong> {{ $errors->first('perm') ?: 'Check the fields marked below.' }}</x-ui.banner>
            @endif
            @if ($locked)
                <x-ui.banner state="info">Administrator holds every page at its highest level. It cannot be changed or deleted.</x-ui.banner>
            @endif
        </x-slot:banners>
    @endif

    <form id="{{ $formId }}" method="POST" novalidate class="ug-form"
          action="{{ $creating ? route('user_groups.store') : route('user_groups.update', $group->id) }}"
          data-save-mode="page" data-ug-form @if ($failed) data-start-dirty @endif>
        @csrf
        @unless ($creating)
            @method('PUT')
        @endunless

        <div class="ug-sum">
            <div class="ug-sum__fig">
                <span class="ug-sum__n mono">{{ $total }}</span>
                <span class="ug-sum__unit">pages</span>
                <span class="ug-sum__was">Each page is None, Read or Read/Write.</span>
            </div>
            <ul class="ug-sum__levels" aria-label="Pages at each level">
                @foreach (['rw' => 'Read/Write', 'read' => 'Read', 'none' => 'None'] as $lv => $label)
                    <li class="ug-sum__lv" data-level="{{ $lv }}">
                        <span class="ug-sum__mark" aria-hidden="true"></span>
                        <span>{{ $label }}</span>
                        <span class="ug-sum__c mono" data-ug-count="{{ $lv }}">{{ $count[$lv] }}</span>
                    </li>
                @endforeach
            </ul>
            <dl class="ug-sum__legend">
                <div><dt>Read</dt><dd>Open the page and see everything on it.</dd></div>
                <div><dt>Read/Write</dt><dd>Also add, change and delete anything on it.</dd></div>
            </dl>
        </div>

        <section class="ug-block" aria-labelledby="ug-group-title">
            <div class="ug-block__head"><h2 class="ug-block__title" id="ug-group-title">Group</h2></div>
            <div class="ug-block__body ug-block__body--pad">
                <x-ui.input name="name" label="Name" :value="old('name', $creating ? '' : $group->name)"
                    maxlength="255" autocomplete="off" required :readonly="$locked" />
            </div>
        </section>

        <div class="ug-pages" id="ug-all">
            <div class="ug-pages__head">
                <div class="ug-pages__text">
                    <h2 class="ug-pages__title">Pages</h2>
                    <div class="ug-rule @if ($locked) ug-rule--lock @endif">
                        <x-ui.icon :name="$locked ? 'lock' : 'info'" />
                        <p>{{ $locked ? 'Administrator holds every page. Nothing here can be changed.' : "A group can't be given more than the person editing it holds." }}</p>
                    </div>
                </div>
                @unless ($locked)
                    <div class="ug-pages__tools">
                        @include('settings.user_groups.partials.set-all', ['target' => 'ug-all', 'label' => 'Set all pages', 'aria' => 'Set all pages in this group'])
                    </div>
                @endunless
            </div>

            <div class="ug-list">
                @foreach ($sections as $section)
                    @php
                        $open = collect($section['rows'])->where('level', '!=', 'none')->count();
                        $solo = $section['solo'] && count($section['rows']) === 1;
                        $sectionId = 'ug-sec-' . $section['id'];
                        $lastGroup = null;
                    @endphp
                    <section class="ug-block ug-sec @if ($solo) ug-sec--solo @endif" id="{{ $sectionId }}" data-ug-sec aria-label="{{ $section['label'] }}">
                        @unless ($solo)
                            <div class="ug-block__head">
                                <div class="ug-block__text">
                                    <h2 class="ug-block__title">{{ $section['label'] }} <span class="ug-sec__tally mono" data-ug-tally>{{ $open }} of {{ count($section['rows']) }}</span></h2>
                                    @if ($section['note'])
                                        <p class="ug-block__line">{{ $section['note'] }}</p>
                                    @endif
                                </div>
                                @unless ($locked)
                                    <div class="ug-block__tools">
                                        @include('settings.user_groups.partials.set-all', ['target' => $sectionId, 'label' => 'Set all', 'aria' => 'Set all in ' . $section['label']])
                                    </div>
                                @endunless
                            </div>
                        @endunless
                        <div class="ug-block__body">
                            @foreach ($section['rows'] as $row)
                                @if ($row['group'] !== null && $row['group'] !== $lastGroup)
                                    <p class="ug-sub">{{ $row['group'] }}</p>
                                    @php $lastGroup = $row['group']; @endphp
                                @endif
                                @php
                                    $label = $solo ? $row['label'] : $section['label'] . ': ' . $row['label'];
                                    $choices = $row['writable'] ? $levels : ['none' => 'None', 'read' => 'Read'];
                                @endphp
                                <div class="ug-row" data-ug-row data-level="{{ $row['level'] }}" data-key="{{ $row['key'] }}">
                                    <div class="ug-row__text">
                                        <span class="ug-row__name">{{ $row['label'] }}</span>
                                        @if ($row['note'])
                                            <span class="ug-row__note">{{ $row['note'] }}</span>
                                        @endif
                                        @if ($row['warning'] !== '')
                                            <span class="ug-row__warn">Read/Write {{ $row['warning'] }}.</span>
                                        @endif
                                    </div>
                                    <div class="ug-seg @unless ($row['writable']) ug-seg--ro @endunless" role="radiogroup" aria-label="{{ $label }}">
                                        @foreach ($choices as $value => $text)
                                            @php
                                                $tier = ['none' => null, 'read' => 'view', 'rw' => 'manage'][$value];
                                                $disabled = $locked || ($tier !== null && ! in_array($tier, $row['allow'], true));
                                            @endphp
                                            <label class="ug-seg__opt" data-level="{{ $value }}">
                                                <input type="radio" class="ug-seg__input" name="perm[{{ $row['key'] }}]" value="{{ $value }}"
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
    </form>
</x-settings.shell>
