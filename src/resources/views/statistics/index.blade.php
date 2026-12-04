@extends('buyback-manager::layouts.page')

@section('title', 'Buyback Manager - Statistics')
@section('page_header', 'Buyback Statistics')

@push('head')
    <link rel="stylesheet" href="{{ asset('vendor/buyback-manager/css/buyback-manager.css') }}?v=9">
@endpush

@section('bb-page-class', 'statistics-page')

@section('bb-tabs')
    @include('buyback-manager::partials.page-tab', ['icon' => 'fa-chart-line', 'label' => 'Statistics'])
@endsection

@section('bb-body')
        <!-- Filter Box -->
        <div class="card card-dark">
            <div class="card-body">
                <form method="GET" action="{{ route('buyback-manager.statistics.index') }}" id="filter-form">
                <div class="row">
                    <div class="col-md-3">
                        <div class="form-group">
                            <label for="corporation-filter">Corporation</label>
                            <select name="corporation_id" id="corporation-filter" class="form-control">
                                <option value="">All Corporations</option>
                                @foreach($corporations as $corpId => $corpName)
                                    <option value="{{ $corpId }}" {{ request('corporation_id') == $corpId ? 'selected' : '' }}>
                                        {{ $corpName }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-group">
                            <label for="date-from">Date From</label>
                            <input type="date" name="date_from" id="date-from" class="form-control" 
                                   value="{{ $dateFrom }}">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-group">
                            <label for="date-to">Date To</label>
                            <input type="date" name="date_to" id="date-to" class="form-control" 
                                   value="{{ $dateTo }}">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-group">
                            <label>&nbsp;</label>
                            <button type="submit" class="btn btn-bb-primary form-control">
                                <i class="fa fa-filter"></i> Apply Filter
                            </button>
                        </div>
                    </div>
                </div>
                </form>
            </div>
        </div>

        <!-- Summary Stats -->
        <div class="row">
            <div class="col-md-3">
                <div class="stats-box">
                    <i class="fa fa-dollar-sign stats-icon"></i>
                    <div class="stats-number">{{ number_format($totalValue / 1000000, 2) }}M</div>
                    <div class="stats-label">Total Value (ISK)</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-box">
                    <i class="fa fa-file-contract stats-icon"></i>
                    <div class="stats-number">{{ number_format($totalContracts) }}</div>
                    <div class="stats-label">Total Contracts</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-box">
                    <i class="fa fa-boxes stats-icon"></i>
                    <div class="stats-number">{{ number_format($totalItems) }}</div>
                    <div class="stats-label">Total Items</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-box">
                    <i class="fa fa-cube stats-icon"></i>
                    <div class="stats-number">{{ number_format($totalVolume, 0) }}</div>
                    <div class="stats-label">Total Volume (m3)</div>
                </div>
            </div>
        </div>

        <!-- Charts -->
        <div class="row">
            <div class="col-md-12">
                <div class="card card-dark">
                    <div class="card-header">
                        <h3 class="card-title">Daily Buyback Activity</h3>
                    </div>
                    <div class="card-body">
                        <div style="height: 400px;">
                            <canvas id="daily-chart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Top Contributors -->
        <div class="row">
            <div class="col-md-12">
                <div class="card card-dark">
                    <div class="card-header">
                        <h3 class="card-title">Top Contributors</h3>
                    </div>
                    <div class="card-body">
                        @forelse($topContributors as $index => $contributor)
                            <div class="top-contributor">
                                <div>
                                    <span class="contributor-rank">{{ $index + 1 }}</span>
                                    <img src="https://images.evetech.net/characters/{{ $contributor->issuer_id }}/portrait?size=32" 
                                         style="width: 32px; height: 32px; vertical-align: middle; margin-right: 10px;">
                                    <span class="contributor-name">{{ $contributor->issuer->name ?? 'Unknown' }}</span>
                                </div>
                                <div class="contributor-stats">
                                    <div style="font-size: 18px; font-weight: bold; color: #00a65a;">
                                        {{ number_format($contributor->total, 2) }} ISK
                                    </div>
                                    <div style="font-size: 12px; color: #666;">
                                        {{ number_format($contributor->count) }} contracts
                                    </div>
                                </div>
                            </div>
                        @empty
                            <p class="text-muted text-center">No data available for the selected period</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <!-- Additional Stats -->
        <div class="row">
            <div class="col-md-6">
                <div class="card card-dark">
                    <div class="card-header">
                        <h3 class="card-title">Average Contract Value</h3>
                    </div>
                    <div class="card-body">
                        <div style="text-align: center; padding: 20px;">
                            <div style="font-size: 36px; font-weight: bold; color: #f39c12;">
                                {{ $totalContracts > 0 ? number_format($totalValue / $totalContracts, 2) : '0.00' }} ISK
                            </div>
                            <div style="color: #666; margin-top: 10px;">Per Contract</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card card-dark">
                    <div class="card-header">
                        <h3 class="card-title">Average Items Per Contract</h3>
                    </div>
                    <div class="card-body">
                        <div style="text-align: center; padding: 20px;">
                            <div style="font-size: 36px; font-weight: bold; color: #3c8dbc;">
                                {{ $totalContracts > 0 ? number_format($totalItems / $totalContracts, 0) : '0' }}
                            </div>
                            <div style="color: #666; margin-top: 10px;">Items Per Contract</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
@endsection

@push('javascript')
    <script>
        // Pass data to JavaScript
        window.chartData = {
            daily: @json($dailyStats)
        };
    </script>
    <script src="{{ asset('vendor/buyback-manager/js/buyback-manager.js') }}?v=3"></script>
    {{-- statistics.js is written for Chart.js 3. SeAT's layout loads 2.9.4,
         which cannot read its axes and draws nothing, so this page brings its own. --}}
    <script src="{{ asset('vendor/buyback-manager/js/chart.min.js') }}"></script>
    <script src="{{ asset('vendor/buyback-manager/js/statistics.js') }}"></script>
@endpush
