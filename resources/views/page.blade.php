@include('eol-network::_style')
@if($eolFailed ?? false)
    <div class="container-fluid"><div class="alert alert-warning" style="margin-top:12px">eol.network data is unavailable right now. Details are in the LibreNMS log.</div></div>
@else
@php
    $fmt = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('Y-m-d') : null;
    $q = fn (array $over) => url('plugin/eol-network') . '?' . http_build_query(array_filter(array_merge(['window' => $window, 'status' => $filter], $over), fn ($v) => $v !== '' && $v !== null));
    $known = collect(['past_support', 'support_ending', 'past_sale', 'current'])->sum(fn ($k) => $counts[$k] ?? 0);
    $cols = 7 + ($plansEnabled ? 1 : 0) + ($canAdmin ? 1 : 0);
    $decisions = \EolNetwork\LibreNMS\Models\EolPlan::DECISIONS;
    // shorter status words for the dense table; the full label is in the tooltip
    $short = ['past_support' => 'Past support', 'support_ending' => 'Support ending', 'past_sale' => 'End of sale', 'current' => 'Current'];
    $why = [
        'possible' => 'eol.network suggested a part, but the match is not certain. Not counted above until you confirm it with an override.',
        'unconfirmed' => 'eol.network has related parts but not this exact model. Set the chassis part number as an override.',
        'override_bad' => 'The part set as an override was not found on eol.network.',
        'no_dates' => 'The matched eol.network record has no end of sale or end of support date. Not counted as current.',
        'unmatched' => 'eol.network has nothing matching these part numbers. That does not mean they are current: check the part, or set an override.',
        'not_covered' => 'eol.network does not track these vendors yet.',
        'ignored' => 'Set to "don\'t track" by an admin.',
    ];
