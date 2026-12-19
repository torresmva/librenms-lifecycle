@include('eol-network::_style')
@php
    $fmt = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('Y-m-d') : '—';
    $hasProduct = $row && $row->product_id && in_array($status, ['past_support', 'support_ending', 'past_sale', 'current', 'possible'], true);
    $planUrl = $hasProduct && $status !== 'possible' ? url('plugin/eol-network/plans/device/' . $device->device_id) : null;
@endphp
<x-device.overview.panel id="eoln-card" title="Lifecycle (eol.network)" icon="fa fa-hourglass-half" :href="url('plugin/eol-network')">
    <div class="eoln eoln-card tw:divide-y tw:divide-gray-300 tw:dark:divide-zinc-800">
    @if($eolFailed ?? false)
        @component('eol-network::_row', ['label' => ''])<span class="eoln-muted">eol.network data is unavailable right now (details in the LibreNMS log).</span>@endcomponent
    @elseif(! $configured)
        @component('eol-network::_row', ['label' => 'Status'])
            <span class="eoln-muted">Not connected to eol.network.</span>
            @if($canAdmin)<a href="{{ url('plugin/settings/eol-network') }}">Add a key</a>@else<span class="eoln-muted">A LibreNMS admin can add a key.</span>@endif
        @endcomponent
    @elseif(! $row || ! $row->model_id)
        @component('eol-network::_row', ['label' => ''])
            <span class="eoln-muted">@if(trim((string) $device->hardware) === '')LibreNMS has no hardware model for this device yet.@else{{ $device->hardware }} is looked up on the next sync.@endif</span>
        @endcomponent
    @else
        @component('eol-network::_row', ['label' => 'Status'])@include('eol-network::_status', ['status' => $status, 'labels' => $labels, 'row' => $row, 'kev' => false])@endcomponent
        @if($hasProduct)
            @component('eol-network::_row', ['label' => 'Known exploited CVEs'])
                @if($row->kev_exposed)
                    @include('eol-network::_kev', ['url' => $row->url, 'count' => (int) $row->kev_count, 'long' => true])
                    <div class="eoln-note">Recorded against this platform in CISA KEV; whether it applies depends on your software version.</div>
                @else<span class="eoln-muted">None listed</span>@endif
            @endcomponent
            @component('eol-network::_row', ['label' => 'Part'])
                <a href="{{ $row->url }}" target="_blank" rel="noopener">{{ $row->product_id }}</a>
                @if($row->override_mode === 'pin') <span class="eoln-muted" title="Set by {{ $row->override_by }}">· override</span>@endif
                @if($row->product_name && $row->product_name !== $row->product_id)<div class="eoln-note">{{ $row->product_name }}</div>@endif
            @endcomponent
            @component('eol-network::_row', ['label' => 'End of sale']){{ $fmt($row->end_of_sale_date) }}@endcomponent
            @if($row->end_of_sw_maintenance_date)
                @component('eol-network::_row', ['label' => 'End of SW maintenance']){{ $fmt($row->end_of_sw_maintenance_date) }}@endcomponent
            @endif
            @if($row->end_of_vuln_security_support_date)
                @component('eol-network::_row', ['label' => 'End of security fixes']){{ $fmt($row->end_of_vuln_security_support_date) }}@endcomponent
            @endif
            @component('eol-network::_row', ['label' => 'End of support'])
                <strong>{{ $fmt($row->last_date_of_support) }}</strong>
                @if($row->last_date_of_support) <span class="eoln-muted">({{ \Illuminate\Support\Carbon::parse($row->last_date_of_support)->startOfDay()->diffForHumans(['parts' => 1]) }})</span>@endif
            @endcomponent
        @endif
        @if($plansEnabled ?? false)
            @component('eol-network::_row', ['label' => 'Plan'])
                @include('eol-network::_plan-summary', ['plan' => $row->plan])
                @if($row->plan)<div class="eoln-note">{{ $row->device_plan ? 'For this device' : 'For every ' . $row->hardware }}@if($planUrl)<span class="eoln-sep">·</span><a href="{{ $planUrl }}">Open plan</a>@endif</div>
                @elseif($planUrl)<span class="eoln-sep">·</span><a href="{{ $planUrl }}">Plan this device</a>@endif
            @endcomponent
        @endif
        @component('eol-network::_row', ['label' => 'Matched on', 'cls' => $canAdmin ? 'eoln-matchrow' : ''])
            @if($row->override_mode === 'pin')
                Override by {{ $row->override_by ?: 'admin' }}
            @elseif($row->query)
                {{ $row->query }}
                @if($row->query !== $row->hardware) <span class="eoln-muted">from {{ $row->query === $row->chassis_model ? 'ENTITY-MIB' : $row->hardware }}</span>@endif
                @if($row->product_id) <span class="eoln-muted">· {{ $row->confidence }} match</span>@endif
            @else
                {{ $row->hardware }}
            @endif
            @if($canAdmin)
                @include('eol-network::_override-form', ['modelId' => $row->model_id, 'hardware' => $row->hardware,
                    'current' => $row->override_mode === 'pin' ? $row->override_product_id : null,
                    'vendor' => $row->override_vendor_slug ?: ($row->vendor_slug ?: $row->auto_vendor_slug ?: \EolNetwork\LibreNMS\Support\VendorHint::for($row->os)),
                    'mode' => $row->override_mode])
            @endif
        @endcomponent
    @endif
    </div>
</x-device.overview.panel>
@if(session('eol_status') || session('eol_error'))
    <script>document.addEventListener('DOMContentLoaded', function () { if (window.toastr) { toastr.{{ session('eol_error') ? 'error' : 'success' }}(@json(e(session('eol_error') ?: session('eol_status')))); } });</script>
@endif
