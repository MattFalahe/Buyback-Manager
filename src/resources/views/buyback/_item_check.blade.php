{{-- The contract as SeAT read it from EVE, held against its quote item by
     item. Expects $itemCheck from ContractItemCheck::forContract() and
     $contract. --}}
@php
    $icFlagged = in_array(\BuybackManager\Models\BuybackContract::FLAG_ITEM_MISMATCH, $contract->flags(), true);
    $icStates = [
        \BuybackManager\Services\ContractItemCheck::AS_QUOTED => ['As quoted', 'success'],
        \BuybackManager\Services\ContractItemCheck::MORE => ['More than quoted', 'warning'],
        \BuybackManager\Services\ContractItemCheck::FEWER => ['Fewer than quoted', 'warning'],
        \BuybackManager\Services\ContractItemCheck::MISSING => ['Not in the contract', 'warning'],
        \BuybackManager\Services\ContractItemCheck::NOT_QUOTED => ['Not in the quote', 'warning'],
        \BuybackManager\Services\ContractItemCheck::NOT_BOUGHT => ['Not bought here', 'secondary'],
    ];
    $icValue = round((float) $itemCheck['value_difference'], 2);
    $icSigned = fn (float $n, int $decimals = 0) => ($n > 0 ? '+' : '') . number_format($n, $decimals);
@endphp
<div class="card card-dark" id="item-check">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-balance-scale"></i> Quote against the contract</h3>
    </div>
    @if(! $itemCheck['read'])
        <div class="card-body">
            <p class="text-muted mb-0">
                SeAT has not read this contract's items, so they cannot be held against the quote yet. They show here once
                SeAT's contract sync has read them.
            </p>
        </div>
    @else
        <div class="card-body">
            @if($itemCheck['differs'])
                <p class="mb-1">
                    The contract in game does not hold what was quoted.
                    @if(abs($icValue) >= 0.01)
                        At the quote's prices, the quoted items in it are worth
                        <strong class="text-warning">{{ number_format(abs($icValue), 2) }} ISK {{ $icValue < 0 ? 'less' : 'more' }}</strong>
                        than the quote.
                    @endif
                    @if($itemCheck['not_quoted'] > 0)
                        {{ $itemCheck['not_quoted'] === 1 ? 'One item type in it was' : $itemCheck['not_quoted'] . ' item types in it were' }}
                        never quoted, so {{ $itemCheck['not_quoted'] === 1 ? 'it carries' : 'they carry' }} no price here.
                    @endif
                </p>
                @unless($icFlagged)
                    <p class="text-muted mb-1"><small>
                        Buyback checks the items once, when it first sees a contract, so a difference SeAT read later carries no review flag.
                    </small></p>
                @endunless
            @else
                <p class="text-muted mb-1">SeAT's copy of the contract holds every quoted item in the quoted amount.</p>
            @endif
            <p class="text-muted mb-0"><small>Read from SeAT's copy of the contract. Items asked for in return are left out.</small></p>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive-bb-wrap">
                <table class="table table-bb-styled bb-contract-items">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th class="text-right">Quoted</th>
                            <th class="text-right">In the contract</th>
                            <th class="text-right">Difference</th>
                            <th class="text-right">At the quote's prices</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($itemCheck['rows'] as $row)
                            @php
                                [$icLabel, $icTone] = $icStates[$row['state']] ?? ['', 'secondary'];
                                $icOff = $row['difference'] !== 0 && $row['state'] !== \BuybackManager\Services\ContractItemCheck::NOT_BOUGHT;
                            @endphp
                            <tr>
                                <td>
                                    <img src="https://images.evetech.net/types/{{ $row['type_id'] }}/icon?size=32" class="bb-type-icon" alt="">
                                    {{ $row['name'] }}
                                    <span class="badge badge-{{ $icTone }}">{{ $icLabel }}</span>
                                </td>
                                <td class="text-right">{{ number_format($row['quoted']) }}</td>
                                <td class="text-right">{{ number_format($row['held']) }}</td>
                                {{-- The colour sits on a span because the stylesheet sets every cell's own text colour. --}}
                                <td class="text-right"><span class="{{ $icOff ? 'text-warning' : 'text-muted' }}">{{ $row['difference'] === 0 ? '-' : $icSigned($row['difference']) }}</span></td>
                                <td class="text-right">
                                    @if($row['value_difference'] === null)
                                        <span class="text-muted">no price</span>
                                    @elseif(abs($row['value_difference']) < 0.005)
                                        <span class="text-muted">-</span>
                                    @else
                                        <span class="text-warning">{{ $icSigned($row['value_difference'], 2) }} ISK</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="bb-minor">
                            <td colspan="4">Quoted items, as quoted</td>
                            <td class="text-right">{{ number_format((float) $itemCheck['quoted_value'], 2) }} ISK</td>
                        </tr>
                        <tr class="bb-minor">
                            <td colspan="4">Quoted items, as the contract holds them</td>
                            <td class="text-right">{{ number_format((float) $itemCheck['held_value'], 2) }} ISK</td>
                        </tr>
                        <tr>
                            <td colspan="4">Difference</td>
                            <td class="text-right"><span class="{{ abs($icValue) >= 0.01 ? 'text-warning' : '' }}">{{ abs($icValue) >= 0.01 ? $icSigned($icValue, 2) . ' ISK' : '-' }}</span></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    @endif
</div>
