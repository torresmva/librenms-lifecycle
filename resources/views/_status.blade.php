{{-- expects $status, $labels, $row; optional $kev (bool, default true): show the KEV badge next to the status --}}
<span class="eolp-status eolp-st-{{ $status }}">{{ $labels[$status] ?? $status }}</span>
@if(($kev ?? true) && ($row->kev_exposed ?? false) && $row->product_id)
@include('eol-network::_kev', ['url' => $row->url, 'count' => $row->kev_count])
@endif
@if($status === 'possible')<div class="eoln-note">{{ $row->confidence }} match: check it, or set an override.</div>@endif
@if($status === 'override_bad')<div class="eoln-note">{{ $row->override_error }}</div>@endif
@if($status === 'unmatched')<div class="eoln-note">eol.network has nothing matching this part number. That does not mean it is current: check the part, or set an override.</div>@endif
@if($status === 'unconfirmed')@php [, $t, $pid] = array_pad(explode(':', (string) $row->error_code, 3), 3, ''); @endphp<div class="eoln-note">eol.network has related parts (closest was <code>{{ $pid }}</code>, a {{ $t }}) but not this exact model. Set the chassis part number as an override.</div>@endif
@if($status === 'no_dates')<div class="eoln-note">The eol.network record for this part has no end of sale or end of support date, so it is not counted as current.</div>@endif
@if($status === 'not_covered')<div class="eoln-note">eol.network does not track this vendor yet.</div>@endif
@if(in_array($status, ['unmatched', 'unconfirmed', 'not_covered']))<div class="eoln-note"><a href="https://eol.network/search?q={{ urlencode($row->query ?: $row->hardware) }}" target="_blank" rel="noopener">Search eol.network <i class="fa fa-external-link" aria-hidden="true"></i></a></div>@endif
