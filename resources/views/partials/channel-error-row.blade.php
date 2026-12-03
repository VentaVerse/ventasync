@php
    $error = trim((string) ($error ?? ''));
@endphp
@if($error !== '')
    <tr class="cc-err-row chp-line chp-line--bad">
        <td class="chp-line__cell" colspan="{{ max(1, (int) ($cols ?? 1)) }}"><x-ui.icon name="alert" /><span class="sr-only">Error: </span>{{ $error }}</td>
    </tr>
@endif
