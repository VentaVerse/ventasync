@php
    $canManage = auth()->user()?->hasPermission('manage_settings/extension') ?? false;
    $canUpload = $canManage && \App\Plans\Plan::allowsUploads();
    $manager = app(\App\Extensions\ExtensionManager::class);
    $settingsRoute = fn (array $ext) => $ext['enabled']
        && ($route = $manager->getManifest($ext['id'])['settings']['route'] ?? null)
        && \App\Support\Navigation::allows($route) ? $route : null;
    $rows = collect($extensions);
    $enabled = $rows->where('enabled', true)->count();
    $installed = $rows->where('installed', true)->count();
    $line = number_format($rows->count()).' on this server, '.number_format($installed).' installed, '.number_format($enabled).' running.';
    $uploadFailed = $errors->has('file');
@endphp
<x-settings.shell active="extensions" :line="$line" wide>
    @if ($canManage)
        <x-slot:actions>
            <form method="POST" action="{{ route('extensions.refresh') }}">
                @csrf
                <x-ui.button type="submit">Refresh</x-ui.button>
            </form>
            @if ($canUpload)
                <x-ui.button variant="primary" icon="upload" data-open="ext-install">Install extension</x-ui.button>
            @endif
        </x-slot:actions>
    @endif

    @if ($rows->isEmpty())
        <section class="sheet" aria-label="Extensions">
            <x-ui.empty icon="plug" title="No extensions on this server" line="An extension is a folder under extensions/ with an extension.json. Upload a package to add one.">
                @if ($canUpload)
                    <x-ui.button variant="primary" icon="upload" data-open="ext-install">Install extension</x-ui.button>
                @endif
            </x-ui.empty>
        </section>
    @else
        <x-ui.table caption="Extensions" class="table-extensions">
            <x-slot:head>
                <tr>
                    <th>Extension</th>
                    <th class="hide-phone">Author</th>
                    <th class="col-status">State</th>
                    <th class="num hide-phone">Data</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($rows as $ext)
                @php
                    [$stateLabel, $stateTone] = $ext['locked']
                        ? ['Not in your plan', 'neutral']
                        : (! $ext['installed'] ? ['Not installed', 'warn'] : ($ext['enabled'] ? ['Enabled', 'good'] : ['Disabled', 'neutral']));
                    $rowCount = array_sum($ext['data']);
                    $settingsAt = $settingsRoute($ext);
                    $settingsUrl = $settingsAt ? route($settingsAt) : null;
                    $key = $ext['id'];
                @endphp
                <tr id="{{ $key }}" data-extension="{{ $key }}">
                    <td>
                        @if ($settingsAt)
                            <a class="rowlink" href="{{ $settingsUrl }}">{{ $ext['name'] }}</a>
                        @else
                            <span class="ext-name">{{ $ext['name'] }}</span>
                        @endif
                        <span class="rowsub mono">{{ $ext['version'] }}</span>
                    </td>
                    <td class="hide-phone">{{ $ext['author'] ?: 'Not stated' }}</td>
                    <td class="col-status"><x-ui.badge :state="$stateTone">{{ $stateLabel }}</x-ui.badge></td>
                    <td class="num hide-phone">
                        @if ($rowCount > 0)<span class="mono">{{ number_format($rowCount) }}</span> {{ Str::plural('row', $rowCount) }}@else<span class="note">None</span>@endif
                    </td>
                    <td class="col-menu">
                        @if (! $ext['locked'] && ($canManage || $settingsAt))
                            <x-ui.row-menu :label="'Actions for '.$ext['name']" :id="'ext-menu-'.$key">
                                @if ($settingsAt)
                                    <x-ui.menu-item icon="settings" :href="$settingsUrl">Settings</x-ui.menu-item>
                                @endif
                                @if ($canManage && $ext['installed'])
                                    <form method="POST" action="{{ route('extensions.toggle', $key) }}">
                                        @csrf
                                        @if ($ext['enabled'])
                                            <x-ui.menu-item icon="x" type="submit"
                                                :data-confirm="'Disable '.$ext['name'].'?'"
                                                data-confirm-text="Its pages stop being reachable. Its data and every group's access to it are kept for when it is enabled again."
                                                data-confirm-label="Disable">Disable</x-ui.menu-item>
                                        @else
                                            <x-ui.menu-item icon="check" type="submit"
                                                :data-confirm="'Enable '.$ext['name'].'?'"
                                                data-confirm-text="Its pages become reachable and its permissions come back to the user group pages."
                                                data-confirm-label="Enable">Enable</x-ui.menu-item>
                                        @endif
                                    </form>
                                    <hr class="menu__sep">
                                    <form method="POST" action="{{ route('extensions.uninstall', $key) }}">
                                        @csrf
                                        @method('DELETE')
                                        <x-ui.menu-item icon="trash" type="submit" danger
                                            :data-confirm="'Uninstall '.$ext['name'].'?'"
                                            data-confirm-text="Its pages and permissions are removed. Its data is kept for when it is installed again."
                                            data-confirm-label="Uninstall">Uninstall</x-ui.menu-item>
                                    </form>
                                @elseif ($canManage)
                                    <form method="POST" action="{{ route('extensions.reinstall', $key) }}">
                                        @csrf
                                        <x-ui.menu-item icon="plus" type="submit"
                                            :data-confirm="'Install '.$ext['name'].'?'"
                                            data-confirm-text="Its database migrations run now. It arrives disabled; enable it afterwards to switch it on."
                                            data-confirm-label="Install">Install</x-ui.menu-item>
                                    </form>
                                    @if ($rowCount > 0)
                                        <hr class="menu__sep">
                                        <x-ui.menu-item icon="trash" danger :data-open="'ext-wipe-'.$key">Delete its data</x-ui.menu-item>
                                    @endif
                                @endif
                            </x-ui.row-menu>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif

    @if ($canManage)
        @foreach ($rows as $ext)
            @if (! $ext['locked'] && ! $ext['installed'] && array_sum($ext['data']) > 0)
                @php $wipe = 'ext-wipe-'.$ext['id']; @endphp
                <x-ui.modal :id="$wipe" :title="'Delete '.$ext['name'].'\'s data?'">
                    <form method="POST" action="{{ route('extensions.delete_data', $ext['id']) }}" id="{{ $wipe }}-form" class="ext-wipe">
                        @csrf
                        <p class="note">These go for good. This cannot be undone.</p>
                        <dl class="ext-wipe__list">
                            @foreach ($ext['data'] as $table => $count)
                                <div><dt>{{ $table }}</dt><dd class="mono">{{ number_format($count) }}</dd></div>
                            @endforeach
                        </dl>
                        <x-ui.input name="confirm" :id="$wipe.'-name'" :label="'Type '.$ext['name'].' to confirm'" autocomplete="off" required />
                    </form>
                    <x-slot:foot>
                        <x-ui.button data-close>Cancel</x-ui.button>
                        <x-ui.button type="submit" variant="danger" :form="$wipe.'-form'">Delete data</x-ui.button>
                    </x-slot:foot>
                </x-ui.modal>
            @endif
        @endforeach
    @endif

    @if ($canUpload)
        <x-ui.modal id="ext-install" title="Install extension" :open="$uploadFailed">
            <form method="POST" action="{{ route('extensions.install') }}" enctype="multipart/form-data" id="ext-install-form" class="ext-wipe">
                @csrf
                <p class="note">An .erpx or .zip package with an extension.json, up to 50 MB. Its files are unpacked, its migrations run, and it arrives disabled.</p>
                <span class="set-file">
                    <label class="btn btn--secondary btn--row" for="st-ext-file"><x-ui.icon name="upload" />Choose file</label>
                    <span class="set-file__name" data-file-name-for="st-ext-file">No file chosen</span>
                    <input type="file" id="st-ext-file" name="file" accept=".erpx,.zip" class="st-file__input sr-only" required aria-describedby="st-ext-file-error">
                </span>
                <p class="field__error" id="st-ext-file-error" role="status" hidden></p>
                @error('file')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
            </form>
            <x-slot:foot>
                <x-ui.button data-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" form="ext-install-form">Install</x-ui.button>
            </x-slot:foot>
        </x-ui.modal>
    @endif
</x-settings.shell>
