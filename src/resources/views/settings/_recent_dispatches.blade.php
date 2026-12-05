{{--
    Recent dispatches, a section of its own on the Settings page: the last
    50 posts to Discord, newest first. Expects $recentLog from
    SettingsController::index, each row with its webhook and that
    webhook's corporation loaded. A webhook deleted since keeps its rows,
    so the row names it by number.
--}}
<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fa fa-history"></i> Recent dispatches</h3>
    </div>
    <div class="card-body">
        <p class="text-muted">
            The last 50 posts sent to Discord, newest first, with the webhook that sent each one and the
            corporations it covers.
        </p>
        @if($recentLog->isEmpty())
            <p class="text-muted" style="font-style:italic;">
                No webhook dispatches yet. Send a test from a webhook's flask button on Discord Webhooks.
            </p>
        @else
            <table class="table table-bb-styled table-compact">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>Webhook</th>
                        <th>Scope</th>
                        <th>Event</th>
                        <th>Status</th>
                        <th>Error</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($recentLog as $row)
                        @php
                            $statusClass = match($row->status) {
                                'sent' => 'success',
                                'rate_limited' => 'warning',
                                'failed' => 'danger',
                                default => 'secondary',
                            };
                            $hook = $row->webhook;
                            $bbCol = \BuybackManager\Models\BuybackWebhook::eventColor($row->event_name);
                        @endphp
                        <tr>
                            <td>{{ $row->sent_at }}</td>
                            <td>
                                @if($hook)
                                    {{ $hook->name }}
                                @else
                                    <em class="text-muted">#{{ $row->webhook_id }}, since deleted</em>
                                @endif
                            </td>
                            <td>
                                @if(! $hook)
                                    <em class="text-muted">Unknown</em>
                                @elseif($hook->corporation_id)
                                    {{ $hook->corporation->name ?? 'Corp #' . $hook->corporation_id }}
                                @else
                                    <em>Global (all corps)</em>
                                @endif
                            </td>
                            <td title="{{ $row->event_name }}">
                                <span class="bb-cat-badge"
                                      style="background:{{ $bbCol }}22; color:{{ $bbCol }}; border-color:{{ $bbCol }}66;">
                                    {{ \BuybackManager\Models\BuybackWebhook::eventLabel($row->event_name) }}
                                </span>
                            </td>
                            <td>
                                <span class="badge badge-{{ $statusClass }}">{{ $row->status }}</span>
                                @if($row->attempts > 1)
                                    <small class="text-muted d-block">{{ $row->attempts }} tries</small>
                                @endif
                            </td>
                            <td><small class="text-muted">{{ \Illuminate\Support\Str::limit($row->error ?? '', 80) }}</small></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>

{{-- Direct messages to sellers, when Seller DMs are on or have been: the last
     50, newest first. Expects $recentDms, $dmSellers and $features. A seller
     Discord refused is normal, so it is grey, not red. --}}
@if(($features['seller-dms']['switched_on'] ?? false) || $recentDms->isNotEmpty())
<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fa fa-envelope"></i> Direct messages to sellers</h3>
    </div>
    <div class="card-body">
        <p class="text-muted">
            The last 50 messages SeAT Connector's Discord bot was asked to send a seller, newest first. Only sellers linked
            to Discord in SeAT Connector are listed; anyone else is skipped without a row.
        </p>
        @if($recentDms->isEmpty())
            <p class="text-muted" style="font-style:italic;">
                No direct messages yet. A programme sends them for the events ticked under Message the seller on Discord.
            </p>
        @else
            <table class="table table-bb-styled table-compact">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>Seller</th>
                        <th>Contract</th>
                        <th>Event</th>
                        <th>Status</th>
                        <th>Note</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($recentDms as $dm)
                        @php
                            $dmClass = match($dm->status) {
                                'sent' => 'success',
                                'failed' => 'danger',
                                'pending' => 'info',
                                default => 'secondary',
                            };
                            $dmCol = \BuybackManager\Models\BuybackWebhook::eventColor($dm->event_name);
                        @endphp
                        <tr>
                            <td>{{ $dm->sent_at ?? $dm->created_at }}</td>
                            <td>{{ $dmSellers[$dm->character_id] ?? ('Character #' . $dm->character_id) }}</td>
                            <td>{{ $dm->contract_id }}</td>
                            <td title="{{ $dm->event_name }}">
                                <span class="bb-cat-badge"
                                      style="background:{{ $dmCol }}22; color:{{ $dmCol }}; border-color:{{ $dmCol }}66;">
                                    {{ \BuybackManager\Models\BuybackWebhook::eventLabel($dm->event_name) }}
                                </span>
                            </td>
                            <td>
                                <span class="badge badge-{{ $dmClass }}">{{ $dm->status }}</span>
                                @if($dm->attempts > 1)
                                    <small class="text-muted d-block">{{ $dm->attempts }} tries</small>
                                @endif
                            </td>
                            <td><small class="text-muted">{{ \Illuminate\Support\Str::limit($dm->error ?? '', 100) }}</small></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>
@endif
