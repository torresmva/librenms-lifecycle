@extends('layouts.librenmsv1')

@section('title', 'Overrides')

@section('content')
@include('eol-network::_style')
<div class="container-fluid eoln eoln-ovr">
    @include('eol-network::_tabs', ['active' => 'overrides', 'plansEnabled' => $plansEnabled])
    <div class="eolp-head">
        <div>
            <h3>Overrides</h3>
            <div class="eolp-meta"><b>{{ $counts['all'] }}</b> LibreNMS {{ \Illuminate\Support\Str::plural('model', $counts['all']) }} · <b>{{ $counts['attention'] }}</b> need attention · {{ $counts['overridden'] }} overridden</div>
        </div>
    </div>
    <p class="eoln-intro">
        The plugin matches each LibreNMS model (OS and hardware string) to an eol.network part on its own.
        When it picks the wrong part, or finds none, pin the right one: press <b>Override part</b> on the model and paste the part number
        or the product link from eol.network. To leave a model out (virtual machines, generic servers), choose <b>Don't track this model</b>.
        An override applies to every device reporting that model and is kept across syncs.
    </p>
    @if(session('eol_status'))<div class="alert alert-success">{{ session('eol_status') }}</div>@endif
    @if(session('eol_error'))<div class="alert alert-danger">{{ session('eol_error') }}</div>@endif

    @if($canAdmin && $choices->isNotEmpty())
        <div class="panel panel-default eoln-panel">
            <div class="panel-heading"><h3 class="panel-title">Add an override</h3></div>
            <div class="panel-body">
                <form method="post" action="{{ url('plugin/eol-network/override') }}" class="eolp-filters eoln-add">
                    @csrf
                    <select name="model_id" class="form-control" required aria-label="LibreNMS model">
                        <option value="">Choose a LibreNMS model…</option>
                        @foreach($choices as $c)
                            <option value="{{ $c->row->model_id }}" data-vendor="{{ $c->vendor }}">{{ \EolNetwork\LibreNMS\Support\Fleet::vendorName($c->vendor) }} · {{ trim($c->row->hardware) }} ({{ $c->row->os }}, {{ $c->devices->count() }} {{ \Illuminate\Support\Str::plural('device', $c->devices->count()) }}) · {{ $labels[$c->status] ?? $c->status }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="part" class="form-control" placeholder="Part number or eol.network product link" aria-label="Part">
                    <input type="text" name="vendor" class="form-control" placeholder="Vendor, e.g. cisco (optional)" aria-label="Vendor">
                    <button class="btn btn-primary btn-sm" name="mode" value="pin">Use this part</button>
                    <button class="btn btn-default btn-sm" name="mode" value="ignore" formnovalidate>Don't track this model</button>
                </form>
            </div>
        </div>
    @endif

    <div class="panel panel-default">
        <div class="panel-heading">
            <form method="get" class="eolp-filters">
                <select name="show" class="form-control" onchange="this.form.submit()" aria-label="Show">
                    @foreach(\EolNetwork\LibreNMS\Http\OverridesController::SHOW as $k => $l)
                        <option value="{{ $k }}" {{ $show === $k ? 'selected' : '' }}>{{ $l }} ({{ $counts[$k] }})</option>
                    @endforeach
                </select>
                <div class="eolp-search">
                    <i class="fa fa-search"></i>
                    <input type="search" name="q" value="{{ $q }}" class="form-control" placeholder="Vendor, hardware, OS or part number" aria-label="Search">
                </div>
                <button class="btn btn-default btn-sm">Filter</button>
                @if($q !== '')<a href="{{ url('plugin/eol-network/overrides') }}?show={{ $show }}" class="btn btn-link btn-sm">Reset</a>@endif
            </form>
        </div>
        <table class="table table-condensed table-hover eolp-list">
            <thead><tr>
                <th>Vendor</th><th>LibreNMS hardware</th><th class="eoln-num">Devices</th><th>eol.network match</th><th>Override</th>
                @if($canAdmin)<th class="eoln-fix"><span class="sr-only">Change</span></th>@endif
            </tr></thead>
            <tbody>
            @forelse($rows as $m)
                @php $r = $m->row; $hw = trim($r->hardware); @endphp
                <tr class="eolp-rowbar eolp-st-{{ $m->status }}">
                    <td class="eoln-vcell">{{ \EolNetwork\LibreNMS\Support\Fleet::vendorName($m->vendor) }}</td>
                    <td><span class="eoln-mono eolp-trunc" style="max-width:260px" title="{{ $hw }}@if($r->query && $r->query !== $hw) (looked up as {{ $r->query }})@endif">{{ $hw }}</span> <span class="eoln-sub">· {{ $r->os }}</span></td>
                    <td class="eoln-num">
                        <details class="eoln-pop">
                            <summary title="Show devices">{{ $m->devices->count() }}<i class="fa fa-caret-down"></i></summary>
                            <div class="eoln-pop-body">
                                <div class="eoln-pop-h">{{ $m->devices->count() }} {{ \Illuminate\Support\Str::plural('device', $m->devices->count()) }} reporting {{ $hw }}</div>
                                @foreach($m->devices as $d)<a href="{{ url('device/' . $d->device_id) }}">{{ $d->name }}</a>@endforeach
                            </div>
                        </details>
                    </td>
                    <td class="eoln-plancell">
                        <span class="eolp-status eolp-st-{{ $m->status }}">{{ $labels[$m->status] ?? $m->status }}</span>
                        @if($r->product_id && $m->status !== 'ignored')
                            <span class="eoln-sep">·</span><a href="{{ $r->url }}" target="_blank" rel="noopener">{{ $r->product_id }}</a>
                            <span class="eoln-vendor">{{ \EolNetwork\LibreNMS\Support\Fleet::vendorName($r->vendor_slug) }}@if(! $r->override_mode && $r->confidence !== 'exact') · {{ $r->confidence }} match @endif</span>
                        @elseif(in_array($m->status, ['unmatched', 'unconfirmed', 'not_covered'], true))
                            <span class="eoln-sep">·</span><a href="https://eol.network/search?q={{ urlencode($r->query ?: $hw) }}" target="_blank" rel="noopener">search eol.network <i class="fa fa-external-link" aria-hidden="true"></i></a>
                        @endif
                    </td>
                    <td><span class="eolp-trunc" style="max-width:300px">
                        @if($r->override_mode === 'pin')
                            Pinned to <b>{{ $r->override_product_id }}</b>@if($r->override_error) <span class="eoln-sub">· not found on eol.network</span>@endif
                        @elseif($r->override_mode === 'ignore')
                            Not tracked
                        @else
                            <span class="eoln-dash">—</span>
                        @endif
                        @if($r->override_mode && $r->override_by)<span class="eoln-sub"> · {{ $r->override_by }}@if($r->override_at), {{ \Illuminate\Support\Carbon::parse($r->override_at)->format('Y-m-d') }}@endif</span>@endif
                    </span></td>
                    @if($canAdmin)
                        <td class="eoln-fix">
                            @include('eol-network::_override-form', ['modelId' => $r->model_id, 'hardware' => $hw,
                                'current' => $r->override_mode === 'pin' ? $r->override_product_id : ($m->status === 'possible' ? $r->product_id : null),
                                'vendor' => $r->override_vendor_slug ?: ($r->vendor_slug ?: $r->auto_vendor_slug ?: \EolNetwork\LibreNMS\Support\VendorHint::for($r->os)),
                                'mode' => $r->override_mode])
                        </td>
                    @endif
                </tr>
            @empty
                <tr class="eolp-empty"><td colspan="{{ $canAdmin ? 6 : 5 }}" class="eolp-sub">
                    @if($counts['all'] === 0)
                        Models appear here after the first sync.@if(! $configured) It needs an eol.network key: <a href="{{ url('plugin/settings/eol-network') }}">add one in settings</a>.@endif
                    @elseif($show === 'attention' && $q === '')
                        Nothing needs attention: every model has a confirmed match or an override. <a href="{{ url('plugin/eol-network/overrides') }}?show=all">Show all models</a>
                    @else
                        No models match. <a href="{{ url('plugin/eol-network/overrides') }}?show=all">Show all models</a>
                    @endif
                </td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
<script>
document.addEventListener('click', function (e) {
    document.querySelectorAll('.eoln .eoln-pop[open], .eoln .eoln-fix .eoln-override[open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
});
</script>
@endsection
