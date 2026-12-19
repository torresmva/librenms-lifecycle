{{-- Sub-page tabs for the plugin, same look as the LibreNMS device page tabs.
     expects $active ('overview' | 'plans'); optional $plansEnabled (bool, default true) --}}
@php
    $tabCls = 'tw:inline-block tw:p-3 tw:border-b-2 tw:rounded-t-lg tw:font-medium tw:whitespace-nowrap tw:no-underline tw:transition-colors tw:duration-75';
    $on = 'tw:border-green-600 tw:text-gray-800 tw:dark:text-blue-500 tw:dark:border-green-600';
    $off = 'tw:border-transparent tw:text-gray-600 tw:hover:border-gray-400 tw:hover:text-gray-800 tw:dark:text-dark-white-300 tw:dark:hover:border-gray-500';
    $tabs = [['overview', url('plugin/eol-network'), 'fa-hourglass-half', 'Overview']];
    if ($plansEnabled ?? true) {
        $tabs[] = ['plans', url('plugin/eol-network/plans'), 'fa-list-alt', 'Lifecycle plans'];
    }
    $tabs[] = ['overrides', url('plugin/eol-network/overrides'), 'fa-thumb-tack', 'Overrides'];
    $tabs[] = ['summary', url('plugin/eol-network/summary'), 'fa-pie-chart', 'Summary'];
@endphp
<ul class="eoln-tabs tw:flex tw:flex-wrap tw:list-none tw:pl-2 tw:mt-3 tw:border-b tw:border-gray-200 tw:dark:border-dark-gray-200 tw:mb-0">
    @foreach($tabs as [$key, $href, $icon, $name])
        <li class="tw:-mb-px">
            <a href="{{ $href }}" @if($active === $key) aria-current="page" @endif class="{{ $tabCls }} {{ $active === $key ? $on : $off }}"><i class="fa {{ $icon }} fa-lg icon-theme" aria-hidden="true"></i> {{ $name }}</a>
        </li>
    @endforeach
</ul>
