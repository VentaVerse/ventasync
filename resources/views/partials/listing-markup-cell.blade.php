@php $markupKey = \App\Channels\Listings\StatusMenu::markupOf($listing ?? null) ?? 'none'; @endphp
<td class="chp-markup hide-phone" data-label="Markup"><span @class(['chp-markup__v', 'ink-3' => $markupKey === 'none'])>{{ \App\Channels\Listings\StatusMenu::markupLabel($markupKey) }}</span></td>
