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
    @if ($failed)
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved.</strong> {{ $errors->first('perm') ?: 'Check the fields marked below.' }}</x-ui.banner>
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
        </div>

        <section class="ug-block" aria-labelledby="ug-group-title">
            <div class="ug-block__head"><h2 class="ug-block__title" id="ug-group-title">Group</h2></div>
            <div class="ug-block__body ug-block__body--pad">
                <x-ui.input name="name" label="Name" :value="old('name', $creating ? '' : $group->name)"
                    maxlength="255" autocomplete="off" required :readonly="$locked" />
            </div>
        </section>

        <x-ui.permission-matrix :sections="$sections" :locked="$locked" />
    </form>
</x-settings.shell>
