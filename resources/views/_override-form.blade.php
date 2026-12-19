{{-- expects $modelId, $hardware, $current (part or null), $vendor (slug or null), $mode --}}
<details class="eoln-override">
    <summary title="Pin this model to a different eol.network part, or stop tracking it"><i class="fa fa-pencil" aria-hidden="true"></i>{{ $mode ? 'Change override' : 'Override part' }}</summary>
    <form method="post" action="{{ url('plugin/eol-network/override') }}" class="eoln-override-form">
        @csrf
        <input type="hidden" name="model_id" value="{{ $modelId }}">
        <div class="eoln-muted" style="margin-bottom:4px">Applies to every device reporting <code>{{ $hardware }}</code>.</div>
        <div style="display:flex; gap:6px; flex-wrap:wrap">
            <input type="text" name="part" class="form-control input-sm" style="flex:2 1 180px" value="{{ $current }}"
                   placeholder="Part number or eol.network product link">
            <input type="text" name="vendor" class="form-control input-sm" style="flex:1 1 90px" value="{{ $vendor }}" placeholder="vendor (e.g. cisco)">
        </div>
        <div style="margin-top:6px; display:flex; gap:6px; flex-wrap:wrap">
            <button class="btn btn-primary btn-xs" name="mode" value="pin">Use this part</button>
            <button class="btn btn-default btn-xs" name="mode" value="ignore" formnovalidate>Don't track this model</button>
            @if($mode)<button class="btn btn-default btn-xs" name="mode" value="clear" formnovalidate>Remove override</button>@endif
        </div>
    </form>
</details>
