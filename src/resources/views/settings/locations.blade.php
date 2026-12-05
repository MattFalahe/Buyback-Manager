@extends('buyback-manager::layouts.page')

@section('title', 'Buyback Manager - Locations')
@section('page_header', 'Buyback Locations - ' . ($setting->corporation->name ?? 'Unknown'))

@push('head')
    @include("buyback-manager::settings._settings_styles")
    <link rel="stylesheet" href="{{ asset('vendor/buyback-manager/css/buyback-manager.css') }}?v=9">
@endpush

@section('bb-page-class', 'locations-page')

@section('bb-tabs')
    @include('buyback-manager::partials.page-tab', ['icon' => 'fa-map-marker-alt', 'label' => 'Locations'])
@endsection

@section('bb-body')


    <div class="card card-dark">
        <div class="card-body">
            <a href="{{ route('buyback-manager.settings.index') }}" class="btn btn-bb-secondary">
                <i class="fa fa-arrow-left"></i> Back to Settings
            </a>
        </div>
    </div>

    <div class="card card-dark">
        <div class="card-header">
            <h3 class="card-title">Allowed Buyback Locations</h3>
        </div>
        <div class="card-body">
            <p class="text-muted">
                Contracts are accepted only when created at one of these locations. A region or
                constellation covers everything inside it, and an owner narrows it to one corporation's
                structures. <strong>Leave this empty to accept contracts anywhere.</strong>
            </p>

            @forelse($rules as $rule)
                @php
                    $isAnywhere = $rule->location_type === \BuybackManager\Models\BuybackLocationRule::TYPE_ANYWHERE;
                    $ownerLabel = $rule->owner_name ?: ('corporation #' . $rule->owner_corporation_id);
                @endphp
                <div class="pricing-rule" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px;">
                    <div>
                        <span class="pricing-rule-type">{{ strtoupper($rule->location_type) }}</span>
                        @if($isAnywhere)
                            <strong>Any structure owned by {{ $ownerLabel }}</strong>
                        @else
                            <strong>{{ $rule->location_name ?: ('#' . $rule->location_id) }}</strong>
                            <span class="text-muted" style="font-size: 11px;">(id {{ $rule->location_id }})</span>
                            @if($rule->hasOwner())
                                <span class="badge badge-info">only structures owned by {{ $ownerLabel }}</span>
                            @endif
                        @endif
                        @if((float) $rule->haul_fee_per_m3 > 0)
                            <span class="badge badge-warning">haul fee {{ \BuybackManager\Models\BuybackSetting::iskPerM3((float) $rule->haul_fee_per_m3) }}</span>
                        @endif
                    </div>
                    <div style="display:flex; gap:6px; align-items:center;">
                        <form action="{{ route('buyback-manager.settings.locations.store', $setting->id) }}"
                              method="POST" style="display:flex; gap:4px; align-items:center;">
                            @csrf
                            <input type="hidden" name="location_type" value="{{ $rule->location_type }}">
                            <input type="hidden" name="location_id" value="{{ $rule->location_id }}">
                            <input type="hidden" name="owner_corporation_id" value="{{ (int) $rule->owner_corporation_id }}">
                            <input type="number" name="haul_fee_per_m3" class="form-control form-control-sm"
                                   style="width:120px;" step="0.01" min="0" placeholder="No fee"
                                   value="{{ (float) $rule->haul_fee_per_m3 > 0 ? (float) $rule->haul_fee_per_m3 : '' }}"
                                   title="Haul fee in ISK per m3">
                            <button type="submit" class="btn btn-xs btn-bb-secondary"><i class="fa fa-save"></i> Fee</button>
                        </form>
                        <form action="{{ route('buyback-manager.settings.locations.destroy', [$setting->id, $rule->id]) }}"
                              method="POST" style="display:inline;"
                              onsubmit="return confirm('Remove this location?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-xs btn-danger"><i class="fa fa-trash"></i> Remove</button>
                        </form>
                    </div>
                </div>
            @empty
                <p class="text-muted text-center">No location restrictions. Buyback is accepted at any location.</p>
            @endforelse
        </div>
    </div>

    <div class="card card-dark">
        <div class="card-header">
            <h3 class="card-title">Add a Location</h3>
        </div>
        <form action="{{ route('buyback-manager.settings.locations.store', $setting->id) }}" method="POST" id="addLocationForm">
            @csrf
            <input type="hidden" name="location_id" id="loc_id">
            <input type="hidden" name="location_name" id="loc_name">
            <input type="hidden" name="owner_corporation_id" id="loc_owner_id" value="0">
            <div class="card-body">
                <div class="row">
                    <div class="col-md-3">
                        <div class="form-group">
                            <label for="loc_type">Type <span class="text-danger">*</span></label>
                            <select id="loc_type" name="location_type" class="form-control">
                                <option value="region">Region</option>
                                <option value="constellation">Constellation</option>
                                <option value="system">System</option>
                                <option value="station">Station (NPC)</option>
                                <option value="structure">Structure (Citadel)</option>
                                <option value="anywhere">Anywhere (one owner's structures)</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6" id="loc_search_group">
                        <div class="form-group">
                            <label for="loc_search">Search by name <span class="text-danger">*</span></label>
                            <input type="text" id="loc_search" class="form-control" autocomplete="off"
                                   placeholder="Type at least 2 characters...">
                            <div id="loc_results" style="position:relative;"></div>
                            <div id="loc_selected" class="text-muted" style="margin-top:6px; display:none;"></div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-group">
                            <label for="loc_fee">Haul fee (ISK per m3)</label>
                            <input type="number" id="loc_fee" name="haul_fee_per_m3" class="form-control"
                                   step="0.01" min="0" placeholder="No fee">
                        </div>
                    </div>
                </div>
                <div class="row" id="loc_owner_row">
                    <div class="col-md-3">
                        <div class="form-group">
                            <label for="loc_owner">Structure owner</label>
                            <select id="loc_owner" class="form-control">
                                <option value="0" id="loc_owner_any">Any owner</option>
                                @foreach($owners as $ownerId => $ownerChoice)
                                    <option value="{{ $ownerId }}">{{ $ownerChoice }}</option>
                                @endforeach
                                <option value="other">Another corporation...</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6" id="loc_owner_search_group" style="display:none;">
                        <div class="form-group">
                            <label for="loc_owner_search">Corporation name or ticker</label>
                            <input type="text" id="loc_owner_search" class="form-control" autocomplete="off"
                                   placeholder="Type at least 2 characters...">
                            <div id="loc_owner_results" style="position:relative;"></div>
                            <div id="loc_owner_selected" class="text-muted" style="margin-top:6px; display:none;"></div>
                        </div>
                    </div>
                    <div class="col-md-12">
                        <p class="text-muted" style="font-size:12px; margin-bottom:0;">
                            With an owner, only that corporation's structures inside the location count. NPC stations have no owner.
                        </p>
                    </div>
                </div>
            </div>
            <div class="card-footer">
                <button type="submit" class="btn btn-bb-primary" id="loc_add_btn" disabled>
                    <i class="fa fa-plus"></i> Add Location
                </button>
            </div>
        </form>
    </div>

    <div class="card card-dark">
        <div class="card-header">
            <h3 class="card-title">Add Structures from a System</h3>
        </div>
        <form action="{{ route('buyback-manager.settings.locations.store-structures', $setting->id) }}" method="POST" id="addStructuresForm">
            @csrf
            <div class="card-body">
                <p class="text-muted">
                    Pick a system to see every structure SeAT knows there, then tick the ones that take contracts.
                    Each one becomes a structure entry of its own.
                </p>
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="sys_search">System</label>
                            <input type="text" id="sys_search" class="form-control" autocomplete="off"
                                   placeholder="Type at least 2 characters...">
                            <div id="sys_results" style="position:relative;"></div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-group">
                            <label for="sys_fee">Haul fee (ISK per m3)</label>
                            <input type="number" id="sys_fee" name="haul_fee_per_m3" class="form-control"
                                   step="0.01" min="0" placeholder="No fee">
                        </div>
                    </div>
                </div>
                <div id="sys_structures" style="display:none;">
                    <div style="display:flex; gap:6px; margin-bottom:8px; flex-wrap:wrap;">
                        <button type="button" class="btn btn-xs btn-bb-secondary" id="sys_tick_ours">Tick ours</button>
                        <button type="button" class="btn btn-xs btn-bb-secondary" id="sys_tick_all">Tick all</button>
                        <button type="button" class="btn btn-xs btn-bb-secondary" id="sys_tick_none">Clear</button>
                    </div>
                    <div id="sys_list"></div>
                </div>
            </div>
            <div class="card-footer">
                <button type="submit" class="btn btn-bb-primary" id="sys_add_btn" disabled>
                    <i class="fa fa-plus"></i> Add Ticked Structures
                </button>
            </div>
        </form>
    </div>

    <div class="card card-dark">
        <div class="card-header">
            <h3 class="card-title"><i class="fa fa-info-circle"></i> How location rules work</h3>
        </div>
        <div class="card-body">
            <ul>
                <li>A contract's location is resolved to its station/structure, system, constellation and region.</li>
                <li>It is accepted if it matches <strong>any</strong> entry above, so a single region entry covers every station and citadel inside it.</li>
                <li>An entry with an <strong>owner</strong> covers only that corporation's structures inside its region, constellation or system, so "3AE-CP, owned by us" leaves out the other corporations' structures in 3AE-CP. <strong>Anywhere</strong> covers one corporation's structures wherever they are. To take one structure and nothing else, add the structure itself.</li>
                <li>SeAT knows who owns a structure from the owner's own structure list, which stays current while one of that corporation's directors has a token in SeAT. For any other corporation it only knows the owner recorded the first time a character looked the structure up, and never checks it again. A structure whose owner SeAT cannot tell is treated as outside an owner's entry. Diagnostics shows which one SeAT has for each owner.</li>
                <li>Contracts created anywhere else are still tracked, but <strong>flagged for review</strong> with a wrong-location reason so a director can decline them in game rather than paying out.</li>
                <li>The allowed locations are shown on the public page and on every appraisal, so sellers know where to contract before they haul.</li>
                <li>A <strong>haul fee</strong> is taken off the quote for a contract made at that location, at so much ISK per m3 of what is sold, for the cost of moving it to market. Ships, capital modules and containers count at their packaged volume. Every quote lists the contract price at each location with a fee, and the contract is checked against the price for where it was made. A location inside several entries pays the fee of the narrowest one, so a station's own fee beats its region's, an owner's entry beats the plain entry for the same place, and Anywhere comes last.</li>
            </ul>
        </div>
    </div>
@endsection

@push('javascript')
<script>
    (function () {
        var searchUrl = "{{ route('buyback-manager.settings.locations.search') }}";
        var structuresUrl = "{{ route('buyback-manager.settings.locations.structures') }}";
        var corporationsUrl = "{{ route('buyback-manager.settings.locations.corporations') }}";
        var ownCorporationId = {{ (int) $setting->corporation_id }};
        var listed = @json($listedStructureIds);
        var ownerTypes = ['region', 'constellation', 'system', 'anywhere'];

        var $type = $('#loc_type');
        var $searchGroup = $('#loc_search_group');
        var $search = $('#loc_search');
        var $results = $('#loc_results');
        var $selected = $('#loc_selected');
        var $id = $('#loc_id');
        var $name = $('#loc_name');
        var $btn = $('#loc_add_btn');
        var $ownerRow = $('#loc_owner_row');
        var $owner = $('#loc_owner');
        var $ownerAny = $('#loc_owner_any');
        var $ownerId = $('#loc_owner_id');
        var $ownerSearchGroup = $('#loc_owner_search_group');
        var $ownerSearch = $('#loc_owner_search');
        var $ownerResults = $('#loc_owner_results');
        var $ownerSelected = $('#loc_owner_selected');

        function debounce(fn) {
            var timer = null;
            return function () { clearTimeout(timer); timer = setTimeout(fn, 300); };
        }

        // Names here come from players (structures, corporations), so they
        // only ever go in as text.
        function renderResults($into, items, labelFor, onPick) {
            $into.empty();
            if (!items.length) {
                $into.append('<div class="text-muted" style="padding:6px 0;">No matches.</div>');
                return;
            }
            var $list = $('<div class="list-group" style="position:absolute; z-index:20; width:100%; max-height:240px; overflow:auto;"></div>');
            items.forEach(function (it) {
                var $a = $('<a href="#" class="list-group-item list-group-item-action" style="background:#1e222b; border-color:#454d55; color:#fff;"></a>');
                $a.text(labelFor(it));
                $a.on('click', function (e) {
                    e.preventDefault();
                    $into.empty();
                    onPick(it);
                });
                $list.append($a);
            });
            $into.append($list);
        }

        function failed($into) {
            return function () { $into.html('<div class="text-danger" style="padding:6px 0;">Search failed.</div>'); };
        }

        function isAnywhere() { return $type.val() === 'anywhere'; }

        function refreshButton() {
            var placed = isAnywhere() || $id.val() !== '';
            var owner = parseInt($ownerId.val() || '0', 10);
            var ownerReady = $owner.val() !== 'other' || owner > 0;
            $btn.prop('disabled', !(placed && ownerReady && (!isAnywhere() || owner > 0)));
        }

        function clearSelection() {
            $id.val('');
            $name.val('');
            $selected.hide().text('');
            refreshButton();
        }

        function clearOwnerPick() {
            $ownerId.val($owner.val() === 'other' ? '0' : $owner.val());
            $ownerSelected.hide().text('');
            refreshButton();
        }

        function syncType() {
            var withOwner = ownerTypes.indexOf($type.val()) !== -1;
            $ownerRow.toggle(withOwner);
            $searchGroup.toggle(!isAnywhere());
            // Anywhere with any owner would be no rule at all.
            $ownerAny.prop('disabled', isAnywhere());
            if (isAnywhere() && $owner.val() === '0') {
                $owner.val(String(ownCorporationId));
            }
            if (!withOwner) {
                $owner.val('0');
                $ownerSearchGroup.hide();
            }
            clearOwnerPick();
        }

        $search.on('keyup', debounce(function () {
            var q = $search.val().trim();
            clearSelection();
            if (q.length < 2) { $results.empty(); return; }
            $.getJSON(searchUrl, { type: $type.val(), q: q })
                .done(function (items) {
                    renderResults($results, items, function (it) { return it.name + ' (id ' + it.id + ')'; }, function (it) {
                        $id.val(it.id);
                        $name.val(it.name);
                        $search.val(it.name);
                        $selected.show().empty().append('Selected: ', $('<strong>').text(it.name));
                        refreshButton();
                    });
                })
                .fail(failed($results));
        }));

        $owner.on('change', function () {
            var other = $owner.val() === 'other';
            $ownerSearchGroup.toggle(other);
            if (!other) { $ownerSearch.val(''); $ownerResults.empty(); }
            clearOwnerPick();
        });

        $ownerSearch.on('keyup', debounce(function () {
            var q = $ownerSearch.val().trim();
            clearOwnerPick();
            if (q.length < 2) { $ownerResults.empty(); return; }
            $.getJSON(corporationsUrl, { q: q })
                .done(function (items) {
                    renderResults($ownerResults, items, function (it) { return it.name + (it.ticker ? ' [' + it.ticker + ']' : ''); }, function (it) {
                        $ownerId.val(it.id);
                        $ownerSearch.val(it.name);
                        $ownerSelected.show().empty().append('Owner: ', $('<strong>').text(it.name));
                        refreshButton();
                    });
                })
                .fail(failed($ownerResults));
        }));

        $type.on('change', function () { $search.val(''); $results.empty(); clearSelection(); syncType(); });
        syncType();

        // Structures from a system.
        var $sysSearch = $('#sys_search');
        var $sysResults = $('#sys_results');
        var $sysStructures = $('#sys_structures');
        var $sysList = $('#sys_list');
        var $sysBtn = $('#sys_add_btn');

        function refreshSysButton() {
            var ticked = $sysList.find('input[name="structure_ids[]"]:checked').length;
            $sysBtn.prop('disabled', ticked === 0);
            $sysBtn.html('<i class="fa fa-plus"></i> ' + (ticked > 0 ? 'Add ' + ticked + ' Ticked ' + (ticked === 1 ? 'Structure' : 'Structures') : 'Add Ticked Structures'));
        }

        function renderStructures(items) {
            $sysList.empty();
            $sysStructures.show();
            if (!items.length) {
                $sysList.append('<p class="text-muted">SeAT knows no structures in this system.</p>');
                refreshSysButton();
                return;
            }
            items.forEach(function (s) {
                var onList = listed.indexOf(s.id) !== -1;
                var ours = s.owner_id === ownCorporationId;
                var $row = $('<label class="pricing-rule" style="display:flex; align-items:center; gap:8px; margin-bottom:4px; cursor:pointer;"></label>');
                var $box = $('<input type="checkbox" name="structure_ids[]">').val(s.id).attr('data-ours', ours ? '1' : '0');
                var $text = $('<span></span>').append($('<strong>').text(s.name));
                if (s.type) { $text.append(' ', $('<span class="text-muted">').text(s.type)); }
                var owner = s.owner_name
                    ? (s.owner_ticker ? '[' + s.owner_ticker + '] ' : '') + s.owner_name
                    : (s.owner_id ? 'corporation #' + s.owner_id : 'owner unknown to SeAT');
                $text.append(' ', $('<span class="badge ' + (ours ? 'badge-success' : 'badge-secondary') + '">').text(owner));
                if (onList) { $text.append(' ', $('<span class="badge badge-info">').text('already on the list')); }
                $row.append($box, $text);
                $sysList.append($row);
            });
            refreshSysButton();
        }

        $sysSearch.on('keyup', debounce(function () {
            var q = $sysSearch.val().trim();
            if (q.length < 2) { $sysResults.empty(); return; }
            $.getJSON(searchUrl, { type: 'system', q: q })
                .done(function (items) {
                    renderResults($sysResults, items, function (it) { return it.name; }, function (it) {
                        $sysSearch.val(it.name);
                        $sysList.html('<p class="text-muted">Loading...</p>');
                        $sysStructures.show();
                        $.getJSON(structuresUrl, { system_id: it.id })
                            .done(renderStructures)
                            .fail(function () { $sysList.html('<p class="text-danger">Could not load the structures.</p>'); });
                    });
                })
                .fail(failed($sysResults));
        }));

        $sysList.on('change', 'input[name="structure_ids[]"]', refreshSysButton);
        $('#sys_tick_ours').on('click', function () {
            $sysList.find('input[name="structure_ids[]"]').each(function () { $(this).prop('checked', $(this).attr('data-ours') === '1'); });
            refreshSysButton();
        });
        $('#sys_tick_all').on('click', function () { $sysList.find('input[name="structure_ids[]"]').prop('checked', true); refreshSysButton(); });
        $('#sys_tick_none').on('click', function () { $sysList.find('input[name="structure_ids[]"]').prop('checked', false); refreshSysButton(); });
    })();
</script>
@endpush
