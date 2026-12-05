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
