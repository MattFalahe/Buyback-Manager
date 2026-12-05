{{--
    Discord member-picker modal + JS. Include once per page that has a
    role_mention input with a .js-pick-member trigger button.

    Expects:
      $memberProviderAvailable: only renders the modal when SeAT Connector's
      linked accounts are there to pick from.
--}}
@if($memberProviderAvailable ?? false)
<div class="modal fade" id="memberPickerModal" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content" style="background:#2a2f3a; border:1px solid #454d55;">
            <div class="modal-header">
                <h5 class="modal-title" style="color:#fff;">Pick a member</h5>
                <button type="button" class="close" data-dismiss="modal"><span style="color:#fff;">&times;</span></button>
            </div>
            <div class="modal-body" id="memberPickerBody">
                <div class="text-center" style="padding:1rem;"><i class="fas fa-spinner fa-spin"></i> Loading...</div>
            </div>
        </div>
    </div>
</div>

@push('javascript')
<script>
(function ($) {
    'use strict';

    const ROUTES = {
        listMembers: @json(route('buyback-manager.settings.webhooks.members')),
    };

    let activeMemberTarget = null;

    // Character and Discord names are their owners' own text, so they are
    // escaped before they go into the picker's markup.
    function escapeHtml(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
        });
    }

    $(document).on('click', '.js-pick-member', function () {
        const $form = $(this).closest('form, .form-group').first();
        activeMemberTarget = $form.find('input[name="role_mention"]').first();
        openMemberPicker();
    });

    function openMemberPicker() {
        const $modal = $('#memberPickerModal');
        if (!$modal.length) {
            return;
        }
        const $body = $('#memberPickerBody');
        $body.html('<div class="text-center" style="padding:1rem;"><i class="fas fa-spinner fa-spin"></i> Loading...</div>');
        $modal.appendTo('body').modal('show');

        $.getJSON(ROUTES.listMembers, function (res) {
            if (!res.members || res.members.length === 0) {
                $body.html(`
                    <div class="alert alert-warning">
                        <strong>Nobody has linked a Discord account in SeAT Connector yet.</strong><br>
                        Enter a member as <code>&lt;@USER_ID&gt;</code> instead.
                    </div>`);
                return;
            }

            let html = '<div style="font-size:0.78rem; color:#8b95a5; margin-bottom:0.5rem;">';
            html += `${res.members.length} member(s) linked to Discord, by their main.`;
            html += '</div>';
            html += '<input type="text" id="memberFilter" class="form-control" placeholder="Search members..." style="background:#1e222b; border:1px solid #454d55; color:#fff; margin-bottom:0.8rem;">';
            html += '<div id="memberList" style="max-height:420px; overflow-y:auto; display:flex; flex-wrap:wrap; gap:4px;">';
            res.members.forEach(function (m) {
                const name = m.main || m.nickname || m.discord || m.id;
                const extra = [m.nickname, m.discord].filter(function (v) { return v && v !== name; });
                html += `<button type="button" class="btn btn-sm btn-outline-primary js-member-pick-btn"
                    data-mention="${escapeHtml(m.mention)}"
                    data-search="${escapeHtml([name].concat(extra).join(' ') + ' ' + m.id)}"
                    style="text-align:left;">
                    <i class="fas fa-user" style="opacity:0.6; margin-right:4px;"></i>${escapeHtml(name)}
                    ${extra.length ? `<small style="opacity:0.55; margin-left:4px;">${escapeHtml(extra.join(' / '))}</small>` : ''}
                </button>`;
            });
            html += '</div>';
            $body.html(html);

            $('#memberFilter').on('input', function () {
                const v = ($(this).val() || '').toLowerCase();
                $('#memberList .js-member-pick-btn').each(function () {
                    $(this).toggle(($(this).attr('data-search') || '').toLowerCase().includes(v));
                });
            });
        }).fail(function () {
            $body.html('<div class="alert alert-danger">Failed to load the members linked to Discord.</div>');
        });
    }

    $(document).on('click', '.js-member-pick-btn', function () {
        const mention = $(this).attr('data-mention');
        if (activeMemberTarget && mention) {
            // A role already in the field stays; the member takes the place
            // of any other member.
            const roles = String(activeMemberTarget.val() || '').split(/\s+/).filter(function (t) {
                return t !== '' && !/^<@!?\d+>$/.test(t);
            });
            activeMemberTarget.val(roles.concat([mention]).join(' ')).trigger('blur');
        }
        $('#memberPickerModal').modal('hide');
    });

})(jQuery);
</script>
@endpush
@endif
