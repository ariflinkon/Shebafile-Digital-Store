{{-- Live help search: store.js queries help.search (JSON) as the visitor types and lists matches under the field. --}}
<form class="hsearch" action="{{ route('help.index') }}" method="get" role="search" data-help-search="{{ route('help.search') }}" data-empty="{{ __('store.ct.no_results') }}">
    <x-ico n="search"/>
    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('content.help.search') }}" aria-label="{{ __('content.help.search') }}" autocomplete="off" @if ($autofocus ?? false) autofocus @endif>
    <div class="hres" hidden role="listbox"></div>
</form>
