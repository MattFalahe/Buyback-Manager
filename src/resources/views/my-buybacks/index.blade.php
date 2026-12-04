@extends('buyback-manager::layouts.page')

@section('title', 'My Buybacks')
@section('page_header', 'My Buybacks')

@push('head')
    <link rel="stylesheet" href="{{ asset('vendor/buyback-manager/css/buyback-manager.css') }}?v=9">
@endpush

@section('bb-page-class', 'my-buybacks-page')

@section('bb-tabs')
    @include('buyback-manager::partials.page-tab', ['icon' => 'fa-hand-holding-usd', 'label' => 'My Buybacks'])
@endsection

@section('bb-body')
    @if(session('bb_not_named'))
        <div class="alert alert-info">
            <i class="fas fa-info-circle"></i>
            You are not named on any buyback programme, so there are no programme contracts or figures to show you.
            A Buyback Manager admin names each programme's managers and viewers under Settings, Programme Access.
            Your own buybacks are below.
        </div>
    @endif

    <div class="row">
        <div class="col-md-3">
            <div class="stats-box">
                <i class="fa fa-handshake stats-icon"></i>
                <div class="stats-number">{{ number_format($summary['sold']['count']) }}</div>
                <div class="stats-label">Buybacks sold</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stats-box">
                <i class="fa fa-coins stats-icon"></i>
                <div class="stats-number">{{ number_format($summary['sold']['isk'] / 1000000, 2) }}M</div>
                <div class="stats-label">ISK paid to you, all time</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stats-box">
                <i class="fa fa-calendar-alt stats-icon"></i>
                <div class="stats-number">{{ number_format($summary['this_month']['isk'] / 1000000, 2) }}M</div>
                <div class="stats-label">This month, {{ number_format($summary['this_month']['count']) }} {{ $summary['this_month']['count'] === 1 ? 'buyback' : 'buybacks' }}</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stats-box">
                <i class="fa fa-hourglass-half stats-icon"></i>
                <div class="stats-number">{{ number_format($summary['waiting']['count']) }}</div>
                <div class="stats-label">Waiting, {{ number_format($summary['waiting']['isk'] / 1000000, 2) }}M ISK asked</div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-8">
            <div class="card card-dark">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-file-contract"></i> Your contracts</h3>
                    <div class="card-tools">
                        <a href="{{ route('buyback.appraisal.index') }}" class="btn btn-sm btn-bb-primary">
                            <i class="fas fa-calculator"></i> New appraisal
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    <p class="text-muted">
                        Every buyback contract made by any of your characters. The key opens its quote, which shows
                        where the contract stands.
                    </p>
                    <div class="table-responsive">
                        <table class="table table-bb-styled table-compact">
                            <thead>
                                <tr>
                                    <th>Made</th>
                                    <th>Character</th>
                                    <th>Programme</th>
                                    <th>Key</th>
                                    <th>Status</th>
                                    <th class="text-right">Price</th>
                                    <th class="text-right">m3</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($contracts as $contract)
                                    @php
                                        $bbSetting = $contract->appraisal?->setting;
                                    @endphp
                                    <tr>
                                        <td>{{ $contract->issued_date?->format('Y-m-d H:i') ?? $contract->created_at?->format('Y-m-d H:i') }}</td>
                                        <td>{{ $contract->issuer->name ?? ('Character #' . $contract->issuer_id) }}</td>
                                        <td>{{ $contract->corporation->name ?? ('#' . $contract->corporation_id) }}</td>
                                        <td>
                                            @if($contract->appraisal_public_id && $bbSetting)
                                                <a href="{{ route('buyback-manager.public.appraisal', ['ticker' => $bbSetting->public_slug, 'key' => $contract->appraisal_public_id]) }}">
                                                    <code>{{ $contract->appraisal_public_id }}</code>
                                                </a>
                                            @elseif($contract->quoted_key)
                                                <code>{{ $contract->quoted_key }}</code>
                                            @endif
                                        </td>
                                        <td>
                                            @if($contract->isMatched())
                                                <span class="contract-status {{ $contract->displayStatus() }}">
                                                    {{ ucfirst(str_replace('_', ' ', $contract->displayStatus())) }}
                                                </span>
                                            @else
                                                <span class="badge badge-warning" title="The key in the contract matched no quote, so a director looks at it by hand">Key not found</span>
                                            @endif
                                        </td>
                                        <td class="text-right">{{ number_format((float) $contract->asked_price, 2) }} ISK</td>
                                        <td class="text-right">{{ $contract->total_volume !== null ? number_format((float) $contract->total_volume, 2) : '' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center text-muted">
                                            None of your characters has made a buyback contract yet.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                @if($contracts->hasPages())
                    <div class="card-footer">{{ $contracts->links() }}</div>
                @endif
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card card-dark">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-chart-bar"></i> Sold by month</h3>
                </div>
                <div class="card-body">
                    <table class="table table-bb-styled table-compact">
                        <thead>
                            <tr>
                                <th>Month</th>
                                <th class="text-center">Buybacks</th>
                                <th class="text-right">ISK paid</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach(array_reverse($summary['months'], true) as $month)
                                <tr>
                                    <td>{{ $month['label'] }}</td>
                                    <td class="text-center">{{ $month['count'] }}</td>
                                    <td class="text-right">{{ number_format($month['isk'], 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <small class="text-muted">
                        A buyback counts in the month its contract was accepted, at the price the contract paid.
                        A contract whose key matched no quote is not counted.
                    </small>
                </div>
            </div>
        </div>
    </div>
@endsection
