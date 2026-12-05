{{-- The plugins a setting needs, and whether this server has them, so the
     setting says there and then whether it can work. Expects $need, one
     entry of PluginStatus::forSettings() or null, and optionally $switch, a
     Features key whose master switch the setting also answers to. --}}
@php
    $bbSwitch = isset($switch) ? ($features[$switch] ?? null) : null;
@endphp
@if(! empty($need['badges']) || ($bbSwitch && ! $bbSwitch['switched_on']))
    <span class="bb-plugin-needs">
        @foreach($need['badges'] ?? [] as $badge)
            <span class="badge badge-{{ $badge['tone'] }}" title="{{ $badge['title'] ?? '' }}">{{ $badge['label'] }}</span>
        @endforeach
        @if($bbSwitch && ! $bbSwitch['switched_on'])
            <span class="badge badge-secondary" title="An admin switches it on for every programme on the Features tab.">{{ $bbSwitch['label'] }}: off on the Features tab</span>
        @endif
    </span>
@endif
