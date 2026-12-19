@extends('layouts.librenmsv1')

@section('title', 'Plan: ' . $row->name)

@section('content')
@include('eol-network::_style')
@php
    $fmt = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('Y-m-d') : '—';
    $plan = $row->plan;
    $editing = $row->device_plan ?? $row->model_plan;
    $listUrl = url('plugin/eol-network/plans') . ($listQuery ? '?' . $listQuery : '');
    $qs = $listQuery ? '?' . $listQuery : '';
    $nextPath = $next ? '/plugin/eol-network/plans/device/' . $next->device_id . $qs : '/plugin/eol-network/plans' . $qs;
    $herePath = '/plugin/eol-network/plans/device/' . $row->device_id . $qs;
    $name = $row->name;
@endphp
<div class="container-fluid eoln">
    @include('eol-network::_tabs', ['active' => 'plans'])
    <div class="eolp-crumbs">
        <div>
            <a href="{{ $listUrl }}"><i class="fa fa-angle-left"></i> Lifecycle plans</a>
            @if($position)<span class="eolp-pos"> · {{ $position }} of {{ $listCount }} in this list</span>@endif
        </div>
        @if($next)<a href="{{ url($nextPath) }}" class="btn btn-default btn-sm" title="Skip without saving">Next: {{ $next->name }} <i class="fa fa-angle-right"></i></a>@endif
    </div>
    @if(session('eol_status'))<div class="alert alert-success">{{ session('eol_status') }}</div>@endif

    <div class="eolp-card eolp-st-{{ $row->eol_status }}">
        <div>
            <h3><a href="{{ url('device/' . $row->device_id) }}" title="Open the LibreNMS device page">{{ $name }}</a>
                <span class="eolp-status eolp-st-{{ $row->eol_status }}">{{ $labels[$row->eol_status] }}</span>
                @if($row->kev_exposed)
                    @include('eol-network::_kev', ['url' => $row->url, 'count' => $row->kev_count])
                @endif
            </h3>
            <div class="eolp-facts">
                @if($name !== $row->hostname)<span>Host <b>{{ $row->hostname }}</b></span>@endif
                <span>Hardware <b>{{ $row->hardware }}</b> ({{ $row->os }})</span>
                <span>Part <b>{{ $row->product_id }}</b> {{ \EolNetwork\LibreNMS\Support\Fleet::vendorName($row->vendor_slug) }}</span>
                @if($row->location)<span>Location <b>{{ $row->location }}</b></span>@endif
            </div>
        </div>
        <div class="eolp-key">
            <div class="eolp-sub">End of support</div>
            <div class="eolp-big">{{ $fmt($row->last_date_of_support) }}</div>
            @if($row->last_date_of_support)<div class="eolp-sub" style="text-transform:none; letter-spacing:0">{{ \Illuminate\Support\Carbon::parse($row->last_date_of_support)->diffForHumans(['parts' => 2]) }}</div>@endif
        </div>
    </div>

    <div class="row">
        <div class="col-lg-4 col-md-5">
            <div class="panel panel-default">
                <div class="panel-heading"><strong><i class="fa fa-hourglass-half"></i> Lifecycle</strong> <span class="eolp-sub">· eol.network</span></div>
                <table class="table table-condensed eolp-facts-table">
                    <tr><th>Part</th><td><a href="{{ $row->url }}" target="_blank" rel="noopener">{{ $row->product_id }}</a> <span class="eolp-sub">{{ \EolNetwork\LibreNMS\Support\Fleet::vendorName($row->vendor_slug) }}</span>
                        @if($row->override_mode === 'pin')<span class="eolp-sub">(override)</span>@endif
                        @if($row->product_name && $row->product_name !== $row->product_id)<div class="eolp-note" style="margin-top:2px">{{ $row->product_name }}</div>@endif</td></tr>
                    <tr><th>End of sale</th><td>{{ $fmt($row->end_of_sale_date) }}</td></tr>
                    @if($row->end_of_sw_maintenance_date)<tr><th>End of SW maintenance</th><td>{{ $fmt($row->end_of_sw_maintenance_date) }}</td></tr>@endif
                    @if($row->end_of_vuln_security_support_date)<tr><th>End of security fixes</th><td>{{ $fmt($row->end_of_vuln_security_support_date) }}</td></tr>@endif
                    <tr class="eolp-key-row"><th>End of support</th><td>{{ $fmt($row->last_date_of_support) }}</td></tr>
                    <tr><th>Known exploited CVEs</th><td>
                        @if($row->kev_exposed)
                            @include('eol-network::_kev', ['url' => $row->url, 'count' => $row->kev_count, 'long' => true])
                            <div class="eolp-note">Recorded against this platform in CISA KEV; whether each applies depends on the software version. The eol.network list has the advisories.</div>
                            @if($cves)
                                <div class="eolp-cves">
                                    @foreach($cves as $c)<a href="{{ $row->url }}#known-exploited" target="_blank" rel="noopener">{{ $c }}</a>@if(! $loop->last), @endif @endforeach
                                </div>
                            @endif
                        @else <span class="eolp-sub">None listed</span> @endif
                    </td></tr>
                    <tr><th>LibreNMS hardware</th><td>{{ $row->hardware }} <span class="eolp-sub">({{ $row->os }})</span></td></tr>
                    @if($row->serial)<tr><th>Serial</th><td>{{ $row->serial }}</td></tr>@endif
                </table>
            </div>

            <div class="panel panel-default">
                <div class="panel-heading"><strong><i class="fa fa-server"></i> Other devices reporting {{ $row->hardware }}</strong> <span class="eolp-sub">· {{ $siblings->count() }}</span></div>
                @if($siblings->isEmpty())
                    <div class="panel-body eolp-sub">None.</div>
                @else
                    <div style="max-height:320px; overflow:auto">
                    <table class="table table-condensed table-hover eolp-siblings">
                        @foreach($siblings as $s)
                            <tr>
                                <td><a href="{{ url('plugin/eol-network/plans/device/' . $s->device_id) . $qs }}">{{ $s->name }}</a>@if($s->location)<div class="eolp-sub" style="font-size:11px">{{ $s->location }}</div>@endif</td>
                                <td class="text-right">@if($s->plan)<span class="eolp-plan"><i class="fa fa-fw {{ \EolNetwork\LibreNMS\Models\EolPlan::ICONS[$s->plan->decision] ?? 'fa-circle' }}"></i>{{ $decisions[$s->plan->decision] ?? '' }}</span><span class="eolp-scope">· {{ $s->device_plan ? 'own' : 'model' }}</span>@else<span class="eolp-noplan"><i class="fa fa-fw fa-circle-o"></i>No plan</span>@endif</td>
                            </tr>
                        @endforeach
                    </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-lg-8 col-md-7">
            <div class="panel panel-default eolp-editor">
                <div class="panel-heading">
                    <strong><i class="fa fa-pencil-square-o"></i> Plan for {{ $name }}</strong>
                    <span class="eolp-sub" style="font-size:12px">
                        @if($plan)
                            {{ $row->device_plan ? 'Own plan' : 'Inherited from the plan for every ' . $row->hardware }} · last reviewed {{ \Illuminate\Support\Carbon::parse($plan->reviewed_at ?? $plan->updated_at)->format('Y-m-d') }} by {{ $plan->updated_by }}@if($plan->approved_by ?? null) · approved by {{ $plan->approved_by }}@if($plan->approved_at ?? null) on {{ substr((string) $plan->approved_at, 0, 10) }}@endif @endif
                        @else
                            No plan yet
                        @endif
                    </span>
                </div>
                @if(! $canEdit)
                    <div class="panel-body">
                    @if($plan)
                        <p><span class="eolp-plan"><i class="fa fa-fw {{ \EolNetwork\LibreNMS\Models\EolPlan::ICONS[$plan->decision] ?? 'fa-circle' }}"></i>{{ $decisions[$plan->decision] ?? $plan->decision }}</span>@if($plan->successor) <span class="eolp-sub">successor (your choice):</span> {{ $plan->successor }}@endif</p>
                        <p>Target: {{ $fmt($plan->target_date) }} · Owner: {{ $plan->owner ?: '—' }}</p>
                        @if(($plan->compensating_control ?? null) || ($plan->approved_by ?? null))<p class="eolp-sub">@if($plan->compensating_control ?? null)Compensating controls: {{ $plan->compensating_control }}. @endif @if($plan->approved_by ?? null)Approved by {{ $plan->approved_by }}@if($plan->approved_at ?? null) on {{ substr((string) $plan->approved_at, 0, 10) }}@endif.@endif</p>@endif
                        <p style="white-space:pre-line">{{ $plan->notes }}</p>
                    @else
                        <p class="eolp-sub">No plan yet. A LibreNMS admin can add one.</p>
                    @endif
                    </div>
                @else
                    <form method="post" action="{{ url('plugin/eol-network/plan') }}" id="eolp-form">
                        @csrf
                        <input type="hidden" name="model_id" value="{{ $row->model_id }}">
                        <input type="hidden" name="device_id" value="{{ $row->device_id }}">
                        <div class="panel-body">
                            @if(! $row->device_plan && $row->model_plan)
                                <div class="eolp-inherit"><i class="fa fa-info-circle"></i><div>This device follows the plan for every <b>{{ $row->hardware }}</b> ({{ $siblings->count() + 1 }} {{ \Illuminate\Support\Str::plural('device', $siblings->count() + 1) }}). Saving with <b>Every device</b> changes it for all of them; choose <b>Only {{ $name }}</b> to give this device its own plan.</div></div>
                            @elseif($row->device_plan && $row->model_plan)
                                <div class="eolp-inherit"><i class="fa fa-info-circle"></i><div>This device's own plan overrides the plan for every <b>{{ $row->hardware }}</b>.</div></div>
                            @endif

                            <div class="eolp-field">
                                <span class="eolp-label">Applies to</span>
                                <div class="eolp-opts">
                                    <label class="eolp-opt"><input type="radio" name="scope" value="device" {{ $row->device_plan || ! $row->model_plan ? 'checked' : '' }}>
                                        <span><span><b>Only {{ $name }}</b><em>This device's own plan</em></span></span></label>
                                    <label class="eolp-opt"><input type="radio" name="scope" value="model" {{ ! $row->device_plan && $row->model_plan ? 'checked' : '' }}>
                                        <span><span><b>Every device reporting {{ $row->hardware }}</b><em>@if($siblings->count()){{ $siblings->count() + 1 }} devices; any with their own plan keep it @else 1 device today @endif</em></span></span></label>
                                </div>
                            </div>

                            <div class="eolp-field">
                                <span class="eolp-label">Decision</span>
                                <div class="eolp-seg" role="radiogroup" aria-label="Decision">
                                    @foreach($decisions as $k => $l)
                                        <label><input type="radio" name="decision" value="{{ $k }}" {{ ($editing->decision ?? 'undecided') === $k ? 'checked' : '' }}><span><i class="fa {{ \EolNetwork\LibreNMS\Models\EolPlan::ICONS[$k] ?? 'fa-circle' }}"></i>{{ $l }}</span></label>
                                    @endforeach
                                </div>
                            </div>

                            <div class="eolp-grid">
                                <div class="eolp-field"><label class="eolp-label" for="eolp-successor">Successor <small>your choice</small></label>
                                    <input type="text" id="eolp-successor" name="successor" class="form-control" value="{{ $editing->successor ?? '' }}" maxlength="191" placeholder="Model or platform you chose"></div>
                                <div class="eolp-field"><label class="eolp-label" for="eolp-target">Target date</label>
                                    <input type="date" id="eolp-target" name="target_date" class="form-control" value="{{ $editing->target_date ?? '' }}"></div>
                                <div class="eolp-field"><label class="eolp-label" for="eolp-owner">Owner</label>
                                    <input type="text" id="eolp-owner" name="owner" class="form-control" value="{{ $editing->owner ?? '' }}" maxlength="128" placeholder="Team or person"></div>
                            </div>

                            <div class="eolp-field"><label class="eolp-label" for="eolp-notes">Notes</label>
                                <textarea id="eolp-notes" name="notes" class="form-control" rows="5" maxlength="5000" placeholder="Budget line, change ticket, dependencies, why it can run past support...">{{ $editing->notes ?? '' }}</textarea></div>

                            <div class="eolp-grid">
                                <div class="eolp-field"><label class="eolp-label" for="eolp-controls">Compensating controls <small>when it runs past support</small></label>
                                    <input type="text" id="eolp-controls" name="compensating_control" class="form-control" value="{{ $editing->compensating_control ?? '' }}" maxlength="255" placeholder="Segmented VLAN, no internet access, third-party support"></div>
                                <div class="eolp-field"><label class="eolp-label" for="eolp-approver">Approved by <small>for audits</small></label>
                                    <input type="text" id="eolp-approver" name="approved_by" class="form-control" value="{{ $editing->approved_by ?? '' }}" maxlength="128" placeholder="Name or role"></div>
                                <div class="eolp-field"><label class="eolp-label" for="eolp-approved">Approval date</label>
                                    <input type="date" id="eolp-approved" name="approved_at" class="form-control" value="{{ isset($editing->approved_at) && $editing->approved_at ? substr((string) $editing->approved_at, 0, 10) : '' }}"></div>
                            </div>
                        </div>
                        <div class="panel-footer eolp-bar">
                            @if($next)
                                <button class="btn btn-primary" name="action" value="save" data-eolp-primary onclick="this.form.return.value=@js($nextPath)">Save &amp; next <i class="fa fa-angle-right"></i></button>
                                <button class="btn btn-default" name="action" value="save" onclick="this.form.return.value=@js($herePath)">Save</button>
                                <a class="btn btn-link" href="{{ url($nextPath) }}">Skip</a>
                            @else
                                <button class="btn btn-primary" name="action" value="save" data-eolp-primary onclick="this.form.return.value=@js($herePath)">Save</button>
                            @endif
                            <span class="eolp-hint">Ctrl+Enter to {{ $next ? 'save & go to the next' : 'save' }}</span>
                            @if($editing)<button class="btn btn-link btn-sm eolp-remove" name="action" value="delete" formnovalidate onclick="this.form.return.value=@js($herePath); return confirm('Remove this plan?')"><i class="fa fa-trash-o"></i> Remove {{ $row->device_plan ? "this device's plan" : 'the plan for every ' . $row->hardware }}</button>@endif
                        </div>
                        <input type="hidden" name="return" value="{{ $herePath }}">
                    </form>
                    <script>
                        document.getElementById('eolp-form').addEventListener('keydown', function (e) {
                            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); this.querySelector('[data-eolp-primary]').click(); }
                        });
                    </script>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
