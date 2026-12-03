@php
    $rs = $state ?? null;
    $summary = $rs !== null && ! $rs->ready ? trim($rs->missingSummary()) : '';
    $fix = ($rs !== null && ! $rs->ready && (int) ($productId ?? 0) > 0)
        ? \App\Channels\Listings\GapLinks::action($rs->missing, (int) $productId)
        : null;
    $fixHref = ($fix !== null && ! $fix['onPage']) ? $fix['href'] : null;
@endphp
@if($rs !== null && ! $rs->ready)
    <tr class="cc-err-row chp-line chp-line--warn">
        <td class="chp-line__cell" colspan="{{ max(1, (int) ($cols ?? 1)) }}">
            <x-ui.icon name="alert" />
            <span><strong class="chp-line__lead">Needs details{{ $summary !== '' ? ':' : '' }}</strong>
            {{ $summary }}</span>
            @if($fixHref !== null)
                <a class="link chp-line__fix" href="{{ $fixHref }}">Fix in Master Catalog</a>
            @endif
        </td>
    </tr>
@endif
