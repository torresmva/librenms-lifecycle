@include('eol-network::_style')
@if($eolFailed ?? false)
    <div class="container-fluid"><div class="alert alert-warning" style="margin-top:12px">eol.network data is unavailable right now. Details are in the LibreNMS log.</div></div>
@else
<div class="container-fluid eoln eoln-settings" style="max-width:980px">
    <div class="eoln-head">
        <h3>eol.network settings <small>hardware lifecycle plugin</small></h3>
        <a class="btn btn-default btn-sm" href="{{ url('plugin/eol-network') }}"><i class="fa fa-list"></i> Lifecycle overview</a>
    </div>
    @if($errors->any())<div class="alert alert-danger">{{ implode(' ', $errors->all()) }}</div>@endif
    @if(session('eol_status'))<div class="alert alert-success">{{ session('eol_status') }}</div>@endif

    <form method="post" action="{{ url('plugin/settings/eol-network') }}" class="form-horizontal">
        @csrf
        <input type="hidden" name="settings[accept_submitted]" value="1">

        <div class="panel panel-default eoln-panel">
            <div class="panel-heading"><h3 class="panel-title">Connection</h3>
                <span class="eoln-ph-right">
                    <span class="eoln-ph-note">{{ $keyHint ? 'key saved' : 'no key yet' }}</span>
                </span>
            </div>
            <div class="panel-body">
                <div class="form-group">
                    <label class="col-sm-3 control-label" for="eoln-key">Integration key</label>
                    <div class="col-sm-9">
                        <input id="eoln-key" type="password" name="settings[api_key_new]" class="form-control" autocomplete="off"
                               placeholder="{{ $keyHint ? 'Saved (ends in ' . $keyHint . '). Paste a new key to replace it.' : 'Paste your eol.network integration key' }}">
                        <p class="help-block">
                            Free. <a href="https://eol.network/account/api?purpose=librenms" target="_blank" rel="noopener">Create one on eol.network <i class="fa fa-external-link"></i></a> (Account &rarr; API &rarr; LibreNMS integration).
                            Stored encrypted with your LibreNMS app key; never shown again.
                        </p>
                        @if($keyHint)<div class="checkbox" style="padding-top:0; min-height:0"><label><input type="checkbox" name="settings[clear_key]" value="1"> Remove the saved key</label></div>@endif
                    </div>
                </div>
            </div>
        </div>

        <div class="panel panel-default eoln-panel">
            <div class="panel-heading"><h3 class="panel-title">Sync</h3><span class="eoln-ph-note">how often LibreNMS asks eol.network, and how much</span></div>
            <div class="panel-body">
                <div class="form-group">
                    <label class="col-sm-3 control-label" for="eoln-hours">Sync every</label>
                    <div class="col-sm-9">
                        <div class="input-group eoln-narrow"><input id="eoln-hours" type="number" min="6" max="168" name="settings[sync_hours]" class="form-control" value="{{ $opts['sync_hours'] }}"><span class="input-group-addon">hours</span></div>
                    </div>
                </div>
                <div class="form-group">
                    <label class="col-sm-3 control-label" for="eoln-recheck">Re-check matches every</label>
                    <div class="col-sm-9">
                        <div class="input-group eoln-narrow"><input id="eoln-recheck" type="number" min="1" max="90" name="settings[recheck_days]" class="form-control" value="{{ $opts['recheck_days'] }}"><span class="input-group-addon">days</span></div>
                        <p class="help-block">New models are looked up on the next sync; known ones are re-checked this often so catalog updates come through.</p>
                    </div>
                </div>
                <div class="form-group">
                    <label class="col-sm-3 control-label" for="eoln-maxrun">Max lookups per sync</label>
                    <div class="col-sm-9">
                        <input id="eoln-maxrun" type="number" min="100" max="20000" name="settings[max_items_per_run]" class="form-control eoln-narrow" value="{{ $opts['max_items_per_run'] }}">
                        <p class="help-block">Each distinct model counts once, however many devices share it.</p>
                    </div>
                </div>
                <div class="form-group">
                    <label class="col-sm-3 control-label" for="eoln-maxday">Max lookups per 24 h</label>
                    <div class="col-sm-9">
                        <input id="eoln-maxday" type="number" min="100" max="20000" name="settings[daily_item_budget]" class="form-control eoln-narrow" value="{{ $opts['daily_item_budget'] }}">
                        <p class="help-block">Integration keys allow 20,000 a day. Leave headroom if the same key is used elsewhere.</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="panel panel-default eoln-panel">
            <div class="panel-heading"><h3 class="panel-title">Matching and plans</h3></div>
            <div class="panel-body">
                <div class="form-group">
                    <label class="col-sm-3 control-label">Treat as a definite match</label>
                    <div class="col-sm-9">
                        @foreach(['exact' => 'Exact', 'prefix' => 'Prefix (same base part number)', 'family' => 'Family (same series)', 'search' => 'Search (best text match)'] as $c => $label)
                            <label class="checkbox-inline"><input type="checkbox" name="settings[accept][]" value="{{ $c }}" {{ in_array($c, (array) $opts['accept'], true) ? 'checked' : '' }} {{ $c === 'exact' ? 'disabled checked' : '' }}> {{ $label }}</label>
                        @endforeach
                        <p class="help-block">Others are shown as <span class="eolp-status eolp-st-possible">Possible match</span> under "Needs attention" and left out of the counts.</p>
                    </div>
                </div>
                <div class="form-group">
                    <label class="col-sm-3 control-label">Lifecycle plans</label>
                    <div class="col-sm-9">
                        <label class="checkbox-inline"><input type="checkbox" name="settings[plans_enabled]" value="1" {{ ! empty($opts['plans_enabled']) ? 'checked' : '' }}> Let admins record a plan per model or device</label>
                        <p class="help-block">Decision (replace, run past support, retire), your chosen successor, target date, owner and notes, kept in LibreNMS and included in the export. On by default; turning it off hides plans but keeps them.</p>
                    </div>
                </div>
            </div>
            <div class="panel-footer" style="text-align:right">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-save"></i> Save settings</button>
            </div>
        </div>
    </form>

    @php $rules = \EolNetwork\LibreNMS\Support\DeviceLifecycle::RULES; $have = $alertRules ?? []; @endphp
    <div class="panel panel-default eoln-panel">
        <div class="panel-heading"><h3 class="panel-title">Alerts</h3><span class="eoln-ph-note">through LibreNMS alert rules, transports and templates</span></div>
        <div class="panel-body">
            <p class="eoln-sub" style="margin-top:0">The plugin keeps a per-device table, <code>eol_network_device_lifecycle</code>, refreshed after each sync and at least hourly.
                LibreNMS alert rules read it like any other table, so lifecycle alerts use your existing transports (mail, Slack, Teams, Jira, GLPI and others),
                maintenance windows and acknowledgements. Devices without confirmed lifecycle data never alert.</p>
            <table class="table table-condensed" style="margin-bottom:10px">
                @foreach($rules as $name => [$severity, $condition])
                    <tr>
                        <td>{{ ucfirst(\Illuminate\Support\Str::after($name, 'eol.network: ')) }}</td>
                        <td class="eoln-num">@if(in_array($name, $have, true))<span class="eolp-status eolp-st-current">in LibreNMS</span>@else<span class="eoln-sub">not added</span>@endif</td>
                    </tr>
                @endforeach
            </table>
            @if(count($have) < count($rules))
                <form method="post" action="{{ url('plugin/eol-network/alert-rules') }}" style="display:inline">@csrf
                    <button class="btn btn-default btn-sm" type="submit"><i class="fa fa-bell-o"></i> Add alert rules</button>
                </form>
                <span class="eoln-sub" style="margin-left:6px">Added disabled: review them, attach transports and enable them in <a href="{{ url('alert-rules') }}">Alerts &gt; Alert Rules</a>.</span>
            @else
                <span class="eoln-sub">Manage them in <a href="{{ url('alert-rules') }}">Alerts &gt; Alert Rules</a>.</span>
            @endif
        </div>
    </div>

    <div class="panel panel-default eoln-panel">
        <div class="panel-heading"><h3 class="panel-title">Recent syncs</h3>
            <span class="eoln-ph-note">
                @if($syncRequested) Sync requested {{ \Illuminate\Support\Carbon::parse($syncRequested)->diffForHumans() }}; it starts within a minute.
                @else Runs via the LibreNMS scheduler, or from the shell: <code>lnms eol-network:sync</code>@endif
            </span>
            <span class="eoln-ph-right">
                <form method="post" action="{{ url('plugin/settings/eol-network') }}" style="display:inline">@csrf
                    <input type="hidden" name="settings[sync_now]" value="1">
                    <button class="btn btn-default btn-xs" type="submit" {{ $keyHint ? '' : 'disabled' }}><i class="fa fa-refresh"></i> Sync now</button>
                </form>
            </span>
        </div>
        <table class="table table-condensed table-hover eoln-runs">
            <thead><tr><th>Started</th><th>Trigger</th><th>Status</th><th class="eoln-num">Models</th><th class="eoln-num">Queried</th><th class="eoln-num">Matched</th><th class="eoln-num">KEV</th><th class="eoln-num">Calls / items</th><th style="width:30%">Message</th></tr></thead>
            <tbody>
            @forelse($runs as $r)
                @php $lc = ['ok' => 'label-success', 'partial' => 'label-warning', 'failed' => 'label-danger', 'running' => 'label-info'][$r->status] ?? 'label-default'; @endphp
                <tr>
                    <td class="eoln-date">{{ $r->started_at }}</td><td>{{ $r->trigger }}</td><td><span class="label {{ $lc }}">{{ $r->status }}</span></td>
                    <td class="eoln-num">{{ $r->models_total }}</td><td class="eoln-num">{{ $r->models_queried }}</td><td class="eoln-num">{{ $r->models_matched }}</td>
                    <td class="eoln-num">{{ $r->kev_refreshed }}</td><td class="eoln-num">{{ $r->api_calls }} / {{ $r->api_items }}</td>
                    <td class="eoln-msg">{{ $r->message }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="eoln-muted" style="padding:12px 8px">No syncs yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif
