{{--
    The shell most of the plugin's pages sit in, the same as the other
    plugins' pages: a tab naming the page on top and a dark body holding the
    page's cards. A page sets bb-page-class to its own class, fills bb-tabs
    with partials.page-tab, bb-body with its content, and bb-after with
    anything that has to stay outside the wrapper, such as its modals.
--}}
@extends('web::layouts.grids.12')

@section('full')
<div class="buyback-manager-wrapper buyback-manager-dashboard @yield('bb-page-class')">
    <div class="card card-dark card-tabs bb-page">
        <div class="card-header p-0 pt-1">
            <ul class="nav nav-tabs">
                @yield('bb-tabs')
            </ul>
        </div>
        <div class="card-body">
            <div class="tab-content">
                @yield('bb-body')
            </div>
        </div>
    </div>
</div>
@yield('bb-after')
@endsection
