{{-- The master switches. Each turns a feature on or off for every
     programme at once, above the programme's and the webhook's own settings.
     Expects $features from SettingsController::featureSwitches() and
     $managesEveryCorporation. --}}
<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fa fa-toggle-on"></i> Features</h3>
    </div>
    <div class="card-body">
        <p class="text-muted">
            Master switches, for every programme at once. Each programme's own settings, and each webhook's, still choose
            how a feature is used; switched off here, it is off everywhere. A feature that needs another plugin says
            whether this server has it, and cannot be switched on until it does.
        </p>
        @unless($managesEveryCorporation)
            <div class="alert alert-info"><i class="fa fa-lock"></i> Only a Buyback Manager admin can change these.</div>
        @endunless

        @foreach($features as $bbKey => $bbFeature)
            @php
                $bbWorks = $bbFeature['switched_on'] && $bbFeature['available'];
                $bbLocked = ! $managesEveryCorporation || (! $bbFeature['switched_on'] && ! $bbFeature['available']);
                $bbIcon = [
                    \BuybackManager\Services\Features::SELLER_DMS => 'fa-envelope',
                    \BuybackManager\Services\Features::SELLER_PINGS => 'fa-at',
                    \BuybackManager\Services\Features::OPEN_IN_GAME => 'fa-external-link-alt',
                ][$bbKey] ?? 'fa-toggle-on';
            @endphp
            <div class="bb-feature" id="bb-feature-{{ $bbKey }}">
                <div class="bb-feature-head">
                    <h5>
                        <i class="fa {{ $bbIcon }}"></i> {{ $bbFeature['label'] }}
                        @if($bbWorks)
                            <span class="badge badge-success">On</span>
                        @elseif($bbFeature['switched_on'])
                            <span class="badge badge-secondary" title="Switched on, but a plugin it needs is missing, so it does nothing until that plugin is installed.">On, waiting for its plugins</span>
                        @else
                            <span class="badge badge-secondary">Off</span>
                        @endif
                    </h5>
                    {{-- Flipping the switch saves it there and then: each is a master
                         switch of its own, so there is no Save button to forget. --}}
                    <form method="POST" action="{{ route('buyback-manager.settings.features.update') }}" class="bb-feature-form">
                        @csrf
                        <input type="hidden" name="feature" value="{{ $bbKey }}">
                        <input type="hidden" name="enabled" value="{{ $bbFeature['switched_on'] ? 0 : 1 }}">
                        <span class="bb-feature-switch"
                              @if($managesEveryCorporation && $bbLocked) title="Install what it needs first." @endif>
                            <input type="checkbox" class="js-bb-feature-switch" aria-label="{{ $bbFeature['label'] }}"
                                   @if($bbFeature['switched_on']) checked @endif
                                   @if($bbLocked) disabled @endif>
                        </span>
                    </form>
                </div>

                <div class="bb-feature-body {{ $bbFeature['switched_on'] ? '' : 'bb-dimmed' }}">
                    <div class="bb-feature-needs">
                        <span class="bb-feature-needs-label">Needs</span>
                        @if(! empty($bbFeature['needs']['badges']))
                            @include('buyback-manager::settings._plugin_needs', ['need' => $bbFeature['needs']])
                        @else
                            <span class="badge badge-info">No other plugin</span>
                        @endif
                    </div>

                    @if($bbKey === \BuybackManager\Services\Features::SELLER_DMS)
                        <p>
                            Sends the seller a private Discord message about their own contract: received, being checked,
                            completed, and so on. Each programme picks the events in its own settings, and starts with none.
                            The message comes from SeAT Connector's Discord bot. It names Buyback Manager and this SeAT, and
                            carries the seller's contract ID, key, quoted and asked price and what happens next. Needs review
                            tells them a director is checking it, never why.
                        </p>
                        <p class="text-muted"><small>
                            Selling needs no SeAT account, so only sellers who linked Discord in SeAT Connector can be reached.
                            Anyone else is skipped quietly, with nothing logged. A seller who takes no direct messages from the
                            server shows as refused under Recent Dispatches and is not tried again.
                        </small></p>
                    @elseif($bbKey === \BuybackManager\Services\Features::SELLER_PINGS)
                        <p>
                            Lets a webhook mention the seller in its post, on the categories it ticks under Ping the seller.
                            The mention is in the channel, so everyone who reads the channel sees it. It is not a direct message.
                        </p>
                        <p class="text-muted"><small>
                            Switched off, every webhook posts without the mention and keeps its ticks for when it comes back on.
                        </small></p>
                    @elseif($bbKey === \BuybackManager\Services\Features::OPEN_IN_GAME)
                        <p>
                            The button on Contracts that opens a contract in the EVE client. Each programme turns it on in its own
                            settings.
                        </p>
                        <p class="text-muted"><small>
                            It needs no other plugin, but each user's characters must log in with <code>esi-ui.open_window.v1</code>.
                            The programme settings say whether SeAT asks for it yet.
                        </small></p>
                    @endif

                    <small class="text-muted bb-feature-set">
                        @if($bbFeature['set_at'])
                            Switched {{ $bbFeature['switched_on'] ? 'on' : 'off' }}
                            @if($bbFeature['set_by']) by {{ $bbFeature['set_by'] }} @endif
                            {{ $bbFeature['set_at']->diffForHumans() }}.
                        @else
                            Never set, so {{ $bbFeature['default'] ? 'on' : 'off' }} by default.
                        @endif
                    </small>
                </div>
            </div>
        @endforeach
    </div>
</div>
