{{-- Known-exploited CVEs recorded against this platform: an understated link to the list on eol.network.
     expects $url (product url), $count; optional $long (bool) --}}
@include('eol-network::_style')
<a class="eoln-kev" href="{{ $url }}#known-exploited" target="_blank" rel="noopener"
   title="{{ $count }} CVEs in CISA's Known Exploited Vulnerabilities catalog are recorded against this platform and may apply, depending on the software version. Opens the list on eol.network.">{{ $count }} known-exploited{{ ! empty($long) ? ' CVEs may apply' : '' }} <i class="fa fa-external-link" aria-hidden="true"></i></a>
