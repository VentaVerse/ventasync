@php
    $creating = $user === null;
    $formId = 'user-form';
    $list = route('users.index');
    $title = $creating ? 'New user' : $user->name;
    $saveLabel = $creating ? 'Create user' : 'Save';
    $isAdmin = ! $creating && ($user->userGroup->name ?? '') === 'Administrator';
    $isSelf = ! $creating && (int) auth()->id() === (int) $user->id;
    $mayDelete = ! $creating && ! $isAdmin && ! $isSelf;
    $hasAudit = ! $creating && Route::has('ext.audit.activity-log.index');
    $line = $creating ? null : 'Last signed in '.($user->last_login_at ? $user->last_login_at->format('Y-m-d H:i') : 'never').'.';
    $groupOptions = $groups->pluck('name', 'id')->all();
@endphp
<x-settings.shell active="users" :heading="$title" :line="$line" :trail="[['Users', $list]]">
    <x-slot:actions>
        @if ($hasAudit || $mayDelete)
            <x-ui.row-menu :label="'More actions for '.$title" id="user-more">
                @if ($hasAudit)
                    <x-ui.menu-item icon="history" :href="route('ext.audit.activity-log.index', ['user_id' => $user->id])">Activity log</x-ui.menu-item>
                @endif
                @if ($mayDelete)
                    @if ($hasAudit)<hr class="menu__sep">@endif
                    <form method="POST" action="{{ route('users.destroy', $user->id) }}" id="st-user-delete-form">
                        @csrf
                        @method('DELETE')
                        <x-ui.menu-item icon="trash" type="submit" danger
                            :data-confirm="'Delete '.$title.'?'"
                            data-confirm-text="Their sign-in stops working at once. This cannot be undone."
                            data-confirm-label="Delete">Delete</x-ui.menu-item>
                    </form>
                @endif
            </x-ui.row-menu>
        @endif
        <x-ui.save-actions :form="$formId" :save-label="$saveLabel" />
    </x-slot:actions>
    <x-slot:savebar>
        <x-ui.savebar :form="$formId" :cancel="$creating ? $list : null" :save-label="$saveLabel" />
    </x-slot:savebar>
    @if ($errors->any())
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved.</strong> Check the fields marked below.</x-ui.banner>
        </x-slot:banners>
    @endif

    <x-ui.form :id="$formId" :method="$creating ? 'POST' : 'PUT'" autocomplete="off"
        :action="$creating ? route('users.store') : route('users.update', $user->id)">
        <x-ui.settings-sheet title="Account" id="user-account-title">
            <x-ui.input name="name" id="st-user-name" label="Name" :value="$user?->name" maxlength="255" autocomplete="off" required />
            <x-ui.input name="username" id="st-user-username" label="Username" :value="$user?->username" maxlength="255" autocomplete="off" mono required
                help="What they type to sign in. Must be unique." />
            <x-ui.input name="email" id="st-user-email" type="email" label="Email" :value="$user?->email" maxlength="255" autocomplete="off" required />
            @if ($creating)
                <x-ui.input name="password" id="st-user-password" type="password" label="Password" autocomplete="new-password" required help="At least 6 characters. It is never shown again." />
                <x-ui.input name="password_confirmation" id="st-user-password2" type="password" label="Confirm password" autocomplete="new-password" required />
            @else
                @php $passwordError = $errors->first('password') ?: null; @endphp
                <div class="field" x-data="{ changing: {{ $passwordError ? 'true' : 'false' }} }">
                    <span class="label"><label for="st-user-password">Password</label></span>
                    <div x-show="!changing">
                        <x-ui.button size="row" x-on:click="changing = true">Change password</x-ui.button>
                    </div>
                    <template x-if="changing">
                        <div class="set-pass">
                            <input class="input" type="password" id="st-user-password" name="password" autocomplete="new-password"
                                placeholder="At least 6 characters" aria-label="New password" x-init="$nextTick(() => $el.focus())"
                                @if ($passwordError) aria-invalid="true" aria-describedby="st-user-password-error" @endif>
                            <input class="input" type="password" id="st-user-password2" name="password_confirmation" autocomplete="new-password"
                                placeholder="Type it again" aria-label="Confirm new password">
                        </div>
                    </template>
                    @if ($passwordError)
                        <p class="field__error" id="st-user-password-error"><x-ui.icon name="alert" />{{ $passwordError }}</p>
                    @endif
                </div>
            @endif
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Access" id="user-access-title" line="The group decides what this person may open and change.">
            <x-ui.select name="user_group_id" id="st-user-group" label="User group" :options="$groupOptions" :value="$user?->user_group_id" placeholder="Choose a group" required />
            @if ($isAdmin)
                <div class="set-sheet__pad"><p class="note">An Administrator account cannot be deleted. Move it to another group first to remove its access.</p></div>
            @elseif ($isSelf)
                <div class="set-sheet__pad"><p class="note">This is your own account, so it cannot delete itself.</p></div>
            @endif
        </x-ui.settings-sheet>
    </x-ui.form>
</x-settings.shell>
