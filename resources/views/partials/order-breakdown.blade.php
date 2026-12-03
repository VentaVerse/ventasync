<dl class="oledger cho-ledger">
    @foreach($breakdown->rows() as $row)
        <div @class([
            'oledger__total' => $row['kind'] === 'total',
            'cho-ledger__group' => $row['kind'] === 'group',
            'cho-ledger__child' => $row['kind'] !== 'total' && $row['kind'] !== 'group' && $row['level'] === 1,
        ])>
            <dt>{{ $row['label'] }}</dt>
            <dd><span @class(['mono', 'is-neg' => $row['amount'] < 0])>{{ \App\Support\Money::foreign($row['amount'], $currency) }}</span></dd>
        </div>
    @endforeach
</dl>
