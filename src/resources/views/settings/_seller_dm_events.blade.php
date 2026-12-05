{{-- Which contract events this programme sends the seller a direct message
     for, in the add form and the edit modal. Expects $pluginNeeds and
     $features. The hidden marker tells the controller the form carried the
     boxes, so a form loaded before they existed leaves the saved ones alone. --}}
@php
    $bbDm = $features[\BuybackManager\Services\Features::SELLER_DMS] ?? null;
    $bbDmWorks = $bbDm && $bbDm['switched_on'] && $bbDm['available'];
    $bbDmMeta = \BuybackManager\Models\BuybackWebhook::categoryMeta();
@endphp
<div class="form-group bb-seller-dm-events">
    <label>
        Message the seller on Discord
        @include('buyback-manager::settings._plugin_needs', ['need' => $pluginNeeds['seller-dms'] ?? null, 'switch' => \BuybackManager\Services\Features::SELLER_DMS])
    </label>
    <input type="hidden" name="seller_dm_categories_shown" value="1">
    <div class="{{ $bbDmWorks ? '' : 'bb-dimmed' }}">
        <div class="bb-dm-grid">
            @foreach(\BuybackManager\Models\BuybackWebhook::SELLER_CATEGORIES as $bbDmCat)
                <div class="checkbox">
                    <label title="{{ $bbDmMeta[$bbDmCat]['help'] ?? '' }}">
                        <input type="checkbox" name="seller_dm_categories[]" value="{{ $bbDmCat }}" class="bb-dm-cat">
                        {{ $bbDmMeta[$bbDmCat]['label'] ?? $bbDmCat }}
                    </label>
                </div>
            @endforeach
        </div>
        <small class="text-muted d-block">
            A private message from SeAT Connector's Discord bot to the seller, for each event ticked, with their contract ID,
            key, quoted and asked price and what happens next. Only sellers who linked Discord in SeAT Connector get one;
            anyone else is skipped quietly. Needs review tells them a director is checking it, never why.
        </small>
        @if($bbDm && ! $bbDm['switched_on'])
            <small class="d-block"><i class="fa fa-info-circle text-info"></i> Nothing is sent until an admin switches Seller DMs on in the Features tab.</small>
        @elseif($bbDm && ! $bbDm['available'])
            <small class="d-block"><i class="fa fa-exclamation-triangle text-warning"></i> Seller DMs are switched on, but SeAT Connector or its Discord bot is missing, so nothing is sent.</small>
        @endif
    </div>
</div>
