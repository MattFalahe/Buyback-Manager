{{--
    Notification Routing Map, read-only, the same as Structure Manager's.

    For each notification category, shows which enabled webhooks fire, who
    each pings, and whether it pings the seller too. Read-only: there's
    nothing to configure here, it's the resolved answer to "if X happens,
    who gets pinged?".

    Expects (from SettingsController::index):
      $routingMap: category => [description, events, webhooks]
      $roleProviderAvailable
      $roleLookup, $memberLookup
--}}
<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fa fa-project-diagram"></i> Notification Routing Map</h3>
    </div>
    <div class="card-body">
        <p class="text-muted">
            Read-only view of where each buyback event goes. A category fires to every
            <strong>enabled</strong> webhook subscribed to it (corp-scoped webhooks only fire for their
            corp; global webhooks fire for all). Categories with no subscriber are silent.
        </p>

        @php
            $silentCount = collect($routingMap)->filter(fn($r) => $r['webhooks']->isEmpty())->count();
        @endphp
        @if($silentCount > 0)
            <div class="alert alert-warning">
                <i class="fa fa-exclamation-triangle"></i>
                <strong>{{ $silentCount }}</strong> categor{{ $silentCount === 1 ? 'y has' : 'ies have' }} no webhook subscribed.
                Those events fire to nobody. Add a webhook in the Discord Webhooks tab to cover them.
            </div>
        @endif

        <table class="table table-bb-styled">
            <thead>
                <tr>
                    <th style="width:22%;">Category</th>
                    <th style="width:28%;">Triggers</th>
                    <th>Fires to</th>
                </tr>
            </thead>
            <tbody>
                @foreach($routingMap as $category => $row)
                    <tr class="{{ $row['webhooks']->isEmpty() ? '' : '' }}">
                        <td>
                            @php $bbCol = \BuybackManager\Models\BuybackWebhook::categoryColor($category); @endphp
                            <span class="bb-cat-badge"
                                  style="background:{{ $bbCol }}22; color:{{ $bbCol }}; border-color:{{ $bbCol }}66;">
                                {{ $row['label'] ?? $category }}
                            </span>
                            <br><small class="text-muted">{{ $row['description'] }}</small>
                        </td>
                        <td>
                            @foreach($row['events'] as $ev)
                                <div><small style="color:#8b95a5;"><code style="font-size:0.72rem;">{{ $ev }}</code></small></div>
                            @endforeach
                        </td>
                        <td>
                            @if($row['webhooks']->isEmpty())
                                <span class="badge badge-warning"><i class="fa fa-volume-mute"></i> Nobody (silent)</span>
                            @else
                                @foreach($row['webhooks'] as $wh)
                                    <div style="margin-bottom:0.4rem; display:flex; align-items:center; gap:0.5rem; flex-wrap:wrap;">
                                        <span style="font-weight:600;">{{ $wh->name }}</span>
                                        @if($wh->corporation_id)
                                            <span class="badge badge-info" style="font-size:0.7rem;">{{ $wh->corporation->name ?? ('Corp #' . $wh->corporation_id) }}</span>
                                        @else
                                            <span class="badge badge-secondary" style="font-size:0.7rem;">Global</span>
                                        @endif
                                        @if(!empty($wh->role_mention) || ! $wh->pingsSellerFor($category))
                                            @include('buyback-manager::settings._role_pill', [
                                                'mentions' => \BuybackManager\Services\DiscordRoleResolver::describeMentions($wh->role_mention, $roleLookup ?? [], $memberLookup ?? []),
                                            ])
                                        @endif
                                        @if($wh->pingsSellerFor($category))
                                            <span class="bb-role-pill is-user" title="Pings the seller's Discord account when the contract came from a main SeAT Connector links">
                                                <i class="fas fa-user-tag"></i>
                                                <span>the seller</span>
                                            </span>
                                        @endif
                                        @if(!empty($wh->hidden_details))
                                            <small class="text-muted">
                                                <i class="fas fa-eye-slash"></i>
                                                Leaves out {{ collect($wh->hidden_details)->map(fn ($d) => \BuybackManager\Models\BuybackWebhook::detailLabel($d))->implode(', ') }}
                                            </small>
                                        @endif
                                    </div>
                                @endforeach
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
