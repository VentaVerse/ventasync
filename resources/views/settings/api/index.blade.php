@php
    $canManage = auth()->user()?->hasPermission('manage_settings/api_client') ?? false;
    $newToken = session('new_token');
    $total = $clients->count();
    $line = 'Other software that talks to VentaSync. Each token opens only what it is granted.';
@endphp
<x-settings.shell active="api_clients" :line="$line" wide>
    @if ($canManage)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="route('api_clients.create')">New application</x-ui.button>
        </x-slot:actions>
    @endif

    @if ($total === 0)
        <section class="sheet" aria-label="API applications">
            <x-ui.empty icon="key" title="No API applications yet" line="Add one for each piece of software that reads or writes through the API, with only the access it needs.">
                @if ($canManage)
                    <x-ui.button variant="primary" icon="plus" :href="route('api_clients.create')">New application</x-ui.button>
                @endif
            </x-ui.empty>
        </section>
    @else
        <x-ui.table caption="API applications" class="table-api-clients">
            <x-slot:head>
                <tr>
                    <th>Name</th>
                    <th class="num hide-phone">Permissions</th>
                    <th class="col-status">Expires</th>
                    <th class="hide-phone">Created</th>
                    <th class="hide-phone">Last used</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($clients as $row)
                @php
                    $client = $row->model;
                    $id = (int) $client->id;
                    $scopeCount = is_array($row->scopes) ? count($row->scopes) : 0;
                    $expired = $row->expires_at && $row->expires_at->isPast();
                    $edit = route('api_clients.edit', $id);
                @endphp
                <tr data-client="{{ $id }}">
                    <td>
                        @if ($canManage)
                            <a class="rowlink" href="{{ $edit }}">{{ $client->name }}</a>
                        @else
                            {{ $client->name }}
                        @endif
                    </td>
                    <td class="num hide-phone"><span class="mono">{{ $scopeCount }}</span></td>
                    <td class="col-status">
                        @if ($row->expires_at)
                            @if ($expired)
                                <x-ui.badge state="bad">Expired {{ $row->expires_at->format('Y-m-d') }}</x-ui.badge>
                            @else
                                <span class="mono">{{ $row->expires_at->format('Y-m-d') }}</span>
                            @endif
                        @else
                            <span class="note">No expiry</span>
                        @endif
                    </td>
                    <td class="hide-phone"><span class="mono">{{ $client->created_at?->format('Y-m-d') }}</span></td>
                    <td class="hide-phone">
                        @if ($row->last_used)
                            <span class="mono">{{ $row->last_used->format('Y-m-d H:i') }}</span>
                        @else
                            <span class="note">Never</span>
                        @endif
                    </td>
                    <td class="col-menu">
                        @if ($canManage)
                            <x-ui.row-menu :label="'Actions for '.$client->name" :id="'client-menu-'.$id">
                                <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                                <x-ui.menu-item icon="eye" data-open="st-token-modal" :data-token-view="route('api_clients.token', $id)" :data-token-name="$client->name">View token</x-ui.menu-item>
                                <form method="POST" action="{{ route('api_clients.rotate', $id) }}">
                                    @csrf
                                    <x-ui.menu-item icon="key" type="submit"
                                        :data-confirm="'Rotate the token for '.$client->name.'?'"
                                        data-confirm-text="The current token stops working the moment the new one is issued."
                                        data-confirm-label="Rotate">Rotate token</x-ui.menu-item>
                                </form>
                                <hr class="menu__sep">
                                <form method="POST" action="{{ route('api_clients.destroy', $id) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        :data-confirm="'Revoke '.$client->name.'?'"
                                        data-confirm-text="Its token stops working at once. This cannot be undone."
                                        data-confirm-label="Revoke">Revoke</x-ui.menu-item>
                                </form>
                            </x-ui.row-menu>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif

    @if ($canManage || $newToken)
        @include('settings.api.partials.token-modal', ['flash' => $newToken, 'flashName' => session('new_token_client')])
    @endif
</x-settings.shell>
