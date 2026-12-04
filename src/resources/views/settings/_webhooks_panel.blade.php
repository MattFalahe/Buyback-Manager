{{--
    Inline webhook management panel. Rendered inside the settings page's
    Discord Webhooks tab. Form field IDs are wh_-prefixed to avoid
    colliding with the corporation-settings form on the same page (the
    name attributes stay the same, because each form posts separately).

    Expects (from SettingsController::index):
      $webhooks, $scopeCorporations (the programmes this user manages),
      $allCategories, $recentLog,
      $roleProviderAvailable, $roleProviderLabel, $roleLookup,
      $memberProviderAvailable, $memberLookup,
      $managesEveryCorporation (global webhooks are an admin's)

    The one form adds a webhook or, filled by a row's Edit button, saves
    changes to it. The saved URL is never sent back to the page, so an edit
    left blank keeps it.
--}}

{{-- Existing webhooks --}}
<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fab fa-discord"></i> Configured webhooks</h3>
    </div>
    <div class="card-body">
        {{-- Colour legend. The same colours are used on the Discord embeds, so
             a category is recognisable in both places. --}}
        <div style="margin-bottom:12px; font-size:12px; color:#8b95a5;">
            <span style="margin-right:6px;">Categories:</span>
            @foreach(\BuybackManager\Models\BuybackWebhook::categoryMeta() as $catKey => $catInfo)
                <span class="bb-cat-badge"
                      title="{{ $catInfo['help'] }}"
                      style="background:{{ $catInfo['color'] }}22; color:{{ $catInfo['color'] }}; border-color:{{ $catInfo['color'] }}66;">
                    {{ $catInfo['label'] }}
                </span>
            @endforeach
        </div>
        @if($webhooks->isEmpty())
            <p class="text-muted" style="font-style:italic;">
                No webhooks configured yet. Use the form below to add one.
            </p>
        @else
            <table class="table table-bb-styled">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Scope</th>
                        <th>Categories</th>
                        <th>Mention</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($webhooks as $hook)
                        <tr>
                            <td>{{ $hook->name }}</td>
                            <td>
                                @if($hook->corporation_id)
                                    {{ $hook->corporation->name ?? 'Corp #' . $hook->corporation_id }}
                                @else
                                    <em>Global (all corps)</em>
                                @endif
                            </td>
                            <td>
                                @foreach($hook->categories ?? [] as $c)
                                    @php $bbCol = \BuybackManager\Models\BuybackWebhook::categoryColor($c); @endphp
                                    <span class="bb-cat-badge"
                                          style="background:{{ $bbCol }}22; color:{{ $bbCol }}; border-color:{{ $bbCol }}66;"
                                          title="{{ $hook->pingsSellerFor($c) ? 'Also pings the seller' : '' }}">
                                        {{ \BuybackManager\Models\BuybackWebhook::categoryLabel($c) }}
                                        @if($hook->pingsSellerFor($c))
                                            <i class="fas fa-user-tag"></i>
                                        @endif
                                    </span>
                                @endforeach
                                @if(!empty($hook->hidden_details))
                                    <small class="d-block text-muted" style="margin-top:4px;">
                                        <i class="fas fa-eye-slash"></i>
                                        Leaves out {{ collect($hook->hidden_details)->map(fn ($d) => \BuybackManager\Models\BuybackWebhook::detailLabel($d))->implode(', ') }}
                                    </small>
                                @endif
                            </td>
                            <td>
                                @include('buyback-manager::settings._role_pill', [
                                    'mentions' => \BuybackManager\Services\DiscordRoleResolver::describeMentions($hook->role_mention, $roleLookup ?? [], $memberLookup ?? []),
                                ])
                            </td>
                            <td>
                                @if($hook->enabled)
                                    <span class="badge badge-success">Enabled</span>
                                @else
                                    <span class="badge badge-secondary">Disabled</span>
                                @endif
                            </td>
                            <td>
                                @if(! $hook->corporation_id && ! ($managesEveryCorporation ?? false))
                                    <span class="text-muted small">Managed by a Buyback Manager admin</span>
                                @else
                                @php
                                    $bbEdit = [
                                        'id' => $hook->id,
                                        'name' => $hook->name,
                                        'corporation_id' => $hook->corporation_id,
                                        'role_mention' => $hook->role_mention,
                                        'categories' => $hook->categories ?? [],
                                        'seller_mention_categories' => $hook->seller_mention_categories ?? [],
                                        'hidden_details' => $hook->hidden_details ?? [],
                                        'enabled' => (bool) $hook->enabled,
                                    ];
                                @endphp
                                <button type="button" class="btn btn-xs btn-secondary js-edit-webhook"
                                        title="Edit this webhook" data-webhook="{{ json_encode($bbEdit) }}">
                                    <i class="fa fa-pen"></i>
                                </button>
                                <form action="{{ route('buyback-manager.settings.webhooks.test', $hook->id) }}"
                                      method="POST" style="display:inline;">
                                    @csrf
                                    <input type="hidden" name="return_to" value="settings_webhooks">
                                    <button type="submit" class="btn btn-xs btn-info" title="Send a test event">
                                        <i class="fa fa-flask"></i>
                                    </button>
                                </form>
                                <form action="{{ route('buyback-manager.settings.webhooks.destroy', $hook->id) }}"
                                      method="POST" style="display:inline;"
                                      onsubmit="return confirm('Delete this webhook?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-xs btn-danger">
                                        <i class="fa fa-trash"></i>
                                    </button>
                                </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>

{{-- Add webhook --}}
<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title" id="wh_form_title"><i class="fa fa-plus"></i> Add webhook</h3>
    </div>
    <form action="{{ route('buyback-manager.settings.webhooks.store') }}" method="POST" id="wh_form">
        @csrf
        <input type="hidden" name="id" id="wh_id" value="">
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="wh_name">Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="wh_name" class="form-control"
                               placeholder="e.g. #buyback-director" required maxlength="100">
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="wh_corporation_id">Scope</label>
                        <select name="corporation_id" id="wh_corporation_id" class="form-control">
                            @if($managesEveryCorporation ?? false)
                                <option value="">Global (all corps)</option>
                            @endif
                            @foreach($scopeCorporations as $corp)
                                <option value="{{ $corp->corporation_id }}">{{ $corp->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
            <div class="form-group">
                <label for="wh_url">Discord webhook URL <span class="text-danger">*</span></label>
                <input type="url" name="url" id="wh_url" class="form-control"
                       placeholder="https://discord.com/api/webhooks/..." required>
                <small class="text-muted">
                    Only Discord webhooks accepted (https://discord.com/api/webhooks/...).
                    <span id="wh_url_keep" style="display:none;">Leave it blank to keep the saved URL.</span>
                </small>
            </div>
            <div class="form-group">
                <label for="wh_role_mention">Role / member mention</label>
                <div class="bb-role-input-group">
                    <input type="text" name="role_mention" id="wh_role_mention" class="form-control"
                           placeholder="Paste a role ID, <@&123...>, or <@456...>" maxlength="50">
                    @if($roleProviderAvailable)
                        <button type="button" class="btn btn-bb-secondary js-pick-role" title="Pick a role from Discord">
                            <i class="fas fa-hashtag"></i> Pick a role
                        </button>
                    @endif
                    @if($memberProviderAvailable ?? false)
                        <button type="button" class="btn btn-bb-secondary js-pick-member" title="Pick a member linked to Discord">
                            <i class="fas fa-user"></i> Pick a member
                        </button>
                    @endif
                </div>
                <small class="text-muted">
                    Optional. Sent with every post as the message content: a role, a member, or one of each.
                    @if($roleProviderAvailable)
                        Roles come from <strong>{{ $roleProviderLabel }}</strong>.
                    @else
                        No Discord role list found. Install SeAT Broadcast or SeAT Connector to pick roles by name.
                    @endif
                    @if($memberProviderAvailable ?? false)
                        Members are the mains SeAT Connector links to Discord.
                    @endif
                    <br>
                    <strong>A bare ID is saved as a role</strong>, <code>&lt;@&amp;ID&gt;</code>.
                    For a member, paste the full <code>&lt;@ID&gt;</code> form or pick them.
                </small>
            </div>
            <div class="form-group">
                <label>What should this webhook announce? <span class="text-danger">*</span></label>
                @php $bbCatMeta = \BuybackManager\Models\BuybackWebhook::categoryMeta(); @endphp
                @foreach(\BuybackManager\Models\BuybackWebhook::categoryGroups() as $box)
                    <div style="border:1px solid var(--bb-border, #2b3038); border-radius:8px; padding:12px 14px; margin-bottom:12px; background:var(--bb-dark-card, rgba(255,255,255,0.02));">
                        <div style="font-weight:600; color:var(--bb-text-light, #c5cdd8); margin-bottom:10px; padding-bottom:6px; border-bottom:1px solid var(--bb-border, #2b3038);">
                            <i class="fas {{ $box['icon'] }}" style="margin-right:6px; opacity:0.8;"></i> {{ $box['title'] }}
                        </div>
                        <div class="row">
                            @foreach($box['keys'] as $cat)
                                <div class="col-md-6">
                                    <div class="checkbox" style="margin-top:0;">
                                        <label>
                                            <input type="checkbox" name="categories[]" value="{{ $cat }}">
                                            <span class="bb-cat-badge"
                                                  style="background:{{ $bbCatMeta[$cat]['color'] }}22; color:{{ $bbCatMeta[$cat]['color'] }}; border-color:{{ $bbCatMeta[$cat]['color'] }}66;">
                                                {{ $bbCatMeta[$cat]['label'] ?? $cat }}
                                            </span>
                                        </label>
                                        <small class="d-block text-muted" style="margin-left:1.25rem;">
                                            {{ $bbCatMeta[$cat]['help'] ?? '' }}
                                        </small>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
                <small class="text-muted">
                    Most operators put <strong>Normal buyback flow</strong> on a director channel and
                    <strong>Needs a director</strong> on a separate review channel.
                </small>
            </div>
            <div class="form-group">
                <label>Ping the seller</label>
                <div style="border:1px solid var(--bb-border, #2b3038); border-radius:8px; padding:12px 14px; margin-bottom:8px; background:var(--bb-dark-card, rgba(255,255,255,0.02));">
                    <div class="row">
                        @foreach(\BuybackManager\Models\BuybackWebhook::SELLER_CATEGORIES as $cat)
                            <div class="col-md-4">
                                <div class="checkbox" style="margin-top:0;">
                                    <label>
                                        <input type="checkbox" name="seller_mention_categories[]" value="{{ $cat }}">
                                        <span class="bb-cat-badge"
                                              style="background:{{ $bbCatMeta[$cat]['color'] }}22; color:{{ $bbCatMeta[$cat]['color'] }}; border-color:{{ $bbCatMeta[$cat]['color'] }}66;">
                                            {{ $bbCatMeta[$cat]['label'] ?? $cat }}
                                        </span>
                                    </label>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <small class="text-muted">
                    Optional. A post on a category ticked here also mentions the seller's Discord account, on the
                    categories this webhook announces. Only a contract made by the main character of a SeAT account
                    linked to Discord pings anyone. One from an alt, or from someone SeAT does not know, is posted
                    without the ping.
                    @unless($memberProviderAvailable ?? false)
                        <br><strong>SeAT Connector is not installed</strong>, so no seller can be found yet and these
                        posts go out without the ping.
                    @endunless
                </small>
            </div>
            <div class="form-group">
                <label>Leave out of this webhook's posts</label>
                <div class="row">
                    @foreach(\BuybackManager\Models\BuybackWebhook::detailMeta() as $detail => $info)
                        <div class="col-md-6">
                            <div class="checkbox" style="margin-top:0;">
                                <label>
                                    <input type="checkbox" name="hidden_details[]" value="{{ $detail }}">
                                    {{ $info['label'] }}
                                </label>
                                <small class="d-block text-muted" style="margin-left:1.25rem;">{{ $info['help'] }}</small>
                            </div>
                        </div>
                    @endforeach
                </div>
                <small class="text-muted">
                    For a channel more people read than the directors. Every post this webhook sends leaves out
                    what is ticked. The link to the contract in SeAT stays.
                </small>
            </div>
            <div class="checkbox">
                <label>
                    <input type="checkbox" name="enabled" value="1" checked>
                    Enabled
                </label>
            </div>
        </div>
        <div class="card-footer">
            <button type="submit" class="btn btn-bb-primary">
                <i class="fa fa-save"></i> <span id="wh_submit_label">Add webhook</span>
            </button>
            <button type="button" class="btn btn-bb-secondary" id="wh_cancel_edit" style="display:none;">
                Cancel
            </button>
        </div>
    </form>
</div>

@push('javascript')
<script>
(function ($) {
    'use strict';

    const $form = $('#wh_form');
    if (!$form.length) {
        return;
    }

    function tick(name, values) {
        $form.find('input[name="' + name + '[]"]').each(function () {
            this.checked = (values || []).indexOf(this.value) !== -1;
        });
    }

    function startAdding() {
        $form[0].reset();
        $('#wh_id').val('');
        $('#wh_url').prop('required', true).attr('placeholder', 'https://discord.com/api/webhooks/...');
        $('#wh_url_keep').hide();
        $('#wh_form_title').html('<i class="fa fa-plus"></i> Add webhook');
        $('#wh_submit_label').text('Add webhook');
        $('#wh_cancel_edit').hide();
    }

    $(document).on('click', '.js-edit-webhook', function () {
        let hook;
        try {
            hook = JSON.parse($(this).attr('data-webhook'));
        } catch (e) {
            return;
        }

        $('#wh_id').val(hook.id);
        $('#wh_name').val(hook.name);
        $('#wh_corporation_id').val(hook.corporation_id === null ? '' : String(hook.corporation_id));
        $('#wh_url').val('').prop('required', false).attr('placeholder', 'Leave blank to keep the saved URL');
        $('#wh_url_keep').show();
        $('#wh_role_mention').val(hook.role_mention || '');
        tick('categories', hook.categories);
        tick('seller_mention_categories', hook.seller_mention_categories);
        tick('hidden_details', hook.hidden_details);
        $form.find('input[name="enabled"]').prop('checked', !!hook.enabled);

        // The name is the operator's own text, so it goes in as text.
        $('#wh_form_title').empty()
            .append('<i class="fa fa-pen"></i>')
            .append(document.createTextNode(' Edit webhook: ' + hook.name));
        $('#wh_submit_label').text('Save changes');
        $('#wh_cancel_edit').show();
        $form.closest('.card')[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
    });

    $('#wh_cancel_edit').on('click', startAdding);
})(jQuery);
</script>
@endpush

{{-- Recent dispatch log --}}
<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fa fa-history"></i> Recent dispatches</h3>
    </div>
    <div class="card-body">
        @if($recentLog->isEmpty())
            <p class="text-muted" style="font-style:italic;">
                No webhook dispatches yet. Trigger a test event via the flask icon above.
            </p>
        @else
            <table class="table table-bb-styled table-compact">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>Webhook</th>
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
                        @endphp
                        <tr>
                            <td>{{ $row->sent_at }}</td>
                            <td>#{{ $row->webhook_id }}</td>
                            <td title="{{ $row->event_name }}">
                                @php $bbCol = \BuybackManager\Models\BuybackWebhook::eventColor($row->event_name); @endphp
                                <span class="bb-cat-badge"
                                      style="background:{{ $bbCol }}22; color:{{ $bbCol }}; border-color:{{ $bbCol }}66;">
                                    {{ \BuybackManager\Models\BuybackWebhook::eventLabel($row->event_name) }}
                                </span>
                            </td>
                            <td><span class="badge badge-{{ $statusClass }}">{{ $row->status }}</span></td>
                            <td><small class="text-muted">{{ \Illuminate\Support\Str::limit($row->error ?? '', 80) }}</small></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>
