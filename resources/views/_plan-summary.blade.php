{{-- expects $plan (object|null) --}}
@if($plan)
    <strong>{{ \EolNetwork\LibreNMS\Models\EolPlan::DECISIONS[$plan->decision] ?? $plan->decision }}</strong>@if($plan->successor) → {{ $plan->successor }}@endif
    @if($plan->target_date) <span class="eoln-muted">by {{ \Illuminate\Support\Carbon::parse($plan->target_date)->format('Y-m-d') }}</span>@endif
    @if($plan->owner) <span class="eoln-muted">· {{ $plan->owner }}</span>@endif
    @if($plan->approved_by ?? null) <span class="eoln-muted">· approved by {{ $plan->approved_by }}</span>@endif
    @if($plan->compensating_control ?? null)<div class="eoln-note">Compensating controls: {{ $plan->compensating_control }}</div>@endif
    @if($plan->notes)<div class="eoln-note" style="white-space:pre-line">{{ \Illuminate\Support\Str::limit($plan->notes, 160) }}</div>@endif
@else
    <span class="eoln-muted">No plan</span>
@endif
