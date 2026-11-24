@php $markupKey = \App\Channels\Listings\StatusMenu::markupOf($listing ?? null) ?? 'none'; @endphp
<td class="cc-col-markup" data-label="Markup"><span class="cc-markup{{ $markupKey === 'none' ? ' cc-markup--none' : '' }}">{{ \App\Channels\Listings\StatusMenu::markupLabel($markupKey) }}</span></td>
