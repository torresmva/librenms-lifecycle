@extends('layouts.librenmsv1')

@section('title', 'Lifecycle plans')

@section('content')
@include('eol-network::_style')
@php
    $fmt = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('Y-m-d') : '';
    $filtered = $filters['q'] || $filters['plan'] || $filters['vendor'] || $filters['scope'] !== 'attention';
    $planned = $rows->count() - $unplanned;
@endphp
<div class="container-fluid eoln">
    @include('eol-network::_tabs', ['active' => 'plans'])
    <div class="eolp-head">
        <div>
            <h3>Lifecycle plans</h3>
            <div class="eolp-meta">@if($filters['scope'] === 'as_of')<b>{{ $rows->count() }}</b> {{ \Illuminate\Support\Str::plural('device', $rows->count()) }} reach {{ strtolower($milestones[$filters['milestone']]) }} on or before {{ $filters['asof'] }}@else<b>{{ $rows->count() }}</b> devices in this list @endif · <b>{{ $unplanned }}</b> without a plan · {{ $planned }} planned</div>
        </div>
        <div class="eoln-toolbar">
            <a class="btn btn-default btn-sm" href="{{ url('plugin/eol-network/review.csv') }}?window={{ $window }}" title="Every device past or near end of support, with its plan and sign-off: the yearly review record"><i class="fa fa-check-square-o"></i> Review export</a>
            <a class="btn btn-default btn-sm" href="{{ url('plugin/eol-network/export.csv') }}?{{ $listQuery }}" title="Exactly the devices in this list, with serials, chassis part and plans"><i class="fa fa-download"></i> Export CSV</a>
        </div>
    </div>
    @if(session('eol_status'))<div class="alert alert-success">{{ session('eol_status') }}</div>@endif

    <div class="panel panel-default">
        <div class="panel-heading">
            <form method="get" class="eolp-filters">
                <select name="scope" class="form-control" onchange="this.form.submit()" aria-label="Lifecycle state">
                    @foreach($scopes as $k => $l)<option value="{{ $k }}" {{ $filters['scope'] === $k ? 'selected' : '' }}>{{ $k === 'support_ending' ? "Support ending within $window months" : $l }}</option>@endforeach
                </select>
                @if($filters['scope'] === 'as_of')
                    <select name="milestone" class="form-control" onchange="this.form.submit()" aria-label="Milestone">
                        @foreach($milestones as $k => $l)<option value="{{ $k }}" {{ $filters['milestone'] === $k ? 'selected' : '' }}>{{ $l }}</option>@endforeach
                    </select>
                    <span class="eoln-tb-label">on or before</span>
                    <input type="date" name="asof" value="{{ $filters['asof'] }}" class="form-control" onchange="this.form.submit()" aria-label="As of date" style="width:auto">
                @endif
                <select name="plan" class="form-control" onchange="this.form.submit()" aria-label="Plan state">
                    @foreach($planFilters as $k => $l)<option value="{{ $k }}" {{ $filters['plan'] === $k ? 'selected' : '' }}>{{ $l }}</option>@endforeach
                </select>
                <select name="vendor" class="form-control" onchange="this.form.submit()" aria-label="Vendor">
                    <option value="">All vendors</option>
                    @foreach($vendors as $v)<option value="{{ $v }}" {{ $filters['vendor'] === $v ? 'selected' : '' }}>{{ \EolNetwork\LibreNMS\Support\Fleet::vendorName($v) }}</option>@endforeach
                </select>
                <select name="window" class="form-control" onchange="this.form.submit()" title="What counts as support ending" aria-label="Support ending window">
                    @foreach([6, 12, 18, 24, 36] as $w)<option value="{{ $w }}" {{ (int) $filters['window'] === $w ? 'selected' : '' }}>{{ $w }} month window</option>@endforeach
                </select>
                <div class="eolp-search">
                    <i class="fa fa-search"></i>
                    <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Host, location, part, owner, successor" aria-label="Search">
                </div>
                <button class="btn btn-default btn-sm">Filter</button>
                @if($filtered)<a href="{{ url('plugin/eol-network/plans') }}" class="btn btn-link btn-sm">Reset</a>@endif
            </form>
        </div>
        <table class="table table-condensed table-striped eolp-list">
            <thead><tr>
                <th>Device</th><th class="eolp-c-loc">Location</th><th>Part</th><th>Status</th><th class="eolp-c-eos">End of sale</th><th>End of support</th><th class="text-right">KEV</th>
                <th class="eolp-sep">Plan</th><th>Successor</th><th>Target</th><th>Owner</th><th class="eolp-go"></th>
            </tr></thead>
            <tbody>
            @forelse($rows as $r)
                @php
                    $href = url('plugin/eol-network/plans/device/' . $r->device_id) . ($listQuery ? '?' . $listQuery : '');
                    $days = $r->last_date_of_support ? (int) $today->diffInDays(\Illuminate\Support\Carbon::parse($r->last_date_of_support), false) : null;
                @endphp
                <tr class="eolp-row eolp-st-{{ $r->eol_status }}" onclick="if (!event.target.closest('a')) location.href=this.dataset.href" data-href="{{ $href }}">
                    <td class="eolp-dev"><a href="{{ $href }}">{{ $r->name }}</a></td>
                    <td class="eolp-c-loc"><span class="eolp-trunc" title="{{ $r->location }}">{{ $r->location }}</span></td>
                    <td><span title="LibreNMS: {{ $r->hardware }}">{{ $r->product_id }}</span> <span class="eolp-sub eolp-vendor">{{ \EolNetwork\LibreNMS\Support\Fleet::vendorName($r->vendor_slug) }}</span></td>
                    <td><span class="eolp-status eolp-st-{{ $r->eol_status }}">{{ $labels[$r->eol_status] }}</span></td>
                    <td class="eolp-num eolp-c-eos">{{ $fmt($r->end_of_sale_date) }}</td>
                    <td class="eolp-num">{{ $fmt($r->last_date_of_support) }}@if($days !== null)<span class="eolp-rel">{{ $days < 0 ? abs($days) . 'd ago' : 'in ' . $days . 'd' }}</span>@endif</td>
                    <td class="text-right">
                        @if($r->kev_exposed)
                            @include('eol-network::_kev', ['url' => $r->url, 'count' => $r->kev_count])
                        @endif
                    </td>
                    @if($r->plan)
                        <td class="eolp-sep"><span class="eolp-plan"><i class="fa fa-fw {{ \EolNetwork\LibreNMS\Models\EolPlan::ICONS[$r->plan->decision] ?? 'fa-circle' }}"></i>{{ $decisions[$r->plan->decision] ?? $r->plan->decision }}</span>@if(! $r->device_plan)<span class="eolp-scope" title="From the plan for every {{ $r->hardware }}">· model</span>@endif</td>
                        <td><span class="eolp-trunc">{{ $r->plan->successor }}</span></td>
                        <td class="eolp-num">{{ $fmt($r->plan->target_date) }}</td>
                        <td><span class="eolp-trunc" style="max-width:120px">{{ $r->plan->owner }}</span></td>
                    @else
                        <td class="eolp-sep"><span class="eolp-noplan"><i class="fa fa-fw fa-circle-o"></i>No plan</span></td>
                        <td></td><td></td><td></td>
                    @endif
                    <td class="eolp-go"><i class="fa fa-angle-right"></i></td>
                </tr>
            @empty
                <tr class="eolp-empty"><td colspan="12" class="eolp-sub">@if(! $configured)Devices appear here once eol.network has lifecycle data for them. @if($canEdit)<a href="{{ url('plugin/settings/eol-network') }}">Add an eol.network key</a>@else A LibreNMS admin needs to add an eol.network key.@endif @else No devices match these filters.@endif @if($configured && $filtered) <a href="{{ url('plugin/eol-network/plans') }}">Reset filters</a>@endif</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
