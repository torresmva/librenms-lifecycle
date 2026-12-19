@extends('layouts.librenmsv1')

@section('title', 'Lifecycle summary')

@section('content')
@include('eol-network::_style')
@php
    // a real count never shows as 0%
    $pct = fn ($n, $of) => ! $of ? '0' : ($n > 0 && 100 * $n / $of < 1 ? '<1' : (string) round(100 * $n / $of));
    $atRiskN = $share['past_support'] + $share['support_ending'];
    $knownN = $total - $share['unknown'];
    $qmax = max(1, max($quarters));
    $bar = function (array $sh, int $total, string $cls = '') use ($labels) {
        $out = '';
        foreach ($sh as $b => $n) {
            if ($n > 0) {
                $out .= '<span class="eoln-seg eolp-st-' . e($b) . '" style="flex-basis:' . round(100 * $n / max(1, $total), 2) . '%" title="' . e($labels[$b] . ': ' . $n . ' of ' . $total) . '"></span>';
            }
        }

        return new \Illuminate\Support\HtmlString('<div class="eoln-sbar ' . $cls . '" role="img" aria-label="' . e(collect($sh)->map(fn ($n, $b) => $labels[$b] . ' ' . $n)->implode(', ')) . '">' . $out . '</div>');
    };
@endphp
<div class="container-fluid eoln eoln-sum-page">
    @include('eol-network::_tabs', ['active' => 'summary', 'plansEnabled' => $plansEnabled])
    <div class="eoln-head">
        <h3>Lifecycle summary <small>{{ now()->format('Y-m-d') }} · {{ $total }} {{ \Illuminate\Support\Str::plural('device', $total) }}</small></h3>
        <div class="eoln-toolbar eoln-noprint">
            <span class="eoln-tb-label">Support ending within</span>
            <div class="btn-group btn-group-sm" role="group" aria-label="Support window">
                @foreach([6, 12, 18, 24, 36] as $w)
                    <a class="btn btn-default {{ $w === $window ? 'active' : '' }}" href="{{ url('plugin/eol-network/summary') }}?window={{ $w }}">{{ $w }} mo</a>
                @endforeach
            </div>
            <span class="eoln-tb-sep"></span>
            @if($plansEnabled)<a class="btn btn-default btn-sm" href="{{ url('plugin/eol-network/review.csv') }}?window={{ $window }}" title="Every device past or near end of support, with its plan and sign-off: the yearly review record"><i class="fa fa-check-square-o"></i> Review export</a>@endif
            <button type="button" class="btn btn-default btn-sm" onclick="window.print()"><i class="fa fa-print"></i> Print</button>
        </div>
    </div>

    @if(! $configured && $share['unknown'] === $total)
        <div class="panel panel-default"><div class="panel-body">
            The summary needs lifecycle data from eol.network. <a href="{{ url('plugin/settings/eol-network') }}">Add an integration key</a> to start.
        </div></div>
    @else
    <p class="eoln-hero">
        <b>{{ $pct($atRiskN, $knownN) }}%</b> of devices with lifecycle data are past end of support or reach it within {{ $window }} months
        <span class="eoln-sub">· {{ $atRiskN }} of {{ $knownN }}@if($share['unknown']). Another {{ $share['unknown'] }} {{ \Illuminate\Support\Str::plural('device', $share['unknown']) }} ({{ $pct($share['unknown'], $total) }}% of the fleet) {{ $share['unknown'] === 1 ? 'has' : 'have' }} no lifecycle data yet and {{ $share['unknown'] === 1 ? 'is' : 'are' }} not counted as safe.@endif</span>
    </p>

    <div class="eoln-sum">
        <div class="eoln-sum-cell">
            <div class="eoln-sum-n">{{ $pct($share['past_support'], $knownN) }}%</div>
            <div class="eoln-sum-l">of devices with lifecycle data are past end of support · {{ $share['past_support'] }} of {{ $knownN }}</div>
        </div>
        <div class="eoln-sum-cell">
            <div class="eoln-sum-n">{{ $pct($kev->devices, $kev->known) }}%</div>
            <div class="eoln-sum-l">of devices with lifecycle data run a platform with CISA KEV CVEs recorded · {{ $kev->devices }} on {{ $kev->models }} {{ \Illuminate\Support\Str::plural('model', $kev->models) }}</div>
        </div>
        @if($plan)
            <a class="eoln-sum-cell" href="{{ url('plugin/eol-network/plans') }}">
                <div class="eoln-sum-n">{{ $pct($plan->planned, $plan->atRisk) }}%</div>
                <div class="eoln-sum-l">of devices past or near end of support have a plan · {{ $plan->planned }} of {{ $plan->atRisk }}, {{ $plan->approved }} signed off</div>
            </a>
            <a class="eoln-sum-cell" href="{{ url('plugin/eol-network/plans') }}?plan=planned">
                <div class="eoln-sum-n {{ $plan->overdue ? '' : 'is-zero' }}">{{ $plan->overdue }}</div>
                <div class="eoln-sum-l">{{ \Illuminate\Support\Str::plural('plan', $plan->overdue) }} past {{ $plan->overdue === 1 ? 'its' : 'their' }} target date</div>
            </a>
        @endif
        <div class="eoln-sum-cell">
            <div class="eoln-sum-n {{ $share['unknown'] ? '' : 'is-zero' }}">{{ $pct($share['unknown'], $total) }}%</div>
            <div class="eoln-sum-l">without lifecycle data · <a href="{{ url('plugin/eol-network/overrides') }}">review</a></div>
        </div>
    </div>

    <div class="panel panel-default eoln-panel">
        <div class="panel-heading"><h3 class="panel-title">Devices by lifecycle status</h3></div>
        <div class="panel-body">
            {{ $bar($share, $total) }}
            <table class="table table-condensed eoln-legend">
                @foreach($share as $b => $n)
                    <tr>
                        <td><span class="eolp-status eolp-st-{{ $b }}">{{ $b === 'support_ending' ? "Support ends within $window months" : $labels[$b] }}</span></td>
                        <td class="eoln-num">{{ $n }}</td>
                        <td class="eoln-num eoln-sub">{{ $pct($n, $total) }}%</td>
                    </tr>
                @endforeach
            </table>
        </div>
    </div>

    <div class="row">
        <div class="col-md-6">
            <div class="panel panel-default eoln-panel">
                <div class="panel-heading"><h3 class="panel-title">End of support by quarter</h3><span class="eoln-ph-note">devices · {{ $pastSupport }} already past</span></div>
                <table class="table table-condensed eoln-qtable">
                    @foreach($quarters as $label => $n)
                        <tr title="{{ $n }} {{ \Illuminate\Support\Str::plural('device', $n) }} reach end of support in {{ $label }}">
                            <td class="eoln-qlabel">{{ $label }}</td>
                            <td><span class="eoln-qbar" style="width:{{ $n ? max(1, round(100 * $n / $qmax)) : 0 }}%"></span></td>
                            <td class="eoln-num">{{ $n ?: '—' }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
            @if($plan && $plan->atRisk)
                <div class="panel panel-default eoln-panel">
                    <div class="panel-heading"><h3 class="panel-title">Plans for devices past or near end of support</h3></div>
                    <table class="table table-condensed eoln-legend">
                        @foreach($plan->decisions as $k => $n)
                            <tr><td><i class="fa fa-fw {{ \EolNetwork\LibreNMS\Models\EolPlan::ICONS[$k] ?? 'fa-circle' }} eoln-sub"></i> {{ \EolNetwork\LibreNMS\Models\EolPlan::DECISIONS[$k] }}</td><td class="eoln-num">{{ $n }}</td><td class="eoln-num eoln-sub">{{ $pct($n, $plan->atRisk) }}%</td></tr>
                        @endforeach
                        <tr><td><span class="eolp-noplan"><i class="fa fa-fw fa-circle-o"></i>No plan</span></td><td class="eoln-num">{{ $plan->atRisk - $plan->planned }}</td><td class="eoln-num eoln-sub">{{ $pct($plan->atRisk - $plan->planned, $plan->atRisk) }}%</td></tr>
                    </table>
                </div>
            @endif
        </div>
        <div class="col-md-6">
            @foreach(['By location' => $byLocation, 'By vendor' => $byVendor] as $title => $groups)
                @if($title === 'By location' && $groups->count() === 1 && $groups[0]->name === 'No location')
                    <div class="panel panel-default eoln-panel"><div class="panel-heading"><h3 class="panel-title">By location</h3></div>
                        <div class="panel-body eoln-sub">No device has a location set in LibreNMS, so there is no breakdown by site.</div></div>
                    @continue
                @endif
                <div class="panel panel-default eoln-panel">
                    <div class="panel-heading"><h3 class="panel-title">{{ $title }}</h3><span class="eoln-ph-note">top {{ $groups->count() }} by devices past or near end of support</span></div>
                    <table class="table table-condensed eoln-breakdown">
                        <thead><tr><th></th><th></th><th class="eoln-num">Past or near</th><th class="eoln-num">Devices</th></tr></thead>
                        @foreach($groups as $g)
                            <tr>
                                <td class="eoln-bname" title="{{ $g->name }}">{{ $g->name }}</td>
                                <td class="eoln-bbar">{{ $bar($g->share, $g->total, 'is-mini') }}</td>
                                <td class="eoln-num">{{ $g->share['past_support'] + $g->share['support_ending'] }}</td>
                                <td class="eoln-num eoln-sub">{{ $g->total }}</td>
                            </tr>
                        @endforeach
                    </table>
                </div>
            @endforeach
        </div>
    </div>
    <p class="eoln-sub eoln-foot2">Lifecycle data from eol.network. KEV counts are CVEs in CISA's Known Exploited Vulnerabilities catalogue recorded against a platform; whether each applies depends on the software version. Devices without lifecycle data are shown as such and never counted as current.</p>
    @endif
</div>
@endsection
