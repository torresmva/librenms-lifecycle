{{-- one label/value row of the device card, same classes as the native System panel. expects $label; optional $cls --}}
<div class="eoln-row tw:grid tw:grid-cols-3 tw:items-center tw:gap-2.5 tw:px-2 tw:py-1 tw:hover:bg-neutral-100 tw:dark:hover:bg-dark-gray-300 {{ $cls ?? '' }}">
    @if($label !== '')<div class="tw:font-medium">{{ $label }}</div>@endif
    <div class="eoln-val tw:col-span-2 tw:min-w-0 tw:break-words" @if($label === '') style="grid-column:1 / -1" @endif>{{ $slot }}</div>
</div>