@endphp
<div class="container-fluid eoln">
    @include('eol-network::_tabs', ['active' => 'overview', 'plansEnabled' => $plansEnabled])
    <div class="eoln-head">
        <h3>Hardware lifecycle <small>from eol.network</small></h3>
        @php $hasData = $configured || $byProduct->isNotEmpty() || $attention->isNotEmpty(); @endphp
        @if($hasData)
        <div class="eoln-toolbar">
            <span class="eoln-tb-label">Support ending within</span>
            <div class="btn-group btn-group-sm" role="group" aria-label="Support window">
                @foreach($windows as $w)
                    <a class="btn btn-default {{ $w === $window ? 'active' : '' }}" href="{{ $q(['window' => $w]) }}">{{ $w }} mo</a>
                @endforeach
            </div>
            <span class="eoln-tb-sep"></span>
            <a class="btn btn-default btn-sm" href="{{ $exportUrl }}" title="One row per device, with the current filter"><i class="fa fa-download"></i> Export CSV</a>
        </div>
        @endif
    </div>

    @if(session('eol_status'))<div class="alert alert-success">{{ session('eol_status') }}</div>@endif
    @if(session('eol_error'))<div class="alert alert-danger">{{ session('eol_error') }}</div>@endif

    @if(! $configured)
        <div class="panel panel-default eoln-panel">
            <div class="panel-heading"><h3 class="panel-title">Connect eol.network</h3></div>
            <div class="panel-body">
                <p>End of sale, end of support and known-exploited CVEs for your {{ $total }} {{ \Illuminate\Support\Str::plural('device', $total) }} need an eol.network integration key. Keys are free.</p>
                @if($canAdmin)
                    <a class="btn btn-primary btn-sm" href="{{ url('plugin/settings/eol-network') }}">Add key</a>
                    <a class="btn btn-default btn-sm" href="https://eol.network/account/api?purpose=librenms" target="_blank" rel="noopener">Get a key <i class="fa fa-external-link"></i></a>
                @else
                    <p class="eoln-muted" style="margin:0">A LibreNMS admin can add it under Plugins &gt; eol-network &gt; Settings.</p>
                @endif
            </div>
        </div>
    @endif
    @if($hasData)

    <div class="eoln-sum">
        <a class="eoln-sum-cell is-first {{ $filter === '' ? 'is-active' : '' }}" href="{{ $q(['status' => '']) }}" title="Show all models">
            <div class="eoln-sum-n">{{ $total }}</div>
            <div class="eoln-sum-l">devices · {{ $total ? round(100 * $known / $total) : 0 }}% matched to an eol.network record</div>
        </a>
        @foreach(['past_support', 'support_ending', 'past_sale', 'current'] as $st)
            @php $n = $counts[$st] ?? 0; @endphp
            <a class="eoln-sum-cell eolp-st-{{ $st }} {{ $filter === $st ? 'is-active' : '' }}" href="{{ $q(['status' => $st]) }}" title="Show only: {{ $labels[$st] }}">
                <div class="eoln-sum-n {{ $n ? '' : 'is-zero' }}">{{ $n }}</div>
                <div class="eoln-sum-l"><span class="eolp-status eolp-st-{{ $st }}">{{ $st === 'support_ending' ? "Support ends ≤ $window mo" : $labels[$st] }}</span></div>
            </a>
        @endforeach
        @if($plansEnabled)
            <a class="eoln-sum-cell" href="{{ url('plugin/eol-network/plans') }}?plan=none&window={{ $window }}" title="Open plans, filtered to devices without one">
                <div class="eoln-sum-n {{ $unplannedAtRisk ? '' : 'is-zero' }}">{{ $unplannedAtRisk }}</div>
                <div class="eoln-sum-l">past or ending support with no plan &rarr;</div>
            </a>
        @endif
        <div class="eoln-sum-cell" title="Devices whose matched model has CVEs from CISA's Known Exploited Vulnerabilities catalog recorded against it. They may apply; check the firmware in use.">
            <div class="eoln-sum-n {{ $kevDevices ? '' : 'is-zero' }}">{{ $kevDevices }}</div>
            <div class="eoln-sum-l">on models with CISA KEV CVEs recorded (may apply)</div>
        </div>
    </div>

    <div class="panel panel-default eoln-panel">
        <div class="panel-heading">
            <h3 class="panel-title">By model</h3>
            <span class="eoln-ph-note">{{ $byProduct->count() }} {{ \Illuminate\Support\Str::plural('model', $byProduct->count()) }} · soonest end of support first</span>
            @if($filter)<span class="eoln-ph-right">Showing <span class="eolp-status eolp-st-{{ $filter }}">{{ $labels[$filter] }}</span> · <a href="{{ $q(['status' => '']) }}">clear filter</a></span>@endif
        </div>
        <table class="table table-condensed table-hover eolp-list">
            <thead><tr>
                <th>Vendor</th><th>Model</th><th>Status</th><th class="eoln-num">Devices</th><th class="eolp-c-eos">End of sale</th><th>End of support</th><th>KEV</th>@if($plansEnabled)<th>Plan</th>@endif
                @if($canAdmin)<th class="eoln-fix"><span class="sr-only">Override</span></th>@endif
            </tr></thead>
            <tbody>
            @forelse($byProduct as $g)
                @php $p = $g->first; $hw = $g->models->pluck('hardware')->implode(', '); @endphp
                <tr class="eolp-rowbar eolp-st-{{ $g->status }}">
                    <td class="eoln-vcell">{{ \EolNetwork\LibreNMS\Support\Fleet::vendorName($p->vendor_slug) }}</td>
                    <td class="eoln-mcell">
                        <a href="{{ $p->url }}" target="_blank" rel="noopener" title="@if($hw !== '')LibreNMS: {{ $hw }} · @endif Open on eol.network">{{ $p->product_id }}</a>
                        @if($g->override) <span class="eoln-vendor" title="Matched by an admin override">· override</span>@endif
                        @if($hw !== '' && $hw !== $p->product_id) <span class="eoln-vendor eolp-vendor eolp-trunc" style="max-width:170px" title="LibreNMS hardware: {{ $hw }}">· {{ $hw }}</span>@endif
                    </td>
                    <td><span class="eolp-status eolp-st-{{ $g->status }}" title="{{ $labels[$g->status] }}">{{ $short[$g->status] ?? $labels[$g->status] }}</span></td>
                    <td class="eoln-num">
                        <details class="eoln-pop">
                            <summary title="Show devices">{{ $g->devices->count() }}<i class="fa fa-caret-down"></i></summary>
                            <div class="eoln-pop-body">
                                <div class="eoln-pop-h">{{ $g->devices->count() }} {{ \Illuminate\Support\Str::plural('device', $g->devices->count()) }} on {{ $p->product_id }}</div>
                                @foreach($g->devices as $d)
                                    <a href="{{ url('device/' . $d->device_id) }}">{{ $d->name }}</a>
                                @endforeach
                            </div>
                        </details>
                    </td>
                    <td class="eoln-date eolp-c-eos">{!! $fmt($p->end_of_sale_date) ? e($fmt($p->end_of_sale_date)) : '<span class="eoln-dash">—</span>' !!}</td>
                    <td class="eoln-date">{!! $fmt($p->last_date_of_support) ? '<strong>' . e($fmt($p->last_date_of_support)) . '</strong>' : '<span class="eoln-dash">—</span>' !!}</td>
                    <td>
                        @if($p->kev_exposed)
                            @include('eol-network::_kev', ['url' => $p->url, 'count' => $p->kev_count])
                        @else
                            <span class="eoln-dash">—</span>
                        @endif
                    </td>
                    @if($plansEnabled)
                        <td class="eoln-plancell">
                            @php $mp = $g->devices->first()->model_plan; @endphp
                            @php $modelPlan = $g->models->count() === 1 ? $mp : null; @endphp
                            @if($modelPlan)
                                @php $bits = array_filter([$modelPlan->successor ? '→ ' . $modelPlan->successor : null, $modelPlan->target_date ? 'by ' . \Illuminate\Support\Carbon::parse($modelPlan->target_date)->format('Y-m-d') : null, $modelPlan->owner]); @endphp
                                <span class="eolp-plan" title="{{ $modelPlan->notes }}"><i class="fa fa-fw {{ \EolNetwork\LibreNMS\Models\EolPlan::ICONS[$modelPlan->decision] ?? 'fa-circle' }}"></i>{{ $decisions[$modelPlan->decision] ?? $modelPlan->decision }}</span>@if($bits) <span class="eolp-sub eoln-planbits" title="{{ $modelPlan->notes }}">{{ implode(' · ', $bits) }}</span>@endif
                            @elseif($g->ownPlans > 0)
                                <span>{{ $g->ownPlans === $g->devices->count() ? 'Planned per device' : $g->ownPlans . ' with own plan' }}</span>
                            @else
                                <span class="eolp-noplan"><i class="fa fa-fw fa-circle-o"></i>No plan</span>
                            @endif
                            @if($g->unplanned)
                                <a class="eoln-planlink" href="{{ url('plugin/eol-network/plans') }}?scope=all&plan=none&q={{ urlencode($p->product_id) }}">{{ $g->unplanned }} of {{ $g->devices->count() }} without a plan &rarr;</a>
                            @else
                                <a class="eoln-planlink" href="{{ url('plugin/eol-network/plans') }}?scope=all&q={{ urlencode($p->product_id) }}">all planned &rarr;</a>
                            @endif
                        </td>
                    @endif
                    @if($canAdmin)
                        <td class="eoln-fix">
                            @foreach($g->models as $m)
                                <div class="eoln-fix-row">
                                    @if($g->models->count() > 1)<span class="eoln-fix-hw">{{ $m->hardware }}</span>@endif
                                    @include('eol-network::_override-form', ['modelId' => $m->id, 'hardware' => $m->hardware, 'current' => $m->mode === 'pin' ? $m->part : null, 'vendor' => $m->vendor, 'mode' => $m->mode])
                                </div>
                            @endforeach
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $cols }}" class="eoln-muted" style="padding:14px 8px">
                    @if($filter)
                        No models with status "{{ $labels[$filter] }}". <a href="{{ $q(['status' => '']) }}">Show all</a>
                    @else
                        Nothing here yet.@if($configured) Data appears after the first sync.@endif
                    @endif
                </td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if($attention->isNotEmpty() && $filter === '')
        <div class="panel panel-default eoln-panel eoln-secondary">
            <div class="panel-heading">
                <h3 class="panel-title">Needs attention</h3>
                <span class="eoln-ph-note">{{ $attention->sum('count') }} {{ \Illuminate\Support\Str::plural('device', $attention->sum('count')) }} on {{ $attention->count() }} LibreNMS {{ \Illuminate\Support\Str::plural('model', $attention->count()) }} without confirmed lifecycle data. They are not counted above.</span>
                <a class="eoln-ph-right" href="{{ url('plugin/eol-network/overrides') }}">Manage overrides &rarr;</a>
            </div>
            <table class="table table-condensed table-hover eolp-list">
                <thead><tr>
                    <th style="width:30%">LibreNMS hardware</th><th style="width:12%">OS</th><th>eol.network</th><th class="eoln-num">Devices</th>
                    @if($canAdmin)<th class="eoln-fix"><span class="sr-only">Override</span></th>@endif
                </tr></thead>
                @foreach($attention->groupBy('status') as $status => $group)
                    @php $collapse = in_array($status, ['unmatched', 'not_covered', 'ignored'], true); @endphp
                    <tbody class="{{ $collapse ? 'eoln-collapsed' : '' }}">
                    <tr class="eoln-grp eolp-rowbar eolp-st-{{ $status }}"><td colspan="{{ $canAdmin ? 5 : 4 }}">
                        <span class="eolp-status eolp-st-{{ $status }}" style="font-weight:600">{{ $labels[$status] ?? $status }}</span>
                        <span class="eoln-grp-n">{{ $group->sum('count') }} {{ \Illuminate\Support\Str::plural('device', $group->sum('count')) }} · {{ $group->count() }} {{ \Illuminate\Support\Str::plural('model', $group->count()) }}</span>
                        <span class="eoln-grp-why">{{ $why[$status] ?? '' }}</span>
                        @if($collapse)
                            <a href="#" class="eoln-grp-toggle" onclick="var t=this.closest('tbody');t.classList.toggle('eoln-collapsed');this.textContent=t.classList.contains('eoln-collapsed')?'Show {{ $group->count() }} {{ \Illuminate\Support\Str::plural('model', $group->count()) }}':'Hide';return false;">Show {{ $group->count() }} {{ \Illuminate\Support\Str::plural('model', $group->count()) }}</a>
                        @endif
                    </td></tr>
                    @foreach($group as $a)
                        @php $r = $a->row; $search = 'https://eol.network/search?q=' . urlencode($r->query ?: trim($r->hardware)); @endphp
                        <tr class="eoln-grp-row eolp-rowbar eolp-st-{{ $status }}">
                            <td><span class="eoln-mono">{{ trim($r->hardware) }}</span>
                                @if($r->query && $r->query !== trim($r->hardware)) <span class="eoln-sub">looked up as {{ $r->query }}</span>@endif
                            </td>
                            <td>{{ $r->os }}</td>
                            <td>
                                @if($status === 'possible' && $r->product_id)
                                    <a href="{{ $r->url }}" target="_blank" rel="noopener">{{ $r->product_id }}</a>
                                    <span class="eoln-sub">{{ $r->confidence }} match</span>
                                    @if($r->kev_exposed) @include('eol-network::_kev', ['url' => $r->url, 'count' => $r->kev_count])
                                    @endif
                                @elseif($status === 'unconfirmed')
                                    @php [, $t, $pid] = array_pad(explode(':', (string) $r->error_code, 3), 3, ''); @endphp
                                    <span class="eoln-sub">@if($pid)closest: {{ $pid }}@if($t) ({{ $t }})@endif · @endif<a href="{{ $search }}" target="_blank" rel="noopener">search eol.network <i class="fa fa-external-link" aria-hidden="true"></i></a></span>
                                @elseif($status === 'no_dates' && $r->product_id)
                                    <a href="{{ $r->url }}" target="_blank" rel="noopener">{{ $r->product_id }}</a>
                                @elseif($status === 'override_bad')
                                    <span class="eoln-sub">{{ $r->override_error }}</span>
                                @elseif(in_array($status, ['unmatched', 'not_covered'], true))
                                    <span class="eoln-sub"><a href="{{ $search }}" target="_blank" rel="noopener">search eol.network <i class="fa fa-external-link" aria-hidden="true"></i></a></span>
                                @else
                                    <span class="eoln-dash">—</span>
                                @endif
                            </td>
                            <td class="eoln-num">{{ $a->count }}</td>
                            @if($canAdmin)
                                <td class="eoln-fix">@include('eol-network::_override-form', ['modelId' => $r->model_id, 'hardware' => trim($r->hardware),
                                    'current' => $r->override_mode === 'pin' ? $r->override_product_id : ($status === 'possible' ? $r->product_id : null),
                                    'vendor' => $r->override_vendor_slug ?: $r->vendor_slug ?: $r->auto_vendor_slug ?: \EolNetwork\LibreNMS\Support\VendorHint::for($r->os),
                                    'mode' => $r->override_mode])</td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                @endforeach
            </table>
        </div>
    @endif

    <div class="eoln-foot2">
        <span>
            @if($lastRun)
                Last sync <span title="{{ $lastRun->started_at }}">{{ $lastRun->started_at->diffForHumans() }}</span>: {{ $lastRun->status }}@if($canAdmin && $lastRun->message) · {{ $lastRun->message }}@endif
            @else
                Never synced.
            @endif
            @if(($counts['not_synced'] ?? 0) > 0) · {{ $counts['not_synced'] }} {{ \Illuminate\Support\Str::plural('device', $counts['not_synced']) }} not looked up yet (no hardware model, or added since the last sync)@endif
        </span>
        <span>
            @if($canAdmin && $configured)
                @if($syncRequested)<span>sync starting…</span>@else<form method="post" action="{{ url('plugin/settings/eol-network') }}">@csrf <input type="hidden" name="settings[sync_now]" value="1"><button class="btn btn-xs btn-default" type="submit"><i class="fa fa-refresh"></i> Sync now</button></form>@endif
                · <a href="{{ url('plugin/settings/eol-network') }}">Settings</a> ·
            @endif
            Data: <a href="https://eol.network" target="_blank" rel="noopener">eol.network</a>
        </span>
    </div>
    @endif
</div>
<script>
// close an open device list or override dropdown when clicking elsewhere
document.addEventListener('click', function (e) {
    document.querySelectorAll('.eoln .eoln-pop[open], .eoln .eoln-fix .eoln-override[open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
});
</script>
@endif
