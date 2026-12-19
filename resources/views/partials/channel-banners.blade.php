@php
    $__banners = [];

    try {
        $__only = isset($bannerOnly) && $bannerOnly !== null
            ? explode(':', (string) $bannerOnly, 2)[0]
            : null;

        $__credentialReasons = [
            'expired' => ['severity' => 'error', 'then' => 'Syncing is paused until you reconnect.'],
            'expiring' => ['severity' => 'warning', 'then' => 'Reconnect before it lapses or syncing will stop.'],
        ];
        $__workspace = app(\App\Support\ChannelWorkspace::class);

        $__open = [];

        foreach (app(\App\Channels\ChannelRegistry::class)->visibleCards(auth()->user()) as $__card) {
            $__open[$__card->id] = true;

            if ($__only !== null && $__card->id !== $__only) {
                continue;
            }

            $__s = $__workspace->stateWithReason($__card, $__card->id);
            $__spec = $__credentialReasons[$__s['reason'] ?? ''] ?? null;

            if ($__spec === null) {
                continue;
            }

            $__settings = 'ext.' . $__card->id . '.index';

            $__banners[] = [
                'label' => $__card->name . ': '
                    . \App\Support\ChannelWorkspace::badge($__s['state'], $__s['reason'])['label']
                    . '. ' . $__spec['then'],
                'severity' => $__spec['severity'],
                'href' => \Illuminate\Support\Facades\Route::has($__settings) ? route($__settings) : null,
            ];
        }

        foreach (app(\App\Channels\ChannelRegistry::class)->layoutBannerContributorsById() as $__id => $__c) {
            if (($__only !== null && $__id !== $__only) || ! isset($__open[$__id])) {
                continue;
            }

            foreach ($__c->layoutBanners() as $__b) {
                $__banners[] = $__b;
            }
        }
    } catch (\Throwable $e) {
        $__banners = [];
    }
@endphp

@if($__banners !== [])
    <div class="ch-banners">
        @foreach($__banners as $__banner)
            @php $__state = ['error' => 'bad', 'warning' => 'warn'][$__banner['severity'] ?? 'info'] ?? 'info'; @endphp
            <x-ui.banner :state="$__state">
                {{ $__banner['label'] ?? '' }}
                @if(!empty($__banner['href']))
                    <x-slot:action><x-ui.button :href="$__banner['href']">Open settings</x-ui.button></x-slot:action>
                @endif
            </x-ui.banner>
        @endforeach
    </div>
@endif
